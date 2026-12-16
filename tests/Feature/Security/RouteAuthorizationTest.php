<?php

use App\Models\User;
use App\Support\Permissions\WorkspacePermissions;
use Illuminate\Routing\Route as RouteDef;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/*
 * Route-level authorization sweeps (pre-launch security review). They walk the real route table,
 * so a new route that forgets its middleware, permission module or tenant scope fails here.
 */

/** Routes reachable without logging in, reviewed one by one. Anything new must be added on purpose. */
const PUBLIC_ROUTES = [
    'GET /', 'POST /', 'PUT /', 'PATCH /', 'DELETE /', 'OPTIONS /', 'QUERY /',              // "/" redirects (any method)
    'GET login', 'POST login', 'GET register', 'POST register', 'GET forgot-password', 'POST forgot-password',
    'GET reset-password/{token}', 'POST reset-password', 'GET two-factor-challenge', 'POST two-factor-challenge',
    'POST locale', 'GET invitations/{token}', 'GET up', 'GET health', 'GET robots.txt', 'GET sitemap.xml', 'GET manifest.webmanifest',
    'GET u/journey/{person}', 'POST u/journey/{person}',                                      // customer-journey e-mail unsubscribe (signed URL)
    'GET docs', 'GET docs/api', 'GET docs/{article}', 'GET docs/search', 'POST docs/feedback', 'OPTIONS api/public/leads', 'POST api/public/leads', 'GET api/public/partner-plans', 'OPTIONS api/public/partner-plans',
    'GET api/public/episodes', 'OPTIONS api/public/episodes', 'GET api/public/episodes/{slug}', 'OPTIONS api/public/episodes/{slug}', // episodes for msgcrm.in (published only)
    'POST api/public/episodes/{episode}/view', 'OPTIONS api/public/episodes/{episode}/view', 'GET p/{slug}', 'GET p/-/clear', 'GET api/v1/openapi.json',
    'GET app', 'GET app/download/{code?}', 'GET api/app/latest',                              // Android app download + update check (published releases only)
    'POST api/app/releases',                                                                  // CI APK upload: bearer token (APP_RELEASE_TOKEN), drafts only
    'GET c/{slug}', 'GET f/{slug}', 'POST f/{slug}', 'GET w/{key}.js',                   // public links, forms, widget
    'POST hooks/flows/{token}', 'POST hooks/in/{token}', 'POST hooks/razorpay/{reseller?}', // token / HMAC authenticated
    'POST internal/engine/events', 'GET internal/media/{media}',                         // engine: HMAC / signed URL
    'GET storage/{path}', 'PUT storage/{path}',                                         // signed temporary URLs only
    'GET broadcasting/auth', 'POST broadcasting/auth',                                  // checks the session itself
];

function routeKeys(callable $filter): array
{
    $out = [];
    foreach (Route::getRoutes() as $r) {
        /** @var RouteDef $r */
        if (str_starts_with($r->uri(), '_inertia/') || ! $filter($r)) {
            continue; // Inertia devtools: local environment only
        }
        foreach (array_diff($r->methods(), ['HEAD']) as $m) {
            $out[] = "{$m} {$r->uri()}";
        }
    }
    sort($out);

    return array_values(array_unique($out));
}

function isAuthenticated(RouteDef $r): bool
{
    $mw = implode(',', $r->gatherMiddleware());

    return str_contains($mw, 'auth') || str_contains($mw, 'Authenticate');
}

test('only the reviewed routes are public', function () {
    $public = routeKeys(fn (RouteDef $r) => ! isAuthenticated($r));
    $expected = PUBLIC_ROUTES;
    sort($expected);

    expect(array_values(array_diff($public, $expected)))->toBe([], 'New public routes: review them and add to PUBLIC_ROUTES');
});

