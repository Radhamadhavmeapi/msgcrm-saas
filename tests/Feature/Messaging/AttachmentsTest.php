<?php

use App\Jobs\CampaignTick;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Contact;
use App\Models\Media;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\User;
use App\Models\WaNumber;
use App\Services\Campaigns\AttachmentResend;
use App\Services\Campaigns\CampaignRunner;
use App\Support\Messaging\AttachmentError;
use App\Support\Messaging\OutboundPayload;
use App\Support\Settings\Settings;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Attachments are never dropped: every media type goes out with its caption; buttons / list templates carry their file
 * (sent first); a file that cannot be sent fails the message with the reason, and nothing is sent as text alone.
 */
beforeEach(function () {
    Bus::fake([CampaignTick::class]);
    $this->owner = User::factory()->withWorkspace('Owner Co')->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
    $this->sent = [];
    $this->fail = null; // engine error code for file messages
    Http::fake(function (Request $r) {
        if (str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/messages')) {
            if ($this->fail && isset($r->data()['media'])) {
                return Http::response(['error' => $this->fail], 422);
            }
            $this->sent[] = $r->data();

            return Http::response(['wa_message_id' => 'WA'.count($this->sent)], 202);
        }

        return Http::response([], 200);
    });
    $this->ws = fn (callable $fn) => app(CurrentWorkspace::class)->runAs($this->workspace, $fn);
    Settings::set(['safety.window_start' => '00:00', 'safety.window_end' => '00:00', 'safety.min_gap' => 1, 'safety.max_gap' => 1, 'safety.batch_size' => 0, 'safety.break_min' => 0, 'safety.break_max' => 0,
        'safety.limit_day1_3' => 10000, 'safety.limit_day4_7' => 10000, 'safety.limit_week2' => 10000, 'safety.limit_after' => 10000, 'safety.min_sample' => 50]);
    $this->number = ($this->ws)(fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connected', 'name' => 'Sales']));
    $this->contact = ($this->ws)(fn () => Contact::create(['phone' => '919800000001', 'name' => 'Asha Rao']));
    $this->media = fn (string $kind, string $name, string $mime) => ($this->ws)(fn () => Media::create(['disk' => 'local', 'path' => "media/{$this->workspace->id}/{$name}", 'original_name' => $name, 'mime' => $mime, 'kind' => $kind, 'size' => 1000]));
    $this->quick = function (MessageTemplate $tpl) {
        $this->travel(5)->minutes(); // past the number's pacing gap
        $this->actingAs($this->owner)->post('/quick-send', ['number_id' => $this->number->id, 'contact_ids' => [$this->contact->id], 'template_id' => $tpl->id])->assertRedirect();
        $c = Campaign::withoutGlobalScopes()->latest('id')->first();
        app(CurrentWorkspace::class)->runAs($this->workspace, fn () => app(CampaignRunner::class)->tick($c->fresh()));

        return $c->fresh();
    };
});

test('image, PDF, video and audio go out as files with their captions (audio has none), recorded with the file', function () {
    $files = [
        'image' => ($this->media)('image', 'offer.jpg', 'image/jpeg'),
        'document' => ($this->media)('document', 'payout.pdf', 'application/pdf'),
        'video' => ($this->media)('video', 'demo.mp4', 'video/mp4'),
        'audio' => ($this->media)('audio', 'note.ogg', 'audio/ogg'),
    ];
    foreach ($files as $kind => $m) {
        $tpl = ($this->ws)(fn () => MessageTemplate::create(['name' => $kind, 'type' => $kind, 'body' => $kind === 'audio' ? null : "Hi {{first_name}}, your {$kind}", 'media_id' => $m->id]));
        $c = ($this->quick)($tpl);
        $sent = end($this->sent);
        expect($sent['type'])->toBe($kind)
            ->and($sent['media']['url'])->toContain("/internal/media/{$m->id}")
            ->and($sent['media']['mime'])->toBe($m->mime)
            ->and($sent['media']['file_name'])->toBe($m->original_name);
        expect($sent['caption'] ?? null)->toBe($kind === 'audio' ? null : "Hi Asha, your {$kind}");
        expect(Message::withoutGlobalScopes()->where('campaign_id', $c->id)->first())->type->toBe($kind)->media_id->toBe($m->id);
    }
    expect($this->sent)->toHaveCount(4);
});

test('a buttons template keeps its PDF: the file goes first, then the menu; the editor saves it', function () {
    $pdf = ($this->media)('document', 'payout.pdf', 'application/pdf');
    $this->actingAs($this->owner)->post('/templates', ['name' => 'Payout', 'type' => 'buttons', 'body' => 'PFA payout sheet', 'media_id' => $pdf->id,
        'payload' => ['buttons' => [['title' => 'Received']]]])->assertSessionHasNoErrors();
    $tpl = MessageTemplate::withoutGlobalScopes()->latest('id')->first();
    expect($tpl->media_id)->toBe($pdf->id);

    // Audio cannot ride along with buttons.
    $voice = ($this->media)('audio', 'note.ogg', 'audio/ogg');
    $this->actingAs($this->owner)->post('/templates', ['name' => 'X', 'type' => 'buttons', 'body' => 'Hi', 'media_id' => $voice->id, 'payload' => ['buttons' => [['title' => 'OK']]]])
        ->assertSessionHasErrors('media_id');

    $c = ($this->quick)($tpl);
    expect(collect($this->sent)->pluck('type')->all())->toBe(['document', 'interactive'])
        ->and($this->sent[0]['media']['file_name'])->toBe('payout.pdf')
        ->and($this->sent[1])->not->toHaveKey('attachment');
    expect($c)->sent->toBe(1)->failed->toBe(0);
    expect(Message::withoutGlobalScopes()->where('campaign_id', $c->id)->first())->type->toBe('interactive')->media_id->toBe($pdf->id);
});

test('a file that cannot be sent fails the recipient with the reason; nothing is sent as text alone', function (string $type, string $error, string $reason) {
    $m = ($this->media)($type === 'buttons' ? 'document' : $type, 'f', 'application/pdf');
    $tpl = ($this->ws)(fn () => MessageTemplate::create(['name' => 'T', 'type' => $type, 'body' => 'Caption', 'media_id' => $m->id,
        'payload' => $type === 'buttons' ? ['buttons' => [['id' => '1', 'title' => 'OK']]] : null]));
    $this->fail = $error;

    $c = ($this->quick)($tpl);
    expect($this->sent)->toBe([]); // no text, no menu
    expect($c)->failed->toBe(1)->sent->toBe(0);
    expect(CampaignRecipient::withoutGlobalScopes()->where('campaign_id', $c->id)->first())
        ->status->toBe('failed')->error->toBe("Attachment could not be sent: {$reason}");
})->with([
    'document, file gone (404)' => ['document', 'media_fetch_failed_404', 'the file was not found on the server (404).'],
    'video too large' => ['video', 'media_too_large', 'the file is larger than WhatsApp allows.'],
    'image, link expired' => ['image', 'media_fetch_failed_403', 'the download link expired.'],
    'buttons + PDF, upload refused' => ['buttons', 'Media upload failed on all hosts', 'WhatsApp rejected it (Media upload failed on all hosts).'],
]);

test('a file deleted from the library fails the message instead of sending the text alone', function () {
    $m = ($this->media)('image', 'gone.jpg', 'image/jpeg');
    $this->actingAs($this->owner)->post('/quick-send', ['number_id' => $this->number->id, 'contact_ids' => [$this->contact->id], 'text' => 'See the photo', 'media_id' => $m->id])->assertRedirect();
    $c = Campaign::withoutGlobalScopes()->latest('id')->first();
    ($this->ws)(fn () => $m->delete());
    app(CurrentWorkspace::class)->runAs($this->workspace, fn () => app(CampaignRunner::class)->tick($c->fresh()));

    expect($this->sent)->toBe([]);
    expect(CampaignRecipient::withoutGlobalScopes()->where('campaign_id', $c->id)->value('error'))->toBe('Attachment could not be sent: the file was deleted from the media library.');
    expect(fn () => OutboundPayload::required(999999))->toThrow(AttachmentError::class);
});

test('uploads: over the WhatsApp limit or an unsupported type is refused with a clear message', function () {
    Storage::fake('local');
    $this->actingAs($this->owner)->post('/media', ['files' => [UploadedFile::fake()->create('big.mp4', 17 * 1024, 'video/mp4')]])
        ->assertSessionHasErrors(['files.0' => 'big.mp4 is larger than 16 MB, the WhatsApp limit for this type.']);
    $this->actingAs($this->owner)->post('/media', ['files' => [UploadedFile::fake()->create('photo.jpg', 6 * 1024, 'image/jpeg')]])
        ->assertSessionHasErrors(['files.0' => 'photo.jpg is larger than 5 MB, the WhatsApp limit for this type.']);
    $this->actingAs($this->owner)->post('/media', ['files' => [UploadedFile::fake()->create('setup.exe', 10, 'application/octet-stream')]])
        ->assertSessionHasErrors(['files.0' => 'setup.exe: this file type is not supported by WhatsApp.']);
});

test('campaigns that went out text only offer "Resend attachment": nothing is resent until the owner chooses, then each recipient gets the file once', function () {
    // The customer's case: a buttons template sent without its PDF, the template now carries the PDF.
    $tpl = ($this->ws)(fn () => MessageTemplate::create(['name' => 'Payout', 'type' => 'buttons', 'body' => 'PFA payout sheet', 'payload' => ['buttons' => [['id' => '1', 'title' => 'Received']]]]));
    $c = ($this->quick)($tpl);
    expect(collect($this->sent)->pluck('type')->all())->toBe(['interactive']);
    $pdf = ($this->media)('document', 'payout.pdf', 'application/pdf');
    ($this->ws)(fn () => $tpl->forceFill(['type' => 'document', 'media_id' => $pdf->id])->save());
    CampaignRecipient::withoutGlobalScopes()->where('campaign_id', $c->id)->update(['status' => 'read']); // receipts moved it on (the customer's case)

    $this->actingAs($this->owner)->get("/campaigns/{$c->id}")->assertInertia(fn (Assert $p) => $p
        ->where('campaign.attachment_resend.count', 1)->where('campaign.attachment_resend.file', 'payout.pdf'));
    expect($this->sent)->toHaveCount(1); // nothing resent by itself

    $this->actingAs($this->owner)->post("/campaigns/{$c->id}/resend-attachment")->assertSessionHasNoErrors();
    expect(collect($this->sent)->pluck('type')->all())->toBe(['interactive', 'document'])
        ->and($this->sent[1]['caption'] ?? null)->toBeNull()
        ->and($this->sent[1]['to'])->toBe('919800000001');
    expect(Message::withoutGlobalScopes()->where('campaign_id', $c->id)->where('source', AttachmentResend::SOURCE)->first())->media_id->toBe($pdf->id);

    // Once only.
    $this->actingAs($this->owner)->get("/campaigns/{$c->id}")->assertInertia(fn (Assert $p) => $p->where('campaign.attachment_resend', null));
    $this->actingAs($this->owner)->post("/campaigns/{$c->id}/resend-attachment")->assertSessionHasErrors('campaign');
    expect($this->sent)->toHaveCount(2);

    // A campaign whose file went out is never offered.
    $doc = ($this->ws)(fn () => MessageTemplate::create(['name' => 'Doc', 'type' => 'document', 'body' => 'PFA', 'media_id' => $pdf->id]));
    $c2 = ($this->quick)($doc);
    expect(AttachmentResend::offer($c2))->toBeNull();
});
