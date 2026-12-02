<?php

namespace App\Http\Controllers\Reseller;

use App\Http\Controllers\Controller;
use App\Models\Reseller;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Support\Helpdesk\Tickets;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Reseller panel → Support: their customers' tickets first; "escalate to platform" hands one over. */
class TicketController extends Controller
{
    public function index(Request $request, Reseller $reseller): Response
    {
        $view = in_array($request->query('view'), ['open', 'pending', 'resolved', 'escalated', 'all'], true) ? $request->query('view') : 'open';
        $q = SupportTicket::with(['user:id,name,email', 'workspace:id,name'])->where('reseller_id', $reseller->id);
        $filtered = match ($view) {
            'escalated' => (clone $q)->whereNotNull('escalated_at'),
            'all' => clone $q,
            'resolved' => (clone $q)->whereIn('status', ['resolved', 'closed']),
            default => (clone $q)->whereNull('escalated_at')->where('status', $view),
        };

        return Inertia::render('reseller/tickets/index', [
            'tickets' => $filtered->orderBy('sla_due_at')->latest('updated_at')->limit(200)->get()->map(fn (SupportTicket $t) => $t->toCard()),
            'view' => $view,
            'counts' => ['open' => (clone $q)->whereNull('escalated_at')->where('status', 'open')->count(), 'pending' => (clone $q)->whereNull('escalated_at')->where('status', 'pending')->count(), 'escalated' => (clone $q)->whereNotNull('escalated_at')->whereNotIn('status', ['resolved', 'closed'])->count()],
        ]);
    }

    public function show(Reseller $reseller, int $ticket): Response
    {
        $t = SupportTicket::with(['user:id,name,email', 'workspace:id,name', 'assignee:id,name'])->where('reseller_id', $reseller->id)->findOrFail($ticket);

        return Inertia::render('reseller/tickets/show', [
            'ticket' => $t->toCard(), 'messages' => Tickets::thread($t, true, "/reseller/tickets/{$t->id}"),
            'canned' => \App\Models\CannedReply::where('reseller_id', $reseller->id)->orderBy('title')->get(['id', 'title', 'body']),
        ]);
    }

    public function reply(Request $request, Reseller $reseller, int $ticket): RedirectResponse
    {
        $t = SupportTicket::where('reseller_id', $reseller->id)->findOrFail($ticket);
        abort_if($t->escalated_at !== null, 403, __('This ticket was escalated; the platform team handles it now.'));
        $data = $request->validate(['body' => ['required', 'string', 'max:10000'], 'internal' => ['boolean'], 'status' => ['nullable', Rule::in(SupportTicket::STATUSES)], 'files' => ['array', 'max:'.Tickets::MAX_FILES], 'files.*' => Tickets::FILE_RULES]);
        Tickets::staffReply($t, $request->user(), $data['body'], $request->file('files', []), (bool) ($data['internal'] ?? false), $data['status'] ?? null);

        return back();
    }

    public function status(Request $request, Reseller $reseller, int $ticket): RedirectResponse
    {
        $t = SupportTicket::where('reseller_id', $reseller->id)->whereNull('escalated_at')->findOrFail($ticket);
        Tickets::setStatus($t, $request->validate(['status' => ['required', Rule::in(SupportTicket::STATUSES)]])['status'], $request->user());

        return back();
    }

    public function escalate(Request $request, Reseller $reseller, int $ticket): RedirectResponse
    {
        $t = SupportTicket::where('reseller_id', $reseller->id)->whereNull('escalated_at')->findOrFail($ticket);
        Tickets::escalate($t, $request->user(), $request->validate(['note' => ['nullable', 'string', 'max:2000']])['note'] ?? null);
        $this->toast(__('Escalated to the platform team.'));

        return back();
    }

    public function storeCanned(Request $request, Reseller $reseller): RedirectResponse
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:100'], 'body' => ['required', 'string', 'max:5000']]);
        \App\Models\CannedReply::create([...$data, 'reseller_id' => $reseller->id]);

        return back();
    }

    public function destroyCanned(Reseller $reseller, int $reply): RedirectResponse
    {
        \App\Models\CannedReply::where('reseller_id', $reseller->id)->findOrFail($reply)->delete();

        return back();
    }

    public function file(Reseller $reseller, int $ticket, int $message, int $index): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $t = SupportTicket::where('reseller_id', $reseller->id)->findOrFail($ticket);

        return Tickets::download(SupportMessage::where('support_ticket_id', $t->id)->findOrFail($message), $index);
    }
}
