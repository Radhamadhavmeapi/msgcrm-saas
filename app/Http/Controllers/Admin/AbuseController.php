<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Support\Admin\AbuseSignals;
use App\Support\Admin\Admin360;
use App\Support\Audit;
use App\Support\Notify;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Abuse & safety: workspaces with abuse signals in the last 24 h, and what has been done about them. */
class AbuseController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/abuse', [
            'flagged' => AbuseSignals::flagged(),
            'restricted' => Workspace::with('owner:id,name,email')->where(fn ($q) => $q->whereNotNull('sending_suspended_at')->orWhereNotNull('throttle_per_hour'))->latest('updated_at')->limit(50)->get()
                ->map(fn (Workspace $w) => ['id' => $w->id, 'name' => $w->name, 'owner' => $w->owner?->email, 'paused' => $w->sending_suspended_at !== null, 'reason' => $w->sending_suspended_reason,
                    'since' => $w->sending_suspended_at?->toIso8601String(), 'throttle' => $w->throttle_per_hour]),
            'thresholds' => ['failure_rate' => AbuseSignals::FAILURE_RATE, 'optouts' => AbuseSignals::OPTOUTS, 'spike' => AbuseSignals::SPIKE],
        ]);
    }

    /** warn | throttle | pause | review (hide for N days). */
    public function act(Request $request, Workspace $workspace): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['warn', 'throttle', 'pause', 'review'])],
            'message' => ['nullable', 'required_if:action,warn', 'string', 'max:1000'],
            'per_hour' => ['nullable', 'required_if:action,throttle', 'integer', 'min:1', 'max:100000'],
            'reason' => ['nullable', 'required_if:action,pause', 'string', 'max:200'],
            'days' => ['nullable', 'integer', 'min:1', 'max:90'],
        ]);
        $note = match ($data['action']) {
            'warn' => __('Warning sent: :m', ['m' => $data['message']]),
            'throttle' => __('Throttled to :n messages per hour.', ['n' => $data['per_hour']]),
            'pause' => __('Sending paused: :r', ['r' => $data['reason']]),
            'review' => __('Reviewed; hidden from abuse signals for :d days.', ['d' => $data['days'] ?? 7]),
        };
        match ($data['action']) {
            'warn' => Notify::managers($workspace, 'account', fn () => [__('Please review your sending'), $data['message']], '/support'),
            'throttle' => $workspace->forceFill(['throttle_per_hour' => $data['per_hour']])->save(),
            'pause' => $workspace->forceFill(['sending_suspended_at' => now(), 'sending_suspended_reason' => $data['reason']])->save(),
            'review' => $workspace->forceFill(['abuse_reviewed_until' => now()->addDays((int) ($data['days'] ?? 7))])->save(),
        };
        if ($data['action'] === 'pause') {
            Notify::managers($workspace, 'account', fn () => [__('Sending is suspended'), __('The platform suspended sending for :ws: :reason. Contact support to resolve it.', ['ws' => $workspace->name, 'reason' => $data['reason']])], '/support');
        }
        Admin360::addNote($workspace, $request->user(), '[Abuse] '.$note);
        Audit::log('admin.abuse_'.$data['action'], $workspace, array_filter($data), workspaceId: $workspace->id, resellerId: $workspace->reseller_id);
        $this->toast($note);

        return back();
    }
}
