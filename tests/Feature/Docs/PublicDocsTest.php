<?php

use App\Models\HelpArticleOverride;
use App\Models\HelpFeedback;
use App\Models\User;
use App\Support\Docs\HelpCentre;
use App\Support\Settings\Settings;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => HelpCentre::flush());

test('every guide is complete: both languages, the six sections, known links, images on disk', function () {
    expect(HelpCentre::problems())->toBe([]);
    // A real public/docs folder makes nginx answer /docs itself (301 to /docs/, then 403): images live in public/docs-img.
    expect(is_dir(public_path('docs')))->toBeFalse();
    $heads = ['en' => ['What this does', 'Before you start', 'Steps', 'Check it worked', 'Tips & common mistakes', 'Next'], 'hi' => ['यह क्या करता है', 'शुरू करने से पहले', 'स्टेप्स', 'जाँचें कि काम हुआ', 'टिप्स और आम गलतियाँ', 'आगे क्या']];
    foreach (HelpCentre::files() as $slug => $f) {
        foreach (['en', 'hi'] as $loc) {
            preg_match_all('/^## (.+)$/m', $f[$loc]['body'], $m);
            expect(array_map('trim', $m[1]))->toBe($heads[$loc], "{$slug} ({$loc}) headings");
            expect($f[$loc]['title'])->not->toBe('', "{$slug} ({$loc}) title");
            // White-label: no product name in prose (real technical names such as the X-MsgCRM-Signature header live in code).
            expect(preg_replace(['/```.*?```/s', '/`[^`]*`/'], '', $f[$loc]['body']))->not->toContain('MsgCRM');
        }
    }
    $path = collect(HelpCentre::index('en', 'X'))->whereNotNull('path')->sortBy('path')->pluck('path')->all();
    expect($path)->toBe([1, 2, 3, 4, 5, 6]);
});

test('public docs need no login: index, guide in English and Hindi, journey, 404', function () {
    $slug = collect(HelpCentre::index('en', 'X'))->firstWhere('path', 4)['slug'];
    $this->get('/docs')->assertOk()->assertInertia(fn (Assert $p) => $p->component('public/docs')
        ->where('article', null)->where('loggedIn', false)->has('sections', 12)
        ->where('articles', fn ($a) => count($a) === count(HelpCentre::files())));

    $this->get("/docs/{$slug}")->assertOk()->assertSee('<noscript>', false)->assertInertia(fn (Assert $p) => $p
        ->where('article.slug', $slug)->where('article.journey.step', 4)->where('article.journey.total', 6)
        ->where('article.html', fn ($h) => str_contains($h, '<h2 id="steps">') && ! str_contains($h, ':app'))
        ->where('article.toc', fn ($t) => count($t) >= 6));

    $hiTitle = HelpCentre::fileText($slug, 'hi')['title'];
    $this->get("/docs/{$slug}?lang=hi")->assertOk()->assertInertia(fn (Assert $p) => $p->where('locale', 'hi')
        ->where('article.title', fn ($t) => str_contains($hiTitle, ':app') || $t === $hiTitle)
        ->where('article.html', fn ($h) => ! preg_match('#href="/docs/[a-z0-9-]+"#', $h))); // Hindi links keep ?lang=hi
    $this->get('/docs/nope-nope')->assertNotFound();
});

test('markdown is rendered safely: raw HTML escaped, callouts, lazy images, in-app links', function () {
    $out = HelpCentre::render("## Steps\n\n<script>alert(1)</script>\n\n> [!WARNING]\n> Go slow.\n\n[Next](/docs/campaigns) [API](/docs/api) [x](javascript:alert(1))\n\n![Alt](/docs-img/x.webp)", 'en', 'Acme', 'help');
    expect($out['html'])->not->toContain('<script>')->toContain('callout-warning')->toContain('href="/help/campaigns"')
        ->toContain('href="/docs/api"')->not->toContain('javascript:')->toContain('loading="lazy"')->toContain('data-zoom');
    expect($out['toc'])->toBe([['id' => 'steps', 'text' => 'Steps', 'level' => 2]]);
});

test('search finds guides by title and body, in Hindi too', function () {
    $r = $this->getJson('/docs/search?q=QR')->assertOk()->json('results');
    expect($r)->not->toBeEmpty();
    expect($this->getJson('/docs/search?q=x')->json('results'))->toBe([]);
    expect($this->getJson('/docs/search?q=QR&lang=hi')->json('results'))->not->toBeEmpty();
});