test('guests never get a page or an action on an authenticated route', function () {
    Http::fake();
    $bad = [];
    foreach (Route::getRoutes() as $r) {
        if (! isAuthenticated($r) || str_starts_with($r->uri(), 'api/v1') || str_starts_with($r->uri(), '_inertia/')) {
            continue;
        }
        $uri = preg_replace('/\{[^}]+\?\}/', '', preg_replace('/\{[^}?]+\}/', '1', $r->uri()));
        foreach (array_diff($r->methods(), ['HEAD']) as $m) {
            $status = $this->call($m, '/'.ltrim($uri, '/'))->getStatusCode();
            if ($status < 300 || $status >= 500) {
                $bad[] = "{$m} {$r->uri()} → {$status}";
            }
        }
        auth()->logout();
    }
    expect($bad)->toBe([]);
});

test('the API refuses requests without a key on every endpoint', function () {
    $bad = [];
    foreach (Route::getRoutes() as $r) {
        if (! str_starts_with($r->uri(), 'api/v1') || $r->uri() === 'api/v1/openapi.json') {
            continue;
        }
        $uri = preg_replace('/\{[^}]+\}/', '1', $r->uri());
        foreach (array_diff($r->methods(), ['HEAD']) as $m) {
            $status = $this->json($m, '/'.$uri)->getStatusCode();
            if ($status !== 401 && $status !== 429) {
                $bad[] = "{$m} {$r->uri()} → {$status}";
            }
        }
    }
    expect($bad)->toBe([]);
});

test('every workspace route needs a permission module, except a reviewed membership-only list', function () {
    $membershipOnly = ['dashboard', 'saved-views.store', 'saved-views.destroy', 'support.index', 'support.show', 'support.store', 'support.reply', 'support.close', 'support.file'];
    $unmapped = [];
    foreach (Route::getRoutes() as $r) {
        if (! in_array('workspace', $r->gatherMiddleware(), true)) {
            continue;
        }
        foreach (array_diff($r->methods(), ['HEAD']) as $m) {
            if (WorkspacePermissions::forRoute($r->getName(), $m) === null && ! in_array($r->getName(), $membershipOnly, true)) {
                $unmapped[] = "{$m} {$r->uri()} ({$r->getName()})";
            }
        }
    }
    expect($unmapped)->toBe([]);
});

test('reseller panel routes refuse a customer who is not a reseller', function () {
    Http::fake();
    $customer = User::factory()->withWorkspace('Not a reseller')->create();
    $bad = [];
    foreach (Route::getRoutes() as $r) {
        if (! str_starts_with((string) $r->getName(), 'reseller.')) {
            continue;
        }
        $uri = preg_replace('/\{[^}]+\?\}/', '', preg_replace('/\{[^}?]+\}/', '1', $r->uri()));
        foreach (array_diff($r->methods(), ['HEAD']) as $m) {
            $status = $this->actingAs($customer)->call($m, '/'.ltrim($uri, '/'))->getStatusCode();
            if ($status < 300 || $status >= 500) {
                $bad[] = "{$m} {$r->uri()} → {$status}";
            }
        }
    }
    expect($bad)->toBe([]);
});

