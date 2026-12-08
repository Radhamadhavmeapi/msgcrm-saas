<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CannedReply;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\User;
use App\Support\Audit;
use App\Support\Helpdesk\Tickets;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Admin → Support tickets: the platform inbox (direct customers + escalated reseller tickets). */
class TicketController extends Controller
{
    public const VIEWS = ['open', 'mine', 'unassigned', 'overdue', 'pending', 'resolved', 'reseller', 'all'];

    private function platform(): Builder
    {
        return SupportTicket::query()->where(fn ($q) => $q->whereNull('reseller_id')->orWhereNotNull('escalated_at'));
    }

    public function index(Request $request): Response
    {
        $view = in_array($request->query('view'), self::VIEWS, true) ? $request->query('view') : 'open';
        $me = $request->user()->id;
        $scope = fn (string $v) => match ($v) {
            'mine' => $this->platform()->where('assigned_to', $me)->whereIn('status', ['open', 'replied', 'pending']),
            'unassigned' => $this->platform()->whereNull('assigned_to')->whereIn('status', ['open', 'replied', 'pending']),
            'overdue' => $this->platform()->where('status', 'open')->where('sla_due_at', '<', now()),
            'pending' => $this->platform()->whereIn('status', ['replied', 'pending']),
            'resolved' => $this->platform()->whereIn('status', ['resolved', 'closed']),
            'reseller' => SupportTicket::query()->whereNotNull('reseller_id')->whereNull('escalated_at'), // read-only oversight
            'all' => SupportTicket::query(),
            default => $this->platform()->where('status', 'open'),
        };
        $search = trim((string) $request->query('search'));
        $q = $scope($view)->with(['user:id,name,email', 'workspace:id,name', 'reseller:id,name', 'assignee:id,name'])
            ->when($request->filled('priority'), fn ($q) => $q->where('priority', $request->query('priority')))
            ->when($request->filled('category'), fn ($q) => $q->where('category', $request->query('category')))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('subject', 'like', "%{$search}%")->orWhereHas('user', fn ($u) => $u->where('email', 'like', "%{$search}%"))
                ->when(preg_match('/^t-?0*(\d+)$/i', $search, $m), fn ($w) => $w->orWhere('id', (int) $m[1]))));

        return Inertia::render('admin/tickets/index', [
            'tickets' => $q->orderByRaw("CASE status WHEN 'open' THEN 0 WHEN 'replied' THEN 1 WHEN 'pending' THEN 1 ELSE 2 END")->orderBy('sla_due_at')->latest('updated_at')->paginate(50)->withQueryString()->through(fn (SupportTicket $t) => $t->toCard()),
            'view' => $view,
            'counts' => collect(self::VIEWS)->mapWithKeys(fn ($v) => [$v => in_array($v, ['all', 'resolved'], true) ? null : $scope($v)->count()]),
            'filters' => ['search' => $search, 'priority' => $request->query('priority'), 'category' => $request->query('category')],
            'categories' => SupportTicket::CATEGORIES, 'priorities' => SupportTicket::PRIORITIES,
            'canned' => CannedReply::whereNull('reseller_id')->orderBy('title')->get(['id', 'title', 'body']),
        ]);
    }

    public function show(int $ticket): Response
    {
        $t = SupportTicket::with(['user:id,name,email', 'workspace:id,name,plan_id', 'workspace.plan:id,name', 'reseller:id,name', 'assignee:id,name'])->findOrFail($ticket);

        return Inertia::render('admin/tickets/show', [
            'ticket' => [...$t->toCard(), 'plan' => $t->workspace?->plan?->name],
            'messages' => Tickets::thread($t, true, "/admin/tickets/{$t->id}"),
            'staff' => Tickets::platformStaff()->map(fn (User $u) => $u->only(['id', 'name'])),
            'canned' => CannedReply::whereNull('reseller_id')->orderBy('title')->get(['id', 'title', 'body']),
            'others' => SupportTicket::where('user_id', $t->user_id)->whereKeyNot($t->id)->latest('id')->limit(5)->get()->map(fn (SupportTicket $o) => ['id' => $o->id, 'ref' => $o->reference(), 'subject' => $o->subject, 'status' => $o->status]),
            'categories' => SupportTicket::CATEGORIES, 'priorities' => SupportTicket::PRIORITIES, 'statuses' => SupportTicket::STATUSES,
        ]);
    }

    public function reply(Request $request, int $ticket): RedirectResponse
    {
        $t = SupportTicket::findOrFail($ticket);
        abort_unless($t->handledByPlatform(), 403, __('The reseller handles this ticket until they escalate it.'));
        $data = $request->validate(['body' => ['required', 'string', 'max:10000'], 'internal' => ['boolean'], 'status' => ['nullable', Rule::in(SupportTicket::STATUSES)], 'files' => ['array', 'max:'.Tickets::MAX_FILES], 'files.*' => Tickets::FILE_RULES]);
        Tickets::staffReply($t, $request->user(), $data['body'], $request->file('files', []), (bool) ($data['internal'] ?? false), $data['status'] ?? null);

        return back();
    }

    /** Assign, priority, category, status. */
    public function update(Request $request, int $ticket): RedirectResponse
    {
        $t = SupportTicket::findOrFail($ticket);
        $data = $request->validate(['assigned_to' => ['nullable', 'integer'], 'priority' => ['nullable', Rule::in(SupportTicket::PRIORITIES)], 'category' => ['nullable', Rule::in(SupportTicket::CATEGORIES)], 'status' => ['nullable', Rule::in(SupportTicket::STATUSES)]]);
        if ($request->has('assigned_to')) {
            abort_if($data['assigned_to'] && ! Tickets::platformStaff()->contains('id', $data['assigned_to']), 422);
            $t->assigned_to = $data['assigned_to'];
        }
        if (! empty($data['priority']) && $data['priority'] !== $t->priority) {
            $t->priority = $data['priority'];
            $t->sla_due_at = ($t->last_customer_reply_at ?? $t->created_at)->copy()->addHours(SupportTicket::SLA_HOURS[$t->priority]);
        }
        if (! empty($data['category'])) {
            $t->category = $data['category'];
        }
        $t->save();
        if (! empty($data['status']) && $data['status'] !== $t->status) {
            Tickets::setStatus($t, $data['status'], $request->user());
        }
        Audit::log('support.updated', $t, array_filter($data, fn ($v) => $v !== null), workspaceId: $t->workspace_id, resellerId: $t->reseller_id);
        if ($request->has('assigned_to') && $t->assigned_to && $t->assigned_to !== $request->user()->id) {
            Tickets::notifyStaff($t, __('Ticket :ref assigned to you', ['ref' => $t->reference()]), $t->subject, User::find($t->assigned_to));
        }

        return back();
    }

    public function file(int $ticket, int $message, int $index): StreamedResponse
    {
        return Tickets::download(SupportMessage::where('support_ticket_id', $ticket)->findOrFail($message), $index);
    }

    public function storeCanned(Request $request): RedirectResponse
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:100'], 'body' => ['required', 'string', 'max:5000']]);
        CannedReply::create([...$data, 'reseller_id' => null]);
        Audit::log('support.canned_created', null, ['title' => $data['title']]);

        return back();
    }

    public function destroyCanned(CannedReply $reply): RedirectResponse
    {
        abort_unless($reply->reseller_id === null, 404);
        $reply->delete();
        Audit::log('support.canned_deleted', null, ['title' => $reply->title]);

        return back();
    }
}
