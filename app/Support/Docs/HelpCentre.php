<?php

namespace App\Support\Docs;

use App\Models\HelpArticleOverride;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\MarkdownConverter;

/**
 * The help centre: beginner guides as Markdown in resources/docs/{en,hi}/<slug>.md (front matter + body),
 * sections in resources/docs/sections.json, screenshots in public/docs-img (not public/docs: a folder there would shadow the /docs route in nginx). One source for the public
 * docs (/docs) and the in-app Help (/help). Admins can override a guide per language (help_article_overrides);
 * "Reset" falls back to the file. ":app" becomes the brand name (white-label).
 */
class HelpCentre
{
    public const LOCALES = ['en', 'hi'];

    public const LEVELS = ['beginner', 'intermediate', 'advanced'];

    /** Front matter keys that only the English file sets (shared by every language). */
    private const SHARED = ['section', 'order', 'minutes', 'level', 'app', 'path', 'next'];

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $files = null;

    /** @var array<string, HelpArticleOverride>|null */
    private static ?array $overrides = null;

    public static function root(): string
    {
        return resource_path('docs');
    }

    /** Forget per-request memo (after an admin edit, and in tests). */
    public static function flush(): void
    {
        self::$files = null;
        self::$overrides = null;
    }

    /** @return list<array{id: string, title: string, icon: string}> */
    public static function sections(string $locale): array
    {
        $raw = json_decode((string) @file_get_contents(self::root().'/sections.json'), true) ?: [];

        return array_map(fn ($s) => ['id' => $s['id'], 'title' => $s[$locale] ?? $s['en'], 'icon' => $s['icon'] ?? 'book'], $raw);
    }

    /**
     * Every guide file, parsed: slug => [meta (shared), en => [title, summary, keywords, body], hi => [...]|null].
     *
     * @return array<string, array<string, mixed>>
     */
    public static function files(): array
    {
        if (self::$files !== null) {
            return self::$files;
        }
        $out = [];
        foreach (glob(self::root().'/en/*.md') ?: [] as $file) {
            $slug = basename($file, '.md');
            if (! preg_match('/^[a-z0-9-]{2,60}$/', $slug)) {
                continue;
            }
            [$meta, $body] = self::parse((string) file_get_contents($file));
            $entry = [
                'meta' => [
                    'section' => (string) ($meta['section'] ?? 'faq'),
                    'order' => (int) ($meta['order'] ?? 99),
                    'minutes' => max(1, (int) ($meta['minutes'] ?? 5)),
                    'level' => in_array($meta['level'] ?? '', self::LEVELS, true) ? $meta['level'] : 'beginner',
                    'app' => (string) ($meta['app'] ?? ''),
                    'path' => isset($meta['path']) && $meta['path'] !== '' ? (int) $meta['path'] : null,
                    'next' => array_values(array_filter((array) ($meta['next'] ?? []))),
                ],
                'en' => self::localized($meta, $body),
                'hi' => null,
            ];
            $hi = self::root()."/hi/{$slug}.md";
            if (is_file($hi)) {
                [$hm, $hb] = self::parse((string) file_get_contents($hi));
                $entry['hi'] = self::localized($hm + array_diff_key($meta, array_flip(['title', 'summary', 'keywords'])), $hb);
            }
            $out[$slug] = $entry;
        }

        return self::$files = $out;
    }

    /** @return array<string, HelpArticleOverride> keyed "slug:locale" */
    private static function overrides(): array
    {
        if (self::$overrides !== null) {
            return self::$overrides;
        }
        try {
            $rows = Schema::hasTable('help_article_overrides') ? HelpArticleOverride::all() : collect();
        } catch (\Throwable) {
            $rows = collect();
        }

        return self::$overrides = $rows->keyBy(fn ($o) => "{$o->slug}:{$o->locale}")->all();
    }

    /**
     * The text of one guide in one language: override → language file → English file.
     *
     * @return array{title: string, summary: string, keywords: string, body: string, edited: bool, fallback: bool, hidden: bool}|null
     */
    public static function text(string $slug, string $locale): ?array
    {
        $f = self::files()[$slug] ?? null;
        if (! $f) {
            return null;
        }
        $o = self::overrides()["{$slug}:{$locale}"] ?? null;
        $hiddenEn = (bool) (self::overrides()["{$slug}:en"]->hidden ?? false);
        if ($o) {
            return ['title' => $o->title, 'summary' => (string) $o->summary, 'keywords' => $f[$locale]['keywords'] ?? $f['en']['keywords'], 'body' => $o->body, 'edited' => true, 'fallback' => false, 'hidden' => $o->hidden || $hiddenEn];
        }
        $l = $f[$locale] ?? null;
        $fallback = $l === null;
        if ($fallback && $locale !== 'en') {
            return self::text($slug, 'en') ? [...self::text($slug, 'en'), 'fallback' => true] : null;
        }
        $l ??= $f['en'];

        return [...$l, 'edited' => false, 'fallback' => $fallback, 'hidden' => $hiddenEn];
    }