test('feedback is stored once per visitor and can carry a comment', function () {
    $slug = array_key_first(HelpCentre::files());
    $this->postJson('/docs/feedback', ['slug' => $slug, 'locale' => 'en', 'helpful' => false])->assertOk();
    $this->postJson('/docs/feedback', ['slug' => $slug, 'locale' => 'en', 'helpful' => false, 'comment' => 'Step 3 unclear'])->assertOk();
    expect(HelpFeedback::count())->toBe(1)->and(HelpFeedback::first()->comment)->toBe('Step 3 unclear');
    $this->postJson('/docs/feedback', ['slug' => 'nope-nope', 'locale' => 'en', 'helpful' => true])->assertNotFound();
});

test('the in-app help uses the same guides with in-app links', function () {
    $user = User::factory()->withWorkspace()->create();
    $slug = collect(HelpCentre::index('en', 'X'))->firstWhere('path', 1)['slug'];
    $this->actingAs($user)->get('/help')->assertOk()->assertInertia(fn (Assert $p) => $p->component('help/index')
        ->where('articles', fn ($a) => count($a) === count(HelpCentre::files())));
    $this->actingAs($user)->get("/help/{$slug}")->assertOk()->assertInertia(fn (Assert $p) => $p->where('article.slug', $slug)
        ->where('article.html', fn ($h) => ! preg_match('#href="/docs/(?!api)[a-z0-9-]+#', $h)));
});

test('admins edit, hide and reset a guide; others cannot', function () {
    $slug = array_key_first(HelpCentre::files());
    $admin = User::factory()->create(['is_super_admin' => true, 'email_verified_at' => now()]);
    $this->actingAs($admin)->get('/admin/help-centre')->assertOk()->assertInertia(fn (Assert $p) => $p->component('admin/help-centre')->where('problems', []));
    $this->actingAs($admin)->get("/admin/help-centre/{$slug}")->assertOk();
    $this->actingAs($admin)->put("/admin/help-centre/{$slug}/en", ['title' => 'Edited title', 'summary' => 'S', 'body' => "## What this does\n\nNew text", 'hidden' => false])->assertRedirect();
    HelpCentre::flush();
    $this->get("/docs/{$slug}")->assertInertia(fn (Assert $p) => $p->where('article.title', 'Edited title')->where('article.edited', true));
    $this->actingAs($admin)->put("/admin/help-centre/{$slug}/en", ['title' => 'Edited title', 'body' => 'x', 'hidden' => true]);
    HelpCentre::flush();
    auth()->logout();
    $this->get("/docs/{$slug}")->assertNotFound();
    $this->actingAs($admin)->delete("/admin/help-centre/{$slug}/en")->assertRedirect();
    expect(HelpArticleOverride::count())->toBe(0);

    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user)->get('/admin/help-centre')->assertForbidden();
    $this->actingAs($user)->put("/admin/help-centre/{$slug}/en", ['title' => 'x', 'body' => 'x'])->assertForbidden();
});

test('the API reference is public: endpoints, webhooks and rate limits', function () {
    $this->get('/docs/api')->assertOk()->assertInertia(fn (Assert $p) => $p->component('public/api-docs')
        ->has('spec.paths./messages')->where('events', fn ($e) => collect($e)->contains('message.incoming'))->where('backoff', [60, 300, 1800, 7200, 43200]));
});

test('sitemap lists the docs in both languages; robots allows /docs', function () {
    $slug = array_key_first(HelpCentre::files());
    $xml = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml')->getContent();
    expect($xml)->toContain('/docs</loc>')->toContain('/docs/api?lang=hi</loc>')->toContain("/docs/{$slug}</loc>")->toContain('hreflang="hi"');
    expect(file_exists(public_path('robots.txt')))->toBeFalse(); // generated per domain now
    $this->get('/robots.txt')->assertOk()->assertSee('Allow: /docs')->assertSee('Sitemap: http://localhost/sitemap.xml');
    config(['msgsaas.api_host' => 'loginapi.msgcrm.test']);
    expect($this->get('http://loginapi.msgcrm.test/robots.txt')->assertOk()->getContent())->toBe("User-agent: *\nDisallow: /\n");

    Settings::set(['general.robots_extra' => "User-agent: GPTBot\nDisallow: /"]);
    expect($this->get('http://localhost/robots.txt')->getContent())->toContain('User-agent: GPTBot');
    Settings::set(['general.search_indexing' => false]);
    expect($this->get('http://localhost/robots.txt')->getContent())->toBe("User-agent: *\nDisallow: /\n");
    $this->get('http://localhost/sitemap.xml')->assertNotFound();
});
