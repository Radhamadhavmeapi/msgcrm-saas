<?php

use App\Models\User;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Collect every UI string the frontend translates: t('...') calls plus the literal titles/descriptions
 * that layouts and <Heading> translate for the page.
 *
 * @return list<string>
 */
function frontendTranslationKeys(): array
{
    $patterns = [
        "/\\bt\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/",
        '/\\bt\\(\\s*"((?:[^"\\\\]|\\\\.)*)"/',
        "/\\b(?:title|description|label|text|toggleText|buttonText):\\s*'((?:[^'\\\\]|\\\\.)*)'/",
        "/\\b(?:title|description|label|text|toggleText|buttonText):\\s*\\n\\s*'((?:[^'\\\\]|\\\\.)*)'/",
        '/<Heading[^>]*?\\btitle="([^"]+)"/s',
        '/<Heading[^>]*?\\bdescription="([^"]+)"/s',
    ];

    $keys = [];

    foreach (File::allFiles(resource_path('js')) as $file) {
        $path = $file->getPathname();

        if (preg_match('#/(routes|actions|wayfinder|components/ui)/#', $path)) {
            continue;
        }

        $source = $file->getContents();

        foreach ($patterns as $pattern) {
            preg_match_all($pattern, $source, $m);
            foreach ($m[1] as $key) {
                $keys[] = str_replace("\\'", "'", $key);
            }
        }
    }

    foreach (File::allFiles(app_path()) as $file) {
        if (str_ends_with($file->getPathname(), 'Console/Commands/DocsDemo.php') || str_ends_with($file->getPathname(), 'Console/Commands/E2eLiveChatFixture.php')) {
            continue; // dev-only demo records for the help-centre screenshots, not UI text
        }
        preg_match_all("/'(?:title|description)' => '((?:[^'\\\\]|\\\\.)*)'/", $file->getContents(), $m);
        preg_match_all("/'features' => \\[(.*?)\\]/s", $file->getContents(), $lists);
        foreach ($lists[1] as $list) {
            preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", $list, $items);
            array_push($m[1], ...$items[1]);
        }
        foreach ($m[1] as $key) {
            $keys[] = str_replace("\\'", "'", $key);
        }
    }

    return array_values(array_unique(array_filter($keys, fn ($k) => preg_match('/[A-Za-z]/', $k))));
}

test('every frontend string has a Hindi translation', function () {
    $hindi = json_decode(File::get(lang_path('hi.json')), true);

    $missing = array_values(array_filter(frontendTranslationKeys(), fn ($key) => ! array_key_exists($key, $hindi)));

    expect($missing)->toBe([]);
});

test('translation files are valid and cover the same non-English keys', function () {
    $en = json_decode(File::get(lang_path('en.json')), true, flags: JSON_THROW_ON_ERROR);
    $hi = json_decode(File::get(lang_path('hi.json')), true, flags: JSON_THROW_ON_ERROR);

    expect(array_diff(array_keys($en), array_keys($hi)))->toBe([]);
});

test('English is the default and Hindi can be chosen', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/settings/profile')
        ->assertInertia(fn (Assert $page) => $page->where('locale', 'en'));

    $this->actingAs($user)->from('/settings/profile')
        ->post('/locale', ['locale' => 'hi'])
        ->assertRedirect('/settings/profile')
        ->assertCookie('locale', 'hi');

    expect($user->fresh()->locale)->toBe('hi');

    $this->actingAs($user->fresh())->get('/settings/profile')
        ->assertInertia(fn (Assert $page) => $page
            ->where('locale', 'hi')
            ->where('translations.Settings', 'सेटिंग्स'));
});

test('unsupported locales are rejected', function () {
    $this->post('/locale', ['locale' => 'fr'])->assertSessionHasErrors('locale');
});

test('guests get the locale from the cookie', function () {
    $this->withCookie('locale', 'hi')->get('/login')
        ->assertInertia(fn (Assert $page) => $page->where('locale', 'hi'));
});
