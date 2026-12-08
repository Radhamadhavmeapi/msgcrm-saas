<?php

namespace App\Http\Controllers;

use App\Models\AppRelease;
use App\Support\AppReleases;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Public Android app download page (/app), the APK itself, and the update check the app runs. */
class AppDownloadController extends Controller
{
    public function page(Request $request): Response
    {
        $latest = AppRelease::latestPublished();

        return Inertia::render('public/app-download', [
            'latest' => $latest?->toPublic(),
            'pageUrl' => url('/app'),
            'loggedIn' => (bool) $request->user(),
        ]);
    }

    /** GET /app/download/{code}.apk (published only); /app/download = the latest. */
    public function apk(?string $code = null): StreamedResponse
    {
        $code = $code ? (int) $code : null; // "10000.apk" → 10000
        $release = $code ? AppRelease::published()->where('version_code', $code)->first() : AppRelease::latestPublished();
        abort_unless($release && Storage::disk('local')->exists($release->apk_path), 404);

        return Storage::disk('local')->download($release->apk_path, 'MsgCRM-'.$release->version_name.'.apk', [
            'Content-Type' => 'application/vnd.android.package-archive', 'Cache-Control' => 'public, max-age=300',
        ]);
    }

    /** GET /api/app/latest: what the app compares itself with on launch and resume. */
    public function latest(): JsonResponse
    {
        $latest = AppRelease::latestPublished();

        return $latest
            ? response()->json($latest->toPublic())->header('Cache-Control', 'public, max-age=60')
            : response()->json(['message' => 'No release published yet.'], 404);
    }

    /**
     * POST /api/app/releases (CI): uploads a built APK as a DRAFT. Bearer token = APP_RELEASE_TOKEN in .env.
     * Never touches a published release.
     */
    public function upload(Request $request): JsonResponse
    {
        $token = (string) config('services.app_release.token');
        abort_if($token === '' || ! hash_equals($token, (string) $request->bearerToken()), 401);

        $data = $request->validate([
            'version_code' => ['required', 'integer', 'min:1', 'max:2100000000'],
            'version_name' => ['required', 'string', 'max:30', 'regex:/^\d{1,3}(\.\d{1,3}){1,3}$/'],
            'notes' => ['nullable', 'string', 'max:3000'],
            'apk' => ['required', 'file', 'max:51200'],
        ]);
        $release = AppRelease::firstOrNew(['version_code' => $data['version_code']]);
        if ($release->exists && $release->status === 'published') {
            return response()->json(['message' => 'This version is already published.'], 409);
        }
        $release->fill(['version_name' => $data['version_name'], 'status' => 'draft', 'source' => 'ci']);
        if (! empty($data['notes']) || ! $release->exists) {
            $release->notes = $data['notes'] ?? $release->notes;
        }
        $release->save();
        AppReleases::attach($release, $request->file('apk'));

        return response()->json(['id' => $release->id, 'status' => 'draft', 'sha256' => $release->sha256], 201);
    }
}