    /** The file version (for the admin "Reset" diff). */
    public static function fileText(string $slug, string $locale): ?array
    {
        return self::files()[$slug][$locale] ?? null;
    }

    /**
     * Index of guides (no bodies), in section + order sequence.
     *
     * @return list<array<string, mixed>>
     */
    public static function index(string $locale, string $appName, bool $withHidden = false): array
    {
        $order = array_flip(array_column(self::sections('en'), 'id'));
        $list = [];
        foreach (self::files() as $slug => $f) {
            $t = self::text($slug, $locale);
            if (! $t || (! $withHidden && $t['hidden'])) {
                continue;
            }
            $list[] = [
                'slug' => $slug,
                ...$f['meta'],
                'title' => self::brand($t['title'], $appName),
                'summary' => self::brand($t['summary'], $appName),
                'edited' => $t['edited'],
                'hidden' => $t['hidden'],
            ];
        }
        usort($list, fn ($a, $b) => [$order[$a['section']] ?? 99, $a['order'], $a['title']] <=> [$order[$b['section']] ?? 99, $b['order'], $b['title']]);

        return $list;
    }

    /**
     * One guide rendered for display.
     *
     * @param  'docs'|'help'  $base  link target: public docs or in-app Help
     * @return array<string, mixed>|null
     */
    public static function article(string $slug, string $locale, string $appName, string $base = 'docs'): ?array
    {
        $t = self::text($slug, $locale);
        if (! $t || $t['hidden']) {
            return null;
        }
        $f = self::files()[$slug];
        $index = collect(self::index($locale, $appName));
        $rendered = self::render($t['body'], $locale, $appName, $base);
        $pathList = $index->whereNotNull('path')->sortBy('path')->values();
        $pos = $f['meta']['path'] ? $pathList->search(fn ($a) => $a['slug'] === $slug) : false;
        $pick = fn ($a) => $a ? ['slug' => $a['slug'], 'title' => $a['title']] : null;
        $section = collect(self::sections($locale))->firstWhere('id', $f['meta']['section']);

        return [
            'slug' => $slug,
            ...$f['meta'],
            'section_title' => $section['title'] ?? $f['meta']['section'],
            'title' => self::brand($t['title'], $appName),
            'summary' => self::brand($t['summary'], $appName),
            'html' => $rendered['html'],
            'toc' => $rendered['toc'],
            'edited' => $t['edited'],
            'fallback' => $t['fallback'],
            'next' => $index->whereIn('slug', $f['meta']['next'])->map($pick)->values()->all(),
            'journey' => $pos === false ? null : [
                'step' => $pos + 1,
                'total' => $pathList->count(),
                'prev' => $pick($pathList[$pos - 1] ?? null),
                'next' => $pick($pathList[$pos + 1] ?? null),
                'steps' => $pathList->map($pick)->all(),
            ],
        ];
    }

    /**
     * Full-text search over titles, summaries, keywords, headings and bodies.
     *
     * @return list<array{slug: string, title: string, summary: string, section: string, snippet: string}>
     */
    public static function search(string $q, string $locale, string $appName, int $limit = 12): array
    {
        $terms = array_values(array_filter(preg_split('/\s+/u', mb_strtolower(trim($q))) ?: [], fn ($w) => mb_strlen($w) >= 2));
        if (! $terms) {
            return [];
        }
        $sections = collect(self::sections($locale))->pluck('title', 'id');
        $hits = [];
        foreach (self::index($locale, $appName) as $a) {
            $t = self::text($a['slug'], $locale);
            $plain = self::plain(self::brand($t['body'], $appName));
            $fields = [
                [mb_strtolower($a['title']), 10], [mb_strtolower($t['keywords'].' '.($locale !== 'en' ? (self::files()[$a['slug']]['en']['keywords'] ?? '') : '')), 6],
                [mb_strtolower($a['summary']), 4], [mb_strtolower($plain), 1],
            ];
            $score = 0;
            foreach ($terms as $w) {
                $found = false;
                foreach ($fields as [$text, $weight]) {
                    if ($text !== '' && mb_strpos($text, $w) !== false) {
                        $score += $weight;
                        $found = true;
                    }
                }
                if (! $found) {
                    $score = 0;
                    break; // every word must appear somewhere
                }
            }
            if ($score > 0) {
                $hits[] = ['slug' => $a['slug'], 'title' => $a['title'], 'summary' => $a['summary'], 'section' => $sections[$a['section']] ?? '', 'snippet' => self::snippet($plain, $terms), 'score' => $score];
            }
        }
        usort($hits, fn ($x, $y) => $y['score'] <=> $x['score']);

        return array_map(fn ($h) => array_diff_key($h, ['score' => 1]), array_slice($hits, 0, $limit));
    }

