<?php

namespace App\Http\Controllers\Api\PublicApi;

use App\Enums\VideoType;
use App\Http\Controllers\Controller;
use App\Models\Episode;
use App\Support\Episodes\Episodes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Episodes for the landing site (no login, CORS for the marketing origins, answers cached 5 minutes and invalidated by
 * any change). GET /api/public/episodes (published only; type, industry, feature, q, home=1, page, per_page ≤ 50),
 * GET /api/public/episodes/{slug} (an old address answers 301 to the current one), POST /api/public/episodes/{id}/view.
 */
class EpisodeController extends Controller
{
    private const TTL = 300;

    public function index(Request $request): JsonResponse
    {
        $f = [
            'type' => VideoType::tryFrom((string) $request->query('type'))?->value,
            'industry' => mb_substr(trim((string) $request->query('industry')), 0, 60) ?: null,
            'feature' => mb_substr(trim((string) $request->query('feature')), 0, 60) ?: null,
            'q' => mb_substr(trim((string) $request->query('q')), 0, 80) ?: null,
            'home' => $request->boolean('home'),
            'page' => max(1, min(1000, (int) $request->query('page', 1))),
            'per_page' => max(1, min(50, (int) $request->query('per_page', 24))),
        ];
        $key = 'episodes:api:'.Episodes::cacheGeneration().':list:'.md5(json_encode($f));
        $body = Cache::remember($key, self::TTL, function () use ($f) {
            $q = Episode::visible();
            $f['type'] && $q->where('video_type', $f['type']);
            $f['industry'] && $q->where('industry', $f['industry']);
            $f['feature'] && $q->where('feature', $f['feature']);
            if ($f['q']) {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $f['q']).'%';
                $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('description', 'like', $like));
            }
            $f['home'] ? $q->where('show_on_home', true)->orderByDesc('published_at')->orderByDesc('id') : $q->listOrder();
            $p = $q->paginate($f['home'] ? min($f['per_page'], 12) : $f['per_page'], ['*'], 'page', $f['page']);
            $live = Episode::visible();

            return [
                'ok' => true,
                'data' => collect($p->items())->map(fn (Episode $e) => Episodes::publicRow($e))->all(),
                'meta' => ['page' => $p->currentPage(), 'per_page' => $p->perPage(), 'total' => $p->total(), 'last_page' => $p->lastPage()],
                'filters' => [
                    'types' => array_values(array_filter(VideoType::options(), fn ($t) => (clone $live)->where('video_type', $t['key'])->exists())),
                    'industries' => (clone $live)->whereNotNull('industry')->distinct()->orderBy('industry')->pluck('industry')->all(),
                    'features' => (clone $live)->whereNotNull('feature')->distinct()->orderBy('feature')->pluck('feature')->all(),
                ],
                'social' => Episodes::social(),
                'redirects' => Episodes::redirects(),
            ];
        });

        return response()->json($body)->header('Cache-Control', 'public, max-age='.self::TTL);
    }

    public function show(string $slug): JsonResponse
    {
        $key = 'episodes:api:'.Episodes::cacheGeneration().':one:'.$slug;
        [$status, $body] = Cache::remember($key, self::TTL, function () use ($slug) {
            [$e, $moved] = Episodes::resolve($slug);
            if ($moved) {
                return [301, ['ok' => false, 'redirect' => $moved]];
            }
            if (! $e) {
                return [404, ['ok' => false, 'error' => 'not_found']];
            }
            $more = Episode::visible()->where('id', '<>', $e->id)
                ->where(fn ($q) => $q->when($e->industry, fn ($w) => $w->where('industry', $e->industry))->when($e->feature, fn ($w) => $w->orWhere('feature', $e->feature)))
                ->when(! $e->industry && ! $e->feature, fn ($q) => $q->whereRaw('1 = 0'))
                ->orderByDesc('published_at')->limit(4)->get();

            return [200, ['ok' => true, 'data' => Episodes::publicRow($e, true), 'related' => $more->map(fn ($x) => Episodes::publicRow($x))->all(), 'social' => Episodes::social()]];
        });
        $headers = ['Cache-Control' => 'public, max-age='.self::TTL];
        if ($status === 301) {
            $headers['Location'] = url('/api/public/episodes/'.$body['redirect']);
        }

        return response()->json($body, $status, $headers);
    }

    /** Counts a view: one per visitor per video per day. */
    public function view(Request $request, int $episode): JsonResponse
    {
        $e = Episode::visible()->find($episode);

        return response()->json(['ok' => true, 'counted' => $e ? Episodes::recordView($e, $request->ip(), $request->userAgent()) : false]);
    }
}
