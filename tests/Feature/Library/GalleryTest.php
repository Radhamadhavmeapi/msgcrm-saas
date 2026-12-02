<?php

use App\Enums\WorkspaceRole;
use App\Models\Flow;
use App\Models\GalleryItem;
use App\Models\MessageTemplate;
use App\Models\Plan;
use App\Models\User;
use App\Support\Flows\FlowValidator;
use App\Support\Gallery\GalleryCatalog;
use App\Support\Gallery\GallerySync;
use App\Support\Tenancy\CurrentWorkspace;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->withWorkspace('Owner Co')->create();
    $this->workspace = $this->owner->fresh()->currentWorkspace;
    $this->ws = fn (callable $fn) => app(CurrentWorkspace::class)->runAs($this->workspace, $fn);
});

test('the catalog covers 15 industries, festivals and 3 languages, with polls and numbered menus', function () {
    $templates = collect(GalleryCatalog::templates());
    expect(GalleryItem::where('kind', 'template')->count())->toBe($templates->count())
        ->and($templates->pluck('industry')->unique()->reject(fn ($i) => $i === 'all')->count())->toBe(15)
        ->and($templates->where('category', 'festival')->count())->toBeGreaterThanOrEqual(10)
        ->and($templates->where('format', 'poll')->count())->toBeGreaterThanOrEqual(5)
        ->and($templates->where('category', 'menu')->where('format', 'message')->count())->toBeGreaterThanOrEqual(3)
        ->and($templates->where('format', 'media')->count())->toBeGreaterThanOrEqual(10);
    $templates->each(fn ($t) => expect(array_keys($t['content']))->toBe(['en', 'hi', 'hinglish'], $t['slug']));
    // Flows: the eight starters, each valid, in English and Hindi.
    expect(GalleryItem::where('kind', 'flow')->pluck('slug')->sort()->values()->all())
        ->toBe(['flow-appointment', 'flow-catalog', 'flow-event', 'flow-faq', 'flow-feedback', 'flow-lead', 'flow-order', 'flow-support']);
    GalleryItem::where('kind', 'flow')->get()->each(fn ($f) => expect(FlowValidator::problems($f->content['hi']['graph']))->toBe([]));
    expect(GallerySync::run())->toBe(0); // idempotent
});

test('the gallery lists active items; search runs client side', function () {
    GalleryItem::where('slug', 'festival-holi')->update(['is_active' => false]);
    $this->actingAs($this->owner)->get('/templates/gallery')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('templates/gallery')->where('tab', 'templates')
        ->where('items', fn ($items) => collect($items)->pluck('slug')->contains('festival-diwali') && ! collect($items)->pluck('slug')->contains('festival-holi')));
    $this->actingAs($this->owner)->get('/templates/gallery?tab=flows')->assertInertia(fn (Assert $p) => $p->where('tab', 'flows')->has('items', 8));
});

test('"Use template" copies a text template (in the chosen language) to my templates', function () {
    $item = GalleryItem::where('slug', 'retail-welcome')->first();
    $r = $this->actingAs($this->owner)->post("/templates/gallery/{$item->id}/use", ['lang' => 'hinglish']);
    $copy = ($this->ws)(fn () => MessageTemplate::latest('id')->first());
    $r->assertRedirect("/templates/{$copy->id}/edit");
    expect($copy->name)->toBe('New customer welcome (Hinglish)')->and($copy->body)->toContain('swagat hai')->and($item->fresh()->uses)->toBe(1);
});

test('poll templates copy with their payload; media templates open the editor prefilled', function () {
    $poll = GalleryItem::where('slug', 'all-feedback-poll')->first();
    $this->actingAs($this->owner)->post("/templates/gallery/{$poll->id}/use", ['lang' => 'hi'])->assertRedirect();
    $copy = ($this->ws)(fn () => MessageTemplate::latest('id')->first());
    expect($copy->type)->toBe('poll')->and($copy->payload['question'])->toBe('हमारे साथ आपका अनुभव कैसा रहा?')->and($copy->payload['options'])->toHaveCount(4);

    $media = GalleryItem::where('slug', 'festival-diwali')->first();
    $this->actingAs($this->owner)->post("/templates/gallery/{$media->id}/use", ['lang' => 'en'])->assertRedirect("/templates/create?gallery={$media->id}&lang=en");
    $this->actingAs($this->owner)->get("/templates/create?gallery={$media->id}&lang=hi")->assertInertia(fn (Assert $p) => $p
        ->where('prefill.type', 'image')->where('prefill.media_type', 'image')->where('prefill.body', fn ($b) => str_contains($b, 'दीपावली')));
});

test('"Use flow" creates a draft flow; plans without the flow builder are refused', function () {
    $item = GalleryItem::where('slug', 'flow-feedback')->first();
    $this->actingAs($this->owner)->post("/flows/gallery/{$item->id}/use", ['lang' => 'en'])->assertRedirect();
    $flow = ($this->ws)(fn () => Flow::latest('id')->first());
    expect($flow->status)->toBe('draft')->and($flow->name)->toBe('Feedback / CSAT')->and($flow->trigger['keywords'])->toContain('feedback');

    $plan = Plan::create(['name' => 'Basic', 'price' => 0, 'features' => ['webhooks'], 'is_active' => true]);
    $this->workspace->forceFill(['plan_id' => $plan->id])->save();
    $this->actingAs($this->owner)->post("/flows/gallery/{$item->id}/use")->assertForbidden();
});

test('viewers cannot copy from the gallery', function () {
    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer->id, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);
    $item = GalleryItem::where('slug', 'retail-welcome')->first();

    $this->actingAs($viewer)->get('/templates/gallery')->assertOk();
    $this->actingAs($viewer)->post("/templates/gallery/{$item->id}/use")->assertForbidden();
});

test('admins manage the gallery: add, edit, hide; built-ins cannot be deleted', function () {
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin)->get('/admin/gallery')->assertOk()->assertInertia(fn (Assert $p) => $p->component('admin/gallery'));

    $this->actingAs($admin)->post('/admin/gallery', [
        'title' => 'Monsoon sale', 'industry' => 'retail', 'category' => 'offer', 'format' => 'poll', 'is_active' => true,
        'content' => ['en' => ['question' => 'Pick a deal', 'options' => ['Shoes', 'Bags', '']], 'hi' => ['question' => '', 'options' => []]],
    ])->assertRedirect()->assertSessionHasNoErrors();
    $custom = GalleryItem::where('title', 'Monsoon sale')->first();
    expect($custom->type)->toBe('poll')->and(array_keys($custom->content))->toBe(['en'])->and($custom->content['en']['payload']['options'])->toBe(['Shoes', 'Bags']);

    $builtin = GalleryItem::where('slug', 'retail-welcome')->first();
    $this->actingAs($admin)->patch("/admin/gallery/{$builtin->id}", ['is_active' => false])->assertRedirect();
    expect($builtin->fresh()->is_active)->toBeFalse();
    $this->actingAs($admin)->delete("/admin/gallery/{$builtin->id}")->assertSessionHasErrors('item');
    $this->actingAs($admin)->delete("/admin/gallery/{$custom->id}")->assertRedirect();
    expect(GalleryItem::find($custom->id))->toBeNull();

    $this->actingAs($this->owner)->get('/admin/gallery')->assertForbidden();
});
