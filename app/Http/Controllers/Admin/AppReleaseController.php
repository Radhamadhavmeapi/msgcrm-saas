<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppRelease;
use App\Models\User;
use App\Support\AppReleases;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Admin → Android App: upload APKs, publish/unpublish, minimum version, and who runs which app version. */
class AppReleaseController extends Controller
{
    public function index(): Response
    {
        $latest = AppRelease::latestPublished();
        $since = now()->subDays(30);

        return Inertia::render('admin/app-releases', [
            'releases' => AppRelease::orderByDesc('version_code')->get()->map(fn (AppRelease $r) => [
                ...$r->only(['id', 'version_code', 'version_name', 'notes', 'apk_size', 'sha256', 'required', 'min_version_code', 'status', 'source']),
                'has_apk' => (bool) $r->apk_path, 'published_at' => $r->published_at?->toIso8601String(), 'created_at' => $r->created_at->toIso8601String(),
            ]),
            'latest' => $latest ? ['version_code' => $latest->version_code, 'version_name' => $latest->version_name] : null,
            'minimum' => AppRelease::minimumCode() ?: null,
            'versions' => DB::table('users')->whereNotNull('app_seen_at')->where('app_seen_at', '>=', $since)
                ->selectRaw('app_version_name as name, app_version_code as code, count(*) as users')
                ->groupBy('app_version_name', 'app_version_code')->orderByDesc('app_version_code')->get(),
            'outdated' => $latest ? User::query()->whereNotNull('app_seen_at')->where('app_version_code', '<', $latest->version_code)
                ->orderByDesc('app_seen_at')->limit(200)->get(['id', 'name', 'email', 'app_version_name', 'app_version_code', 'app_seen_at'])
                ->map(fn (User $u) => [...$u->only(['id', 'name', 'email', 'app_version_name', 'app_version_code']), 'app_seen_at' => $u->app_seen_at ? Carbon::parse($u->app_seen_at)->toIso8601String() : null]) : [],
            'downloadPage' => url('/app'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        $release = AppRelease::create([...$data, 'status' => 'draft', 'source' => 'admin', 'created_by' => $request->user()->id]);
        if ($request->hasFile('apk')) {
            AppReleases::attach($release, $request->file('apk'));
        }
        Audit::log('admin.app_release_created', null, ['version' => $release->version_name, 'code' => $release->version_code]);

        return back()->with('success', __('Release :v saved as a draft.', ['v' => $release->version_name]));
    }

    public function update(Request $request, AppRelease $release): RedirectResponse
    {
        $release->update($this->validated($request, $release));
        if ($request->hasFile('apk')) {
            AppReleases::attach($release, $request->file('apk'));
        }
        Audit::log('admin.app_release_updated', null, ['version' => $release->version_name, 'code' => $release->version_code]);

        return back()->with('success', __('Release saved.'));
    }

    public function publish(AppRelease $release): RedirectResponse
    {
        if (! $release->apk_path) {
            return back()->withErrors(['apk' => __('Upload the APK before publishing.')]);
        }
        $release->update(['status' => 'published', 'published_at' => $release->published_at ?? now()]);
        Audit::log('admin.app_release_published', null, ['version' => $release->version_name, 'code' => $release->version_code]);

        return back()->with('success', __('Release :v is live: the app offers it on the next launch.', ['v' => $release->version_name]));
    }

    public function unpublish(AppRelease $release): RedirectResponse
    {
        $release->update(['status' => 'draft']);
        Audit::log('admin.app_release_unpublished', null, ['version' => $release->version_name, 'code' => $release->version_code]);

        return back()->with('success', __('Release unpublished.'));
    }

    public function destroy(AppRelease $release): RedirectResponse
    {
        abort_if($release->status === 'published', 422, __('Unpublish the release first.'));
        Audit::log('admin.app_release_deleted', null, ['version' => $release->version_name, 'code' => $release->version_code]);
        AppReleases::delete($release);

        return back()->with('success', __('Release deleted.'));
    }

    /** Admins can download any release (drafts too) to test it on a phone. */
    public function apk(AppRelease $release): StreamedResponse
    {
        abort_unless($release->apk_path && Storage::disk('local')->exists($release->apk_path), 404);

        return Storage::disk('local')->download($release->apk_path, 'MsgCRM-'.$release->version_name.'.apk', ['Content-Type' => 'application/vnd.android.package-archive']);
    }

    private function validated(Request $request, ?AppRelease $release): array
    {
        $data = $request->validate([
            'version_code' => ['required', 'integer', 'min:1', 'max:2100000000', Rule::unique('app_releases', 'version_code')->ignore($release?->id)],
            'version_name' => ['required', 'string', 'max:30', 'regex:/^\d{1,3}(\.\d{1,3}){1,3}$/'],
            'notes' => ['nullable', 'string', 'max:3000'],
            'required' => ['boolean'],
            'min_version_code' => ['nullable', 'integer', 'min:1', 'lte:version_code'],
            'apk' => ['nullable', 'file', 'max:51200'],
        ], ['version_name.regex' => __('Use a version like 1.0.0.')]);
        unset($data['apk']);
        $data['required'] = (bool) ($data['required'] ?? false);

        return $data;
    }
}
