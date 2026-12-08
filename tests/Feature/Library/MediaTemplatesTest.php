<?php

use App\Enums\WorkspaceRole;
use App\Models\Contact;
use App\Models\Media;
use App\Models\MediaFolder;
use App\Models\MessageTemplate;
use App\Models\Plan;
use App\Models\User;
use App\Support\Messaging\OutboundPayload;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    $this->owner = User::factory()->withWorkspace('Owner Co')->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
    $this->agent = User::factory()->create();
    $this->workspace->users()->attach($this->agent->id, ['role' => WorkspaceRole::Agent->value]);
    legacyAgentPermissions($this->workspace);
    $this->agent->switchWorkspace($this->workspace);
});

function upload($test, $user, array $files, array $extra = [])
{
    return $test->actingAs($user)->post('/media', ['files' => $files, ...$extra]);
}

test('uploads images with a thumbnail, rejects unsupported and oversized files', function () {
    upload($this, $this->agent, [UploadedFile::fake()->image('offer.jpg', 1200, 800)])->assertSessionHasNoErrors();
    $m = Media::withoutGlobalScopes()->first();
    expect($m)->kind->toBe('image')->width->toBe(1200)->workspace_id->toBe($this->workspace->id)->thumb_path->not->toBeNull();
    Storage::disk('local')->assertExists([$m->path, $m->thumb_path]);

    upload($this, $this->agent, [UploadedFile::fake()->create('virus.exe', 10)])->assertSessionHasErrors('files.0');
    upload($this, $this->agent, [UploadedFile::fake()->create('big.jpg', 6000, 'image/jpeg')])->assertSessionHasErrors('files.0');
    upload($this, $this->agent, [UploadedFile::fake()->create('fake.png', 10, 'text/html')])->assertSessionHasErrors('files.0');
    upload($this, $this->agent, [UploadedFile::fake()->create('menu.pdf', 200, 'application/pdf')])->assertSessionHasNoErrors();
    expect(Media::withoutGlobalScopes()->count())->toBe(2);
});

test('plan storage limit is enforced', function () {
    $plan = Plan::create(['name' => 'Tiny', 'price' => 0, 'max_storage_mb' => 1, 'is_active' => true]);
    $this->workspace->forceFill(['plan_id' => $plan->id])->save();

    upload($this, $this->owner, [UploadedFile::fake()->create('a.pdf', 700, 'application/pdf')])->assertSessionHasNoErrors();
    upload($this, $this->owner, [UploadedFile::fake()->create('b.pdf', 700, 'application/pdf')])->assertSessionHasErrors('files.0');
});

test('files are private to the workspace; the engine gets a signed URL', function () {
    upload($this, $this->owner, [UploadedFile::fake()->image('a.png')]);
    $m = Media::withoutGlobalScopes()->first();

    $this->actingAs($this->agent)->get("/media/{$m->id}/file")->assertOk();
    $other = User::factory()->withWorkspace('Other')->create();
    $this->actingAs($other)->get("/media/{$m->id}/file")->assertNotFound();
    $this->get("/internal/media/{$m->id}")->assertForbidden(); // unsigned
    $this->get($m->engineUrl())->assertOk();
    $this->get(str_replace('media/'.$m->id, 'media/'.($m->id + 1), $m->engineUrl()))->assertForbidden(); // tampered
});

