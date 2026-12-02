<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\RunBackup;
use App\Jobs\RunRemoteBackup;
use App\Jobs\StageBackupDownload;
use App\Models\RemoteBackupRun;
use App\Support\Admin\Backups;
use App\Support\Audit;
use App\Support\Backups\RemoteBackup;
use App\Support\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Admin → Backups (super admins only; downloads need the password again). */
class BackupController extends Controller
{
    public function index(): Response
    {
        $cached = Backups::cached();

        return Inertia::render('admin/backups', [
            'backups' => $cached['items'],
            'scannedAt' => $cached['scanned_at'],
            'running' => Cache::has('admin:backup-running'),
            'schedule' => __('Nightly at 02:40 and before every deploy; kept 14 days.'),
            'remote' => [
                'settings' => [
                    'enabled' => (bool) Settings::get('backup.remote_enabled'),
                    'endpoint' => (string) Settings::get('backup.s3_endpoint'),
                    'region' => (string) (Settings::get('backup.s3_region') ?: 'auto'),
                    'bucket' => (string) Settings::get('backup.s3_bucket'),
                    'key' => (string) Settings::get('backup.s3_key'),
                    'has_secret' => (bool) Settings::get('backup.s3_secret'),
                    'prefix' => RemoteBackup::prefix(),
                ],
                'configured' => RemoteBackup::configured(),
                'key' => ['present' => RemoteBackup::key() !== null, 'fingerprint' => RemoteBackup::fingerprint(), 'revealed_at' => Settings::get('backup.key_revealed_at')],
                'running' => Cache::has('admin:remote-backup-queued') || RemoteBackupRun::where('status', 'running')->where('started_at', '>', now()->subHours(3))->exists(),
                'last_success' => RemoteBackupRun::lastSuccess()?->finished_at?->toIso8601String(),
                'runs' => RemoteBackupRun::latest('id')->limit(15)->get()->map(fn (RemoteBackupRun $r) => [
                    ...$r->only(['id', 'trigger', 'status', 'snapshot', 'db_bytes', 'media_uploaded', 'media_bytes', 'media_total', 'pruned', 'error']),
                    'started_at' => $r->started_at->toIso8601String(), 'finished_at' => $r->finished_at?->toIso8601String(),
                ]),
            ],
        ]);
    }

    /** Remote storage settings (S3-compatible). An empty secret keeps the saved one. */
    public function saveRemote(Request $request): RedirectResponse
    {
        $data = $this->remoteData($request);
        Settings::set([
            'backup.remote_enabled' => $data['enabled'], 'backup.s3_endpoint' => $data['endpoint'], 'backup.s3_region' => $data['region'],
            'backup.s3_bucket' => $data['bucket'], 'backup.s3_key' => $data['key'], 'backup.s3_secret' => $data['secret'] ?? null, 'backup.s3_prefix' => $data['prefix'],
        ], $request->user());
        Audit::log('admin.remote_backup_settings', null, ['enabled' => $data['enabled'], 'endpoint' => $data['endpoint'], 'bucket' => $data['bucket']]);
        $this->toast(__('Remote storage saved.'));

        return back();
    }

    /** Write, read back and delete a test object with the values in the form (saved secret if left empty). */
    public function testRemote(Request $request): RedirectResponse
    {
        $data = $this->remoteData($request);
        try {
            $client = RemoteBackup::client(['endpoint' => $data['endpoint'], 'region' => $data['region'], 'bucket' => $data['bucket'], 'key' => $data['key'], 'secret' => $data['secret'] ?: Settings::get('backup.s3_secret')]);
            $error = RemoteBackup::test($client);
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }
        Audit::log('admin.remote_backup_tested', null, ['ok' => $error === null]);
        $error ? $this->toast(__('Connection failed: :error', ['error' => $error]), 'error') : $this->toast(__('Connection works: a test file was written, read back and deleted.'));

        return back();
    }

    public function runRemote(Request $request): RedirectResponse
    {
        if (! RemoteBackup::configured() || ! RemoteBackup::key()) {
            $this->toast(__('Set up and enable remote storage first (and the encryption key).'), 'error');

            return back();
        }
        if (! Cache::add('admin:remote-backup-queued', 1, now()->addMinutes(10))) {
            $this->toast(__('A remote backup is already running.'), 'error');

            return back();
        }
        RunRemoteBackup::dispatch($request->user()->id);
        Audit::log('admin.remote_backup_started', null);
        $this->toast(__('Remote backup started. You will get a notification when it is done.'));

        return back();
    }

