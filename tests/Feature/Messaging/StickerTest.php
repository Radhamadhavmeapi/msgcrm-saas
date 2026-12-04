<?php

use App\Models\Media;
use App\Models\MediaFolder;
use App\Models\Message;
use App\Models\Sticker;
use App\Models\User;
use App\Models\WaNumber;
use App\Support\Engine\Signature;
use App\Support\Inbox\Inbox;
use App\Support\Messaging\DirectSender;
use App\Support\Messaging\OutboundPayload;
use App\Support\Stickers\Stickers;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

// Stickers: received ones saved once in the library, "Make sticker" (engine conversion faked), sending as a real
// sticker from Live Chat, quick replies / flows / templates. Nothing is sent.
function webp(int $seed = 1): string
{
    $im = imagecreatetruecolor(64, 64);
    imagesavealpha($im, true);
    imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
    imagefilledellipse($im, 32, 32, 40, 40, imagecolorallocate($im, $seed * 40 % 255, 120, 0));
    ob_start();
    imagewebp($im);

    return (string) ob_get_clean();
}

beforeEach(function () {
    Storage::fake('local');
    $this->owner = User::factory()->withWorkspace('Patel Sweets')->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
    $this->calls = [];
    $this->convert = fn () => Http::response(['data' => base64_encode(webp(7)), 'animated' => false, 'note' => null, 'size' => 100], 200);
    Http::fake(function (Request $r) {
        $this->calls[] = ['path' => parse_url($r->url(), PHP_URL_PATH), 'data' => $r->data()];
        if (str_ends_with($r->url(), '/stickers/convert')) {
            return ($this->convert)();
        }

        return Http::response(['wa_message_id' => 'W'.Str::random(10)], 202);
    });
    $this->ws = fn (callable $fn) => app(CurrentWorkspace::class)->runAs($this->workspace, $fn);
    $this->number = ($this->ws)(fn () => WaNumber::factory()->create(['workspace_id' => $this->workspace->id, 'status' => 'connected', 'phone' => '919152346237']));
    $this->chat = ($this->ws)(fn () => Inbox::outgoing(app(DirectSender::class)->send($this->number, '919811100001', ['type' => 'text', 'text' => 'Hi'], 'quick_send')));
    $this->event = function (string $event, array $data) {
        $body = json_encode(['event' => $event, 'number_id' => $this->number->id, 'data' => $data]);
        $h = Signature::headers('test-engine-secret', 'POST', '/internal/engine/events', $body);
        $this->call('POST', '/internal/engine/events', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_ENGINE_TIMESTAMP' => $h['X-Engine-Timestamp'], 'HTTP_X_ENGINE_SIGNATURE' => $h['X-Engine-Signature']], $body)->assertOk();
    };
    $this->receive = function (string $id, string $bytes) {
        ($this->event)('message.incoming', ['wa_message_id' => $id, 'from' => '919811100001', 'type' => 'sticker', 'body' => null]);
        ($this->event)('message.media', ['wa_message_id' => $id, 'data' => base64_encode($bytes), 'mime' => 'image/webp']);
    };
});

test('received stickers are saved in the library once (same file = same sticker) and drawn as stickers', function () {
    ($this->receive)('S1', webp(1));
    ($this->receive)('S2', webp(1));
    ($this->receive)('S3', webp(2));
    expect(Sticker::withoutGlobalScopes()->where('workspace_id', $this->workspace->id)->count())->toBe(2)
        ->and(Sticker::withoutGlobalScopes()->first()->source)->toBe('received');
    $m = Message::withoutGlobalScopes()->where('wa_message_id', 'S2')->first();
    $card = ($this->ws)(fn () => Inbox::messageCard($m));
    expect($card)->toMatchArray(['type' => 'sticker'])->and($card['media']['mime'])->toBe('image/webp');
    expect(Stickers::animated(webp()))->toBeFalse()->and(Stickers::animated('RIFF....WEBPVP8X'.chr(0).chr(0).chr(0).chr(0).chr(0x02)))->toBeTrue();
});

test('make a sticker: converted by the engine with the workspace as pack name, kept in the Stickers folder', function () {
    $this->actingAs($this->owner)->post('/live-chat/stickers', ['file' => UploadedFile::fake()->image('logo.png', 600, 300), 'tag' => 'thanks'], ['Accept' => 'application/json'])
        ->assertCreated()->assertJsonPath('sticker.tag', 'thanks')->assertJsonPath('note', null);
    $convert = collect($this->calls)->firstWhere('path', '/stickers/convert');
    expect($convert['data']['pack'])->toBe('Patel Sweets')->and($convert['data']['url'])->toContain('/internal/media/');
    $s = Sticker::withoutGlobalScopes()->sole();
    $sm = Media::withoutGlobalScopes()->find($s->media_id);
    expect($s->source)->toBe('made')->and($sm->mime)->toBe('image/webp')->and($sm->width)->toBe(512)
        ->and(MediaFolder::withoutGlobalScopes()->find($sm->folder_id)->name)->toBe('Stickers')
        // the uploaded original is not kept
        ->and(Media::withoutGlobalScopes()->withTrashed()->where('original_name', 'like', 'sticker-source%')->count())->toBe(0);

    // The same picture again: no duplicate. A too-big animation: a still sticker with a note.
    $this->convert = fn () => Http::response(['data' => base64_encode(webp(9)), 'animated' => false, 'note' => 'animation_too_large', 'size' => 100], 200);
    $this->actingAs($this->owner)->post('/live-chat/stickers', ['file' => UploadedFile::fake()->image('dance.gif')], ['Accept' => 'application/json'])
        ->assertCreated()->assertJsonPath('note', 'The animation was too large for a sticker, so it was saved as a still sticker.');

    // Refused: not a picture, engine says too large.
    $this->actingAs($this->owner)->post('/live-chat/stickers', ['file' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('file');
    $this->convert = fn () => Http::response(['error' => 'sticker_too_large'], 422);
    $this->actingAs($this->owner)->post('/live-chat/stickers', ['file' => UploadedFile::fake()->image('huge.png')], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('file');
    expect(Sticker::withoutGlobalScopes()->count())->toBe(2);
});

test('send a sticker from Live Chat as a real sticker; it shows under Recent; favourite and tag', function () {
    ($this->receive)('S1', webp(1));
    $s = Sticker::withoutGlobalScopes()->sole();
    $this->actingAs($this->owner)->postJson("/live-chat/{$this->chat->id}/messages", ['sticker_id' => $s->id])->assertOk()
        ->assertJsonPath('message.type', 'sticker')->assertJsonPath('message.media.id', $s->media_id);
    $sent = collect($this->calls)->where('path', '/numbers/'.$this->number->id.'/messages')->last()['data'];
    expect($sent['type'])->toBe('sticker')->and($sent['media']['mime'])->toBe('image/webp');

    $this->actingAs($this->owner)->patchJson("/live-chat/stickers/{$s->id}", ['favourite' => true, 'tag' => 'smile'])->assertOk();
    $this->actingAs($this->owner)->getJson('/live-chat/stickers')->assertJsonPath('recent.0.id', $s->id)->assertJsonPath('favourites.0.tag', 'smile');
    $this->actingAs($this->owner)->getJson('/live-chat/stickers?q=nothing')->assertJsonCount(0, 'library');
    $this->actingAs($this->owner)->deleteJson("/live-chat/stickers/{$s->id}")->assertOk();
    expect(Sticker::withoutGlobalScopes()->count())->toBe(0)->and(Media::withoutGlobalScopes()->find($s->media_id))->not->toBeNull();
});

test('quick replies, flows and templates send a library sticker as a sticker (a picture with text stays a picture)', function () {
    ($this->receive)('S1', webp(1));
    $media = Media::withoutGlobalScopes()->find(Sticker::withoutGlobalScopes()->sole()->media_id);
    expect(OutboundPayload::text('', null, $media)['type'])->toBe('sticker')
        ->and(OutboundPayload::forMedia($media)['type'])->toBe('sticker')
        ->and(OutboundPayload::text('Hello', null, $media)['type'])->toBe('image');
    $plain = ($this->ws)(fn () => Media::forceCreate(['workspace_id' => $this->workspace->id, 'disk' => 'local', 'path' => 'x.webp', 'original_name' => 'x.webp', 'mime' => 'image/webp', 'kind' => 'image', 'size' => 10]));
    expect(OutboundPayload::forMedia($plain)['type'])->toBe('image');
});