test('templates validate per type and build engine payloads', function () {
    upload($this, $this->owner, [UploadedFile::fake()->image('a.jpg')]);
    $img = Media::withoutGlobalScopes()->first();

    $this->actingAs($this->agent)->post('/templates', ['name' => 'Empty', 'type' => 'text', 'body' => ''])->assertSessionHasErrors('body');
    $this->actingAs($this->agent)->post('/templates', ['name' => 'No media', 'type' => 'image'])->assertSessionHasErrors('media_id');
    $this->actingAs($this->agent)->post('/templates', ['name' => 'Wrong kind', 'type' => 'video', 'media_id' => $img->id])->assertSessionHasErrors('media_id');
    $this->actingAs($this->agent)->post('/templates', ['name' => 'Bad poll', 'type' => 'poll', 'payload' => ['question' => 'Q', 'options' => ['A'], 'selectable' => 1]])->assertSessionHasErrors('payload.options');
    $this->actingAs($this->agent)->post('/templates', ['name' => 'Bad loc', 'type' => 'location', 'payload' => ['lat' => 100, 'lng' => 0]])->assertSessionHasErrors('payload.lat');

    $this->actingAs($this->agent)->post('/templates', ['name' => 'Offer', 'type' => 'image', 'media_id' => $img->id, 'body' => 'Hi {{first_name|there}}'])->assertRedirect('/templates');
    $this->actingAs($this->agent)->post('/templates', ['name' => 'Poll', 'type' => 'poll', 'payload' => ['question' => 'Pick', 'options' => ['A', 'B'], 'selectable' => 5]])->assertSessionHasNoErrors();

    $tpl = MessageTemplate::withoutGlobalScopes()->where('name', 'Offer')->first();
    $contact = new Contact(['name' => 'Asha Rao', 'phone' => '919876543210']);
    $payload = app(CurrentWorkspace::class)->runAs($this->workspace, fn () => OutboundPayload::fromTemplate($tpl->load('media'), $contact));
    expect($payload)->type->toBe('image')->caption->toBe('Hi Asha')->and($payload['media']['url'])->toContain('/internal/media/'.$img->id)->toContain('signature=');
    expect(MessageTemplate::withoutGlobalScopes()->where('name', 'Poll')->first()->payload['selectable'])->toBe(2);

    // Media used by a template cannot be deleted.
    $this->actingAs($this->owner)->delete("/media/{$img->id}")->assertSessionHasErrors('media');
});

test('templates are isolated, duplicated, and only managers delete them', function () {
    $this->actingAs($this->agent)->post('/templates', ['name' => 'Hello', 'type' => 'text', 'body' => 'Hi']);
    $tpl = MessageTemplate::withoutGlobalScopes()->first();

    $other = User::factory()->withWorkspace('Other')->create();
    $this->actingAs($other)->get("/templates/{$tpl->id}/edit")->assertNotFound();
    $this->actingAs($other)->get('/templates')->assertInertia(fn (Assert $p) => $p->has('templates.data', 0));

    $this->actingAs($this->agent)->post("/templates/{$tpl->id}/duplicate")->assertRedirect();
    expect(MessageTemplate::withoutGlobalScopes()->count())->toBe(2);
    $this->actingAs($this->agent)->delete("/templates/{$tpl->id}")->assertForbidden();
    $this->actingAs($this->owner)->delete("/templates/{$tpl->id}")->assertRedirect();

    foreach (['/templates', '/templates/create?type=poll', '/media'] as $url) {
        $this->actingAs($this->agent)->get($url)->assertOk();
    }
    $this->actingAs($this->agent)->getJson('/media/picker?kind=image')->assertOk()->assertJsonPath('data', []);
});

test('folders group files; deleting a folder keeps its files', function () {
    $this->actingAs($this->agent)->post('/media/folders', ['name' => 'Diwali'])->assertSessionHasNoErrors();
    $folder = MediaFolder::withoutGlobalScopes()->first();
    upload($this, $this->agent, [UploadedFile::fake()->image('a.jpg')], ['folder_id' => $folder->id]);
    expect(Media::withoutGlobalScopes()->first()->folder_id)->toBe($folder->id);

    $this->actingAs($this->agent)->delete("/media/folders/{$folder->id}")->assertForbidden();
    $this->actingAs($this->owner)->delete("/media/folders/{$folder->id}")->assertRedirect();
    expect(Media::withoutGlobalScopes()->first()->folder_id)->toBeNull();
});