    /** Show the encryption key ONCE (password re-check); afterwards only its fingerprint. */
    public function revealKey(Request $request): RedirectResponse
    {
        $request->validate(['password' => ['required', 'string']]);
        if (! Hash::check($request->input('password'), (string) $request->user()->password)) {
            Audit::log('admin.backup_key_reauth_failed', null);
            throw ValidationException::withMessages(['password' => __('The password is incorrect.')]);
        }
        $key = RemoteBackup::key();
        if (! $key || Settings::get('backup.key_revealed_at')) {
            throw ValidationException::withMessages(['password' => __('The key was already shown once. To get a new one, run php artisan backup:key --rotate on the server.')]);
        }
        Settings::set(['backup.key_revealed_at' => now()->toIso8601String()], $request->user());
        Audit::log('admin.backup_key_revealed', null, ['fingerprint' => RemoteBackup::fingerprint()]);
        Inertia::flash('backupKey', $key);

        return back();
    }

    /** @return array{enabled: bool, endpoint: string, region: string, bucket: string, key: string, secret: ?string, prefix: string} */
    private function remoteData(Request $request): array
    {
        $data = $request->validate([
            'enabled' => ['boolean'],
            'endpoint' => ['required', 'string', 'max:200', 'regex:#^https://[A-Za-z0-9.-]+(:\d+)?/?$#'],
            'region' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9-]+$/'],
            'bucket' => ['required', 'string', 'max:63', 'regex:/^[a-z0-9][a-z0-9.-]{1,61}[a-z0-9]$/'],
            'key' => ['required', 'string', 'max:200'],
            'secret' => ['nullable', 'string', 'max:200'],
            'prefix' => ['nullable', 'string', 'max:100', 'regex:#^[A-Za-z0-9._/-]+$#'],
        ], ['endpoint.regex' => __('Use the https:// endpoint URL without a path, e.g. https://<account>.r2.cloudflarestorage.com')]);

        return [
            'enabled' => (bool) ($data['enabled'] ?? false), 'endpoint' => rtrim($data['endpoint'], '/'), 'region' => ($data['region'] ?? null) ?: 'auto',
            'bucket' => $data['bucket'], 'key' => trim($data['key']), 'secret' => $data['secret'] ?? null, 'prefix' => trim($data['prefix'] ?? 'msgcrm', '/') ?: 'msgcrm',
        ];
    }

    public function run(Request $request): RedirectResponse
    {
        if (! Cache::add('admin:backup-running', 1, now()->addMinutes(30))) {
            $this->toast(__('A backup is already running.'), 'error');

            return back();
        }
        RunBackup::dispatch($request->user()->id);
        Audit::log('admin.backup_started', null);
        $this->toast(__('Backup started. You will get a notification when it is done.'));

        return back();
    }

    /** Re-authenticate with the password, then stage the DB dump; a bell notification carries the link. */
    public function download(Request $request): RedirectResponse
    {
        $data = $request->validate(['id' => ['required', 'string', 'regex:#^(nightly|predeploy|manual)/\d{8}-\d{6}$#'], 'password' => ['required', 'string']]);
        if (! Hash::check($data['password'], (string) $request->user()->password)) {
            Audit::log('admin.backup_reauth_failed', null, ['backup' => $data['id']]);
            throw ValidationException::withMessages(['password' => __('The password is incorrect.')]);
        }
        $request->session()->put('auth.password_confirmed_at', time());
        $id = $data['id'];
        abort_unless(collect(Backups::cached()['items'])->contains('id', $id), 404);
        StageBackupDownload::dispatch($request->user()->id, $id);
        Audit::log('admin.backup_download_requested', null, ['backup' => $id]);
        $this->toast(__('Preparing the download. The link arrives in the bell and works for one hour.'));

        return back();
    }

    public function file(Request $request, string $token): BinaryFileResponse|RedirectResponse
    {
        $meta = Cache::get("backup-download:{$token}");
        $path = Backups::stagingDir()."/{$token}.sql.gz";
        if (! $meta || ($meta['user_id'] ?? null) !== $request->user()->id || ! is_file($path)) {
            $this->toast(__('This download link has expired. Request it again.'), 'error');

            return redirect('/admin/backups');
        }
        Cache::forget("backup-download:{$token}");
        Audit::log('admin.backup_downloaded', null, ['backup' => $meta['id']]);

        return response()->download($path, $meta['name'], ['Content-Type' => 'application/gzip'])->deleteFileAfterSend();
    }
}