test('no workspace route reads, changes or deletes another workspace\'s records', function () {
    Http::fake(['*' => Http::response(['ok' => true, 'wa_message_id' => 'X'], 200)]);
    Queue::fake();
    $a = User::factory()->withWorkspace('Tenant A')->create();
    $b = User::factory()->withWorkspace('Tenant B')->create();
    $wsB = $b->fresh()->currentWorkspace;

    // One record of every kind in workspace B (raw rows: no global scope, no model events).
    $mk = function (string $table, array $attrs) use ($wsB): int {
        $row = $attrs;
        if (Schema::hasColumn($table, 'workspace_id')) {
            $row['workspace_id'] = $wsB->id;
        }
        foreach (['created_at', 'updated_at'] as $c) {
            if (Schema::hasColumn($table, $c)) {
                $row[$c] = now()->subDay();
            }
        }

        return DB::table($table)->insertGetId($row);
    };
    $num = $mk('wa_numbers', ['connect_method' => 'qr', 'status' => 'connected', 'phone' => '919000000777']);
    $contact = $mk('contacts', ['phone' => '919000000778', 'source' => 'manual']);
    $pipeline = $mk('pipelines', ['name' => 'B pipeline']);
    $stage = $mk('pipeline_stages', ['pipeline_id' => $pipeline, 'name' => 'New']);
    $deal = $mk('deals', ['pipeline_id' => $pipeline, 'stage_id' => $stage, 'title' => 'B deal']);
    $flow = $mk('flows', ['name' => 'B flow', 'status' => 'draft', 'trigger' => '{}', 'graph' => '{"nodes":[],"edges":[]}']);
    $link = $mk('chat_links', ['slug' => 'b-link', 'name' => 'B', 'phone' => '919000000777']);
    $endpoint = $mk('webhook_endpoints', ['url' => 'https://example.com/h', 'secret' => 's', 'events' => '[]']);
    $media = $mk('media', ['path' => 'x/y.jpg', 'original_name' => 'y.jpg', 'mime' => 'image/jpeg', 'kind' => 'image', 'size' => 1]);
    $channel = $mk('wa_channels', ['wa_number_id' => $num, 'jid' => '1@newsletter', 'name' => 'B channel']);
    $ids = [
        'number' => ['wa_numbers', $num], 'contact' => ['contacts', $contact], 'deal' => ['deals', $deal], 'flow' => ['flows', $flow],
        'pipeline' => ['pipelines', $pipeline], 'link' => ['chat_links', $link], 'endpoint' => ['webhook_endpoints', $endpoint], 'media' => ['media', $media],
        'channel' => ['wa_channels', $channel],
        'group' => ['wa_groups', $mk('wa_groups', ['wa_number_id' => $num, 'jid' => '1@g.us'])],
        'conversation' => ['conversations', $mk('conversations', ['wa_number_id' => $num, 'phone' => '919000000778', 'contact_id' => $contact])],
        'task' => ['contact_tasks', $mk('contact_tasks', ['title' => 'B task', 'contact_id' => $contact])],
        'template' => ['message_templates', $mk('message_templates', ['name' => 'B tpl', 'type' => 'text', 'body' => 'hi'])],
        'campaign' => ['campaigns', $mk('campaigns', ['name' => 'B camp', 'number_ids' => json_encode([$num]), 'status' => 'paused'])],
        'segment' => ['segments', $mk('segments', ['name' => 'B seg', 'type' => 'static'])],
        'rule' => ['keyword_rules', $mk('keyword_rules', ['name' => 'B rule', 'match_type' => 'exact', 'keywords' => '["hi"]'])],
        'scheduled' => ['scheduled_messages', $mk('scheduled_messages', ['name' => 'B sch', 'audience' => '{}', 'time' => '10:00', 'start_date' => now()->toDateString()])],
        'product' => ['products', $mk('products', ['name' => 'B product'])],
        'company' => ['companies', $mk('companies', ['name' => 'B co'])],
        'field' => ['custom_fields', $mk('custom_fields', ['key' => 'b_field', 'label' => 'B', 'type' => 'text'])],
        'tag' => ['tags', $mk('tags', ['name' => 'B tag'])],
        'greeting' => ['date_greetings', $mk('date_greetings', ['name' => 'B greet', 'field_key' => 'birthday'])],
        'source' => ['knowledge_sources', $mk('knowledge_sources', ['name' => 'B src', 'type' => 'text'])],
        'widget' => ['chat_widgets', $mk('chat_widgets', ['key' => str_repeat('b', 20), 'name' => 'B', 'chat_link_id' => $link, 'settings' => '{}'])],
        'form' => ['chat_forms', $mk('chat_forms', ['slug' => 'b-form', 'name' => 'B', 'fields' => '[]', 'settings' => '{}'])],
        'integration' => ['integrations', $mk('integrations', ['type' => 'generic', 'name' => 'B', 'token' => str_repeat('b', 40)])],
        'label' => ['chat_labels', $mk('chat_labels', ['name' => 'B label'])],
        'reply' => ['quick_replies', $mk('quick_replies', ['shortcut' => 'b', 'title' => 'B', 'body' => 'x'])],
        'import' => ['contact_imports', $mk('contact_imports', ['file_path' => 'x.csv', 'original_name' => 'x.csv'])],
        'folder' => ['media_folders', $mk('media_folders', ['name' => 'B folder'])],
        'warmup' => ['warmups', $mk('warmups', ['number_ids' => json_encode([$num]), 'started_on' => now()->toDateString()])],
        'note' => ['contact_notes', $mk('contact_notes', ['contact_id' => $contact, 'body' => 'B note'])],
        'item' => ['deal_items', $mk('deal_items', ['deal_id' => $deal, 'name' => 'B item'])],
        'version' => ['flow_versions', $mk('flow_versions', ['flow_id' => $flow, 'version' => 1, 'graph' => '{}'])],
        'delivery' => ['webhook_deliveries', $mk('webhook_deliveries', ['webhook_endpoint_id' => $endpoint, 'event' => 'x', 'payload' => '{}'])],
        'key' => ['api_keys', $mk('api_keys', ['name' => 'B key', 'prefix' => 'bbbbbbbb', 'key_hash' => str_repeat('0', 64), 'scopes' => '[]'])],
        'message' => ['messages', $mk('messages', ['wa_number_id' => $num, 'direction' => 'out', 'status' => 'sent', 'source' => 'manual'])],
        'branch' => ['branches', $mk('branches', ['name' => 'B branch'])],
        'sticker' => ['stickers', $mk('stickers', ['media_id' => $media, 'hash' => str_repeat('b', 64), 'source' => 'made'])],
    ];
    $postTable = ['group-posts' => ['group_posts', ['wa_number_id' => $num, 'name' => 'B post', 'group_jids' => '[]']], 'status-posts' => ['status_posts', ['wa_number_id' => $num, 'type' => 'text']], 'channel-posts' => ['channel_posts', ['wa_channel_id' => $channel, 'type' => 'text']]];
    foreach ($postTable as $k => [$t, $attrs]) {
        $postTable[$k] = [$t, $mk($t, $attrs)];
    }
    // Params that are not tenant records (or are covered elsewhere): reviewed here on purpose.
    $notTenant = ['tab', 'section', 'index', 'action', 'view', 'user', 'member', 'invitation', 'ticket', 'payment', 'invoice', 'file'];

    $snapshot = fn () => collect([...$ids, ...$postTable])->mapWithKeys(fn ($v) => [$v[0].'#'.$v[1] => json_encode(DB::table($v[0])->find($v[1]))])->all();
    $before = $snapshot();
    $leaks = [];
    $unknown = [];
    $calls = 0;

    foreach (Route::getRoutes() as $r) {
        if (! in_array('workspace', $r->gatherMiddleware(), true) || $r->parameterNames() === []) {
            continue;
        }
        $uri = $r->uri();
        $tested = false;
        foreach ($r->parameterNames() as $p) {
            if ($p === 'post') {
                $kind = collect(array_keys($postTable))->first(fn ($k) => str_contains($uri, $k));
                $uri = $kind ? str_replace('{post}', (string) $postTable[$kind][1], $uri) : str_replace('{post}', '1', $uri);
                $tested = $tested || (bool) $kind;
            } elseif (isset($ids[$p])) {
                $uri = preg_replace('/\{'.$p.'\??\}/', (string) $ids[$p][1], $uri);
                $tested = true;
            } elseif (in_array($p, $notTenant, true)) {
                $uri = preg_replace('/\{'.$p.'\??\}/', '1', $uri);
            } else {
                $unknown[] = "{$p} in {$r->uri()}";
            }
        }
        if (! $tested) {
            continue;
        }
        foreach (array_diff($r->methods(), ['HEAD']) as $m) {
            $res = $this->actingAs($a)->call($m, '/'.$uri, ['name' => 'Hijacked', 'title' => 'Hijacked', 'body' => 'Hijacked']);
            $calls++;
            $status = $res->getStatusCode();
            if ($m === 'GET' && $status < 300) {
                $leaks[] = "GET {$r->uri()} → {$status}";
            }
        }
    }

    fwrite(STDERR, "cross-tenant sweep: {$calls} requests\n");
    expect($calls)->toBeGreaterThan(120);

    $after = $snapshot();
    $changed = array_keys(array_diff_assoc($before, $after));
    expect($unknown)->toBe([], 'Route parameters without a tenant record in this test: add them to $ids or $notTenant')
        ->and($leaks)->toBe([])
        ->and($changed)->toBe([], 'Workspace B rows changed or deleted by workspace A');
});
