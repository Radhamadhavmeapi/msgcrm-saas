<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\RunBackup;
use App\Jobs\StageBackupDownload;
use App\Support\Admin\Backups;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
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
        ]);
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
        if (! \Illuminate\Support\Facades\Hash::check($data['password'], (string) $request->user()->password)) {
            Audit::log('admin.backup_reauth_failed', null, ['backup' => $data['id']]);
            throw \Illuminate\Validation\ValidationException::withMessages(['password' => __('The password is incorrect.')]);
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
