<?php

use App\Models\User;
use App\Support\Docs\HelpArticles;
use Inertia\Testing\AssertableInertia as Assert;

test('public docs need no login, are searchable content in English and Hindi', function () {
    $this->get('/docs')->assertOk()->assertInertia(fn (Assert $p) => $p->component('public/docs')
        ->where('article', null)->where('loggedIn', false)
        ->where('articles', fn ($a) => count($a) === count(HelpArticles::source()) && collect($a)->pluck('id')->contains('channels')));

    $this->get('/docs/moderation?lang=hi')->assertOk()->assertInertia(fn (Assert $p) => $p->where('locale', 'hi')
        ->where('article.id', 'moderation')->where('article.title', 'ग्रुप में स्वागत, मॉडरेशन और ऑटो-रिप्लाई'));
    $this->get('/docs/nope')->assertNotFound();
});

test('the API reference is public: endpoints, webhooks and rate limits', function () {
    $this->get('/docs/api')->assertOk()->assertInertia(fn (Assert $p) => $p->component('public/api-docs')
        ->has('spec.paths./messages')->where('events', fn ($e) => collect($e)->contains('message.incoming'))->where('backoff', [60, 300, 1800, 7200, 43200]));
});

test('the in-app help uses the same articles', function () {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user)->get('/help')->assertOk()->assertInertia(fn (Assert $p) => $p->component('help/index')
        ->where('articles', fn ($a) => collect($a)->pluck('id')->all() === array_column(HelpArticles::source(), 'id')));
});

test('sitemap lists the docs in both languages; robots allows /docs', function () {
    $xml = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml')->getContent();
    expect($xml)->toContain('/docs</loc>')->toContain('/docs/api?lang=hi</loc>')->toContain('/docs/channels</loc>')->toContain('hreflang="hi"');
    expect(file_exists(public_path('robots.txt')))->toBeFalse(); // generated per domain now
    $this->get('/robots.txt')->assertOk()->assertSee('Allow: /docs')->assertSee('Sitemap: http://localhost/sitemap.xml');
    config(['msgsaas.api_host' => 'loginapi.msgcrm.test']);
    expect($this->get('http://loginapi.msgcrm.test/robots.txt')->assertOk()->getContent())->toBe("User-agent: *\nDisallow: /\n");

    \App\Support\Settings\Settings::set(['general.robots_extra' => "User-agent: GPTBot\nDisallow: /"]);
    expect($this->get('http://localhost/robots.txt')->getContent())->toContain('User-agent: GPTBot');
    \App\Support\Settings\Settings::set(['general.search_indexing' => false]);
    expect($this->get('http://localhost/robots.txt')->getContent())->toBe("User-agent: *\nDisallow: /\n");
    $this->get('http://localhost/sitemap.xml')->assertNotFound();
});