    /**
     * Markdown → safe HTML (raw HTML escaped, unsafe links dropped) + table of contents.
     *
     * @return array{html: string, toc: list<array{id: string, text: string, level: int}>}
     */
    public static function render(string $markdown, string $locale, string $appName, string $base = 'docs'): array
    {
        $key = 'help:html:'.sha1($markdown.'|'.$locale.'|'.$appName.'|'.$base.'|'.self::assetStamp());

        return Cache::remember($key, 86400, function () use ($markdown, $locale, $appName, $base) {
            $env = new Environment(['html_input' => 'escape', 'allow_unsafe_links' => false, 'max_nesting_level' => 20]);
            $env->addExtension(new CommonMarkCoreExtension);
            $env->addExtension(new GithubFlavoredMarkdownExtension);
            $html = (string) (new MarkdownConverter($env))->convert($markdown);

            // Headings: stable ids + table of contents (h2, h3).
            $toc = [];
            $used = [];
            $html = preg_replace_callback('#<h([23])>(.*?)</h\1>#s', function ($m) use (&$toc, &$used) {
                $text = trim(html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_HTML5));
                $id = Str::slug($text) ?: 'section';
                if (! preg_match('/^[a-z]/', $id)) {
                    $id = 's-'.$id;
                }
                $n = $used[$id] = ($used[$id] ?? 0) + 1;
                $id .= $n > 1 ? "-{$n}" : '';
                if (preg_match('/[^\x00-\x7F]/', $text)) {
                    $id = 'section-'.(count($toc) + 1); // Hindi headings: transliterated slugs are unreadable
                }
                $toc[] = ['id' => $id, 'text' => $text, 'level' => (int) $m[1]];

                return "<h{$m[1]} id=\"{$id}\">{$m[2]}</h{$m[1]}>";
            }, $html);

            // Callouts: > [!TIP] / [!NOTE] / [!WARNING].
            $labels = ['tip' => __('Tip', [], $locale), 'note' => __('Note', [], $locale), 'warning' => __('Warning', [], $locale)];
            $html = preg_replace_callback('#<blockquote>\s*<p>\[!(TIP|NOTE|WARNING)\]\s*(?:<br\s*/?>)?\s*#i', function ($m) use ($labels) {
                $k = strtolower($m[1]);

                return "<blockquote class=\"callout callout-{$k}\"><p class=\"callout-title\">".e($labels[$k]).'</p><p>';
            }, $html);
            $html = str_replace('<p></p>', '', $html);

            // Screenshots: lazy, sized (no layout shift), zoomable.
            $html = preg_replace_callback('#<img src="([^"]+)" alt="([^"]*)"\s*/?>#', function ($m) {
                $size = '';
                if (str_starts_with($m[1], '/docs-img/') && ! str_contains($m[1], '..')) {
                    $info = @getimagesize(public_path(ltrim($m[1], '/')));
                    if ($info) {
                        $size = " width=\"{$info[0]}\" height=\"{$info[1]}\"";
                    }
                }

                return "<img src=\"{$m[1]}\" alt=\"{$m[2]}\" loading=\"lazy\" decoding=\"async\" data-zoom{$size}>";
            }, $html);

            $html = str_replace(['<table>', '</table>'], ['<div class="table-wrap"><table>', '</table></div>'], $html);
            $html = self::links($html, $locale, $base);

            return ['html' => self::brand($html, e($appName)), 'toc' => array_map(fn ($t) => [...$t, 'text' => self::brand($t['text'], $appName)], $toc)];
        });
    }

    /** /docs/<slug> links → /help/<slug> in the app; ?lang=hi on public Hindi pages. */
    private static function links(string $html, string $locale, string $base): string
    {
        return preg_replace_callback('#href="/docs(/[a-z0-9-]+)?(\#[^"]*)?"#', function ($m) use ($locale, $base) {
            $path = $m[1] ?? '';
            $hash = $m[2] ?? '';
            if ($path === '/img') {
                return $m[0];
            }
            $lang = $locale === 'hi' ? '?lang=hi' : '';
            if ($path === '/api') {
                return "href=\"/docs/api{$lang}{$hash}\" target=\"_blank\" rel=\"noopener\"";
            }
            if ($base === 'help') {
                return 'href="/help'.$path.$hash.'"';
            }

            return 'href="/docs'.$path.$lang.$hash.'"';
        }, $html);
    }

    /** Changes when screenshots are regenerated, so cached HTML picks up new image sizes. */
    private static function assetStamp(): string
    {
        $f = public_path('docs-img/manifest.json');

        return is_file($f) ? (string) filemtime($f) : '0';
    }

    public static function brand(string $s, string $appName): string
    {
        return str_replace(':app', $appName, $s);
    }

    /** Markdown → plain text for search. */
    public static function plain(string $md): string
    {
        $s = preg_replace('/```.*?```/s', ' ', $md);
        $s = preg_replace('/!\[[^\]]*\]\([^)]*\)/', ' ', (string) $s);
        $s = preg_replace('/\[([^\]]*)\]\([^)]*\)/', '$1', (string) $s);
        $s = preg_replace('/[#>*_`|~]+|\[!(TIP|NOTE|WARNING)\]/', ' ', (string) $s);

        return trim((string) preg_replace('/\s+/u', ' ', (string) $s));
    }

    /** @param list<string> $terms */
    private static function snippet(string $plain, array $terms): string
    {
        $lower = mb_strtolower($plain);
        $pos = null;
        foreach ($terms as $w) {
            $p = mb_strpos($lower, $w);
            if ($p !== false && ($pos === null || $p < $pos)) {
                $pos = $p;
            }
        }
        $start = max(0, ($pos ?? 0) - 60);
        $out = mb_substr($plain, $start, 180);

        return ($start > 0 ? '… ' : '').$out.(mb_strlen($plain) > $start + 180 ? ' …' : '');
    }

    /** @return array{0: array<string, mixed>, 1: string} front matter + body */
    public static function parse(string $raw): array
    {
        $raw = str_replace("\r\n", "\n", $raw);
        if (! preg_match('/^---\n(.*?)\n---\n?(.*)$/s', $raw, $m)) {
            return [[], $raw];
        }
        $meta = [];
        foreach (explode("\n", $m[1]) as $line) {
            if (! preg_match('/^([a-z_]+):\s*(.*)$/', $line, $l)) {
                continue;
            }
            $v = trim((string) preg_replace('/\s+#\s.*$/', '', $l[2]));
            if (preg_match('/^\[(.*)\]$/', $v, $list)) {
                $v = array_values(array_filter(array_map(fn ($x) => trim($x, " \t\"'"), explode(',', $list[1]))));
            } elseif (preg_match('/^(["\'])(.*)\1$/', $v, $q)) {
                $v = $q[2];
            }
            $meta[$l[1]] = $v;
        }

        return [$meta, ltrim($m[2], "\n")];
    }

    /** @param array<string, mixed> $meta @return array{title: string, summary: string, keywords: string, body: string} */
    private static function localized(array $meta, string $body): array
    {
        return [
            'title' => (string) ($meta['title'] ?? ''),
            'summary' => (string) ($meta['summary'] ?? ''),
            'keywords' => is_array($meta['keywords'] ?? null) ? implode(', ', $meta['keywords']) : (string) ($meta['keywords'] ?? ''),
            'body' => $body,
        ];
    }

    /** Guides whose front matter or links point at things that don't exist (used by tests and Admin → Help centre). @return list<string> */
    public static function problems(): array
    {
        $files = self::files();
        $sections = array_column(self::sections('en'), 'id');
        $out = [];
        foreach ($files as $slug => $f) {
            if (! in_array($f['meta']['section'], $sections, true)) {
                $out[] = "{$slug}: unknown section {$f['meta']['section']}";
            }
            foreach ($f['meta']['next'] as $n) {
                if (! isset($files[$n])) {
                    $out[] = "{$slug}: next → missing {$n}";
                }
            }
            foreach (self::LOCALES as $loc) {
                $body = $f[$loc]['body'] ?? null;
                if ($body === null) {
                    $out[] = "{$slug}: no {$loc} file";

                    continue;
                }
                preg_match_all('#\]\(/docs/([a-z0-9-]+)#', $body, $links);
                foreach (array_unique($links[1]) as $l) {
                    if ($l !== 'api' && $l !== 'img' && ! isset($files[$l])) {
                        $out[] = "{$slug} ({$loc}): link to missing /docs/{$l}";
                    }
                }
                preg_match_all('#\]\((/docs-img/[^)\s]+)\)#', $body, $imgs);
                foreach (array_unique($imgs[1]) as $img) {
                    if (! is_file(public_path(ltrim($img, '/')))) {
                        $out[] = "{$slug} ({$loc}): missing image {$img}";
                    }
                }
            }
        }

        return $out;
    }
}
