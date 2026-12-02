<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Support\Helpdesk\Tickets;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Help → Contact support: the customer's tickets. Owners / admins see the workspace's tickets; others their own. */
class SupportController extends Controller
{
    private function visible(Request $request, CurrentWorkspace $current): Builder
    {
        $ws = $current->get();
        $manager = $request->user()->can('update', $ws);

        return SupportTicket::query()->where('workspace_id', $ws->id)->when(! $manager, fn ($q) => $q->where('user_id', $request->user()->id));
    }

    public function index(Request $request, CurrentWorkspace $current): Response
    {
        return Inertia::render('support/index', [
            'tickets' => $this->visible($request, $current)->with('user:id,name,email')->latest('updated_at')->limit(100)->get()->map(fn (SupportTicket $t) => $t->toCard()),
            'categories' => SupportTicket::CATEGORIES,
            'priorities' => SupportTicket::PRIORITIES,
            'handledBy' => $current->get()->reseller?->name,
        ]);
    }

    public function store(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:160'], 'body' => ['required', 'string', 'max:10000'],
            'category' => ['required', Rule::in(SupportTicket::CATEGORIES)], 'priority' => ['required', Rule::in(SupportTicket::PRIORITIES)],
            'files' => ['array', 'max:'.Tickets::MAX_FILES], 'files.*' => Tickets::FILE_RULES,
        ]);
        $t = Tickets::open($request->user(), $current->get(), $data, $request->file('files', []));
        $this->toast(__('Ticket :ref opened. We will reply here and by email.', ['ref' => $t->reference()]));

        return redirect()->route('support.show', $t->id);
    }

    public function show(Request $request, CurrentWorkspace $current, int $ticket): Response
    {
        $t = $this->visible($request, $current)->with(['user:id,name,email', 'reseller:id,name'])->findOrFail($ticket);

        return Inertia::render('support/show', ['ticket' => $t->toCard(), 'messages' => Tickets::thread($t, false, "/support/{$t->id}")]);
    }

    public function reply(Request $request, CurrentWorkspace $current, int $ticket): RedirectResponse
    {
        $t = $this->visible($request, $current)->findOrFail($ticket);
        $data = $request->validate(['body' => ['required', 'string', 'max:10000'], 'files' => ['array', 'max:'.Tickets::MAX_FILES], 'files.*' => Tickets::FILE_RULES]);
        abort_if($t->status === 'closed', 422, __('This ticket is closed. Open a new one.'));
        Tickets::customerReply($t, $request->user(), $data['body'], $request->file('files', []));

        return back();
    }

    public function close(Request $request, CurrentWorkspace $current, int $ticket): RedirectResponse
    {
        $t = $this->visible($request, $current)->findOrFail($ticket);
        Tickets::setStatus($t, 'closed', $request->user());
        $this->toast(__('Ticket closed. Thanks!'));

        return back();
    }

    public function file(Request $request, CurrentWorkspace $current, int $ticket, int $message, int $index): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $t = $this->visible($request, $current)->findOrFail($ticket);
        $m = SupportMessage::where('support_ticket_id', $t->id)->where('internal', false)->findOrFail($message);

        return Tickets::download($m, $index);
    }
}
