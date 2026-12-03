<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HelpArticleOverride;
use App\Models\HelpFeedback;
use App\Support\Audit;
use App\Support\Branding\Brand;
use App\Support\Docs\HelpCentre;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Admin → Help centre: edit guides (per language, stored as overrides of the Markdown files) and read "Was this helpful?" results. */
class HelpCentreController extends Controller
{
    public function index(): Response
    {
        $votes = HelpFeedback::query()->select('slug', DB::raw('SUM(helpful = 1) as yes'), DB::raw('SUM(helpful = 0) as no'), DB::raw('SUM(comment IS NOT NULL) as comments'))
            ->groupBy('slug')->get()->keyBy('slug');
        $hi = collect(HelpCentre::index('hi', ':app', true))->keyBy('slug');

        return Inertia::render('admin/help-centre', [
            'sections' => HelpCentre::sections('en'),
            'articles' => collect(HelpCentre::index('en', ':app', true))->map(fn ($a) => [
                ...collect($a)->only(['slug', 'section', 'title', 'minutes', 'level', 'edited', 'hidden'])->all(),
                'title_hi' => $hi[$a['slug']]['title'] ?? null,
                'edited_hi' => (bool) ($hi[$a['slug']]['edited'] ?? false),
                'yes' => (int) ($votes[$a['slug']]->yes ?? 0),
                'no' => (int) ($votes[$a['slug']]->no ?? 0),
                'comments' => (int) ($votes[$a['slug']]->comments ?? 0),
            ])->values(),
            'comments' => HelpFeedback::whereNotNull('comment')->latest()->limit(50)->get()->map(fn ($f) => [
                'id' => $f->id, 'slug' => $f->slug, 'locale' => $f->locale, 'helpful' => $f->helpful, 'comment' => $f->comment, 'source' => $f->source, 'at' => $f->created_at?->toIso8601String(),
            ]),
            'totals' => ['yes' => (int) HelpFeedback::where('helpful', true)->count(), 'no' => (int) HelpFeedback::where('helpful', false)->count()],
            'problems' => HelpCentre::problems(),
        ]);
    }

    public function edit(string $slug): Response
    {
        abort_unless(isset(HelpCentre::files()[$slug]), 404);
        $versions = [];
        foreach (HelpCentre::LOCALES as $loc) {
            $file = HelpCentre::fileText($slug, $loc);
            $o = HelpArticleOverride::where(['slug' => $slug, 'locale' => $loc])->first();
            $versions[$loc] = [
                'title' => $o->title ?? $file['title'] ?? '',
                'summary' => $o->summary ?? $file['summary'] ?? '',
                'body' => $o->body ?? $file['body'] ?? '',
                'hidden' => (bool) ($o->hidden ?? false),
                'edited' => (bool) $o,
                'has_file' => (bool) $file,
                'updated_at' => $o?->updated_at?->toIso8601String(),
            ];
        }

        return Inertia::render('admin/help-centre-edit', [
            'slug' => $slug,
            'meta' => HelpCentre::files()[$slug]['meta'],
            'versions' => $versions,
            'feedback' => HelpFeedback::where('slug', $slug)->latest()->limit(50)->get(['helpful', 'comment', 'locale', 'source', 'created_at']),
        ]);
    }

    public function update(Request $request, string $slug, string $locale): RedirectResponse
    {
        abort_unless(isset(HelpCentre::files()[$slug]) && in_array($locale, HelpCentre::LOCALES, true), 404);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'summary' => ['nullable', 'string', 'max:300'],
            'body' => ['required', 'string', 'max:200000'],
            'hidden' => ['boolean'],
        ]);
        HelpArticleOverride::updateOrCreate(['slug' => $slug, 'locale' => $locale], [...$data, 'hidden' => (bool) ($data['hidden'] ?? false), 'updated_by' => $request->user()->id]);
        HelpCentre::flush();
        Audit::log('admin.help_article_updated', null, ['slug' => $slug, 'locale' => $locale]);
        $this->toast(__('Guide saved.'));

        return back();
    }

    public function reset(string $slug, string $locale): RedirectResponse
    {
        HelpArticleOverride::where(['slug' => $slug, 'locale' => $locale])->delete();
        HelpCentre::flush();
        Audit::log('admin.help_article_reset', null, ['slug' => $slug, 'locale' => $locale]);
        $this->toast(__('Guide reset to the default text.'));

        return back();
    }

    public function preview(Request $request, Brand $brand): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:200000'], 'locale' => ['required', 'in:en,hi']]);

        return response()->json(HelpCentre::render($data['body'], $data['locale'], $brand->appName, 'docs'));
    }
}
