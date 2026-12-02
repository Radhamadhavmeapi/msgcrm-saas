<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/** System page actions: retry or forget failed jobs. */
class SystemActionController extends Controller
{
    public function retry(string $uuid): RedirectResponse
    {
        abort_unless(DB::table('failed_jobs')->where('uuid', $uuid)->exists(), 404);
        Artisan::call('queue:retry', ['id' => [$uuid]]);
        Audit::log('admin.failed_job_retried', null, ['uuid' => $uuid]);
        $this->toast(__('Job sent back to the queue.'));

        return back();
    }

    public function retryAll(): RedirectResponse
    {
        $n = DB::table('failed_jobs')->count();
        Artisan::call('queue:retry', ['id' => ['all']]);
        Audit::log('admin.failed_job_retried', null, ['uuid' => 'all', 'count' => $n]);
        $this->toast(trans_choice(':count job sent back to the queue.|:count jobs sent back to the queue.', $n, ['count' => $n]));

        return back();
    }

    public function forgetAll(): RedirectResponse
    {
        $n = DB::table('failed_jobs')->delete();
        Audit::log('admin.failed_job_deleted', null, ['uuid' => 'all', 'count' => $n]);
        $this->toast(__('Failed jobs cleared.'));

        return back();
    }

    public function forget(string $uuid): RedirectResponse
    {
        DB::table('failed_jobs')->where('uuid', $uuid)->delete();
        Audit::log('admin.failed_job_deleted', null, ['uuid' => $uuid]);
        $this->toast(__('Failed job removed.'));

        return back();
    }
}
