<?php

namespace App\Support\Helpdesk;

use App\Models\Reseller;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\AppNotification;
use App\Notifications\SupportUpdateNotification;
use App\Support\AdminAlerts\AdminAlerts;
use App\Support\AdminAlerts\PlatformEvents;
use App\Support\Audit;
use App\Support\Branding\BrandContext;
use App\Support\Permissions\AdminPermissions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Support tickets, shared by the customer app, the reseller panel and the admin inbox.
 * Status: open (waiting on staff) → pending (waiting on the customer) → resolved / closed.
 * SLA: a staff reply is due SLA_HOURS[priority] after the customer's last message.
 */
class Tickets
{
    public const MAX_FILES = 5;

    public const FILE_RULES = ['file', 'max:10240', 'mimes:jpg,jpeg,png,gif,webp,pdf,txt,csv,doc,docx,xls,xlsx,zip'];

    /** @param list<UploadedFile> $files */
    public static function open(User $user, ?Workspace $ws, array $data, array $files = []): SupportTicket
    {
        $ticket = DB::transaction(function () use ($user, $ws, $data, $files) {
            $priority = $data['priority'] ?? 'normal';
            $t = SupportTicket::create([
                'workspace_id' => $ws?->id, 'user_id' => $user->id,
                // A reseller's customers are handled by the reseller first.
                'reseller_id' => $ws?->reseller_id,
                'subject' => $data['subject'], 'category' => $data['category'], 'priority' => $priority, 'status' => 'open',
                'sla_due_at' => now()->addHours(SupportTicket::SLA_HOURS[$priority]), 'last_customer_reply_at' => now(),
            ]);
            self::message($t, $user, 'customer', $data['body'], $files);

            return $t;
        });
        Audit::log('support.ticket_opened', $ticket, ['subject' => $ticket->subject, 'priority' => $ticket->priority], workspaceId: $ws?->id, resellerId: $ws?->reseller_id);
        $title = __('New ticket :ref: :subject', ['ref' => $ticket->reference(), 'subject' => $ticket->subject]);
        if ($ticket->handledByPlatform()) {
            // Super admins hear about it from Admin alerts (email, bell, push; WhatsApp when urgent); other support staff get the bell.
            PlatformEvents::ticket($ticket, $user, (string) $data['body']);
            foreach (self::platformStaff()->reject(fn (User $u) => $u->is_super_admin) as $u) {
                self::notifyStaff($ticket, $title, Str::limit($data['body'], 140), $u);
            }
        } else {
            self::notifyStaff($ticket, $title, Str::limit($data['body'], 140));
        }

        return $ticket;
    }

    /** @param list<UploadedFile> $files */
    public static function message(SupportTicket $t, ?User $by, string $side, string $body, array $files = [], bool $internal = false): SupportMessage
    {
        $stored = [];
        foreach (array_slice($files, 0, self::MAX_FILES) as $f) {
            $path = $f->storeAs("support/{$t->id}", Str::uuid().'.'.strtolower($f->getClientOriginalExtension() ?: 'bin'), 'local');
            $stored[] = ['path' => $path, 'name' => mb_substr($f->getClientOriginalName(), 0, 120), 'size' => $f->getSize(), 'mime' => $f->getMimeType()];
        }

        return SupportMessage::create(['support_ticket_id' => $t->id, 'user_id' => $by?->id, 'side' => $side, 'internal' => $internal, 'body' => $body, 'attachments' => $stored ?: null]);
    }

    /** Customer replies: back to "open" and the SLA clock restarts. */
    public static function customerReply(SupportTicket $t, User $user, string $body, array $files = []): void
    {
        self::message($t, $user, 'customer', $body, $files);
        $t->forceFill(['status' => 'open', 'last_customer_reply_at' => now(), 'sla_due_at' => now()->addHours(SupportTicket::SLA_HOURS[$t->priority]), 'resolved_at' => null])->save();
        self::notifyStaff($t, __('Reply on :ref: :subject', ['ref' => $t->reference(), 'subject' => $t->subject]), Str::limit($body, 140), $t->assignee);
        self::alertAdmin($t, $user, __('Customer replied'), 'open', $body);
    }

    /** Staff reply (platform or reseller). Internal notes are never shown to the customer. */
    public static function staffReply(SupportTicket $t, User $staff, string $body, array $files = [], bool $internal = false, ?string $status = null): void
    {
        self::message($t, $staff, 'staff', $body, $files, $internal);
        if ($internal) {
            Audit::log('support.internal_note', $t, [], workspaceId: $t->workspace_id, resellerId: $t->reseller_id);

            return;
        }
        $status ??= 'replied';
        $t->forceFill([
            'status' => $status, 'last_staff_reply_at' => now(), 'first_response_at' => $t->first_response_at ?? now(),
            'assigned_to' => $t->assigned_to ?? ($t->handledByPlatform() ? $staff->id : $t->assigned_to),
            'resolved_at' => in_array($status, ['resolved', 'closed'], true) ? now() : null,
        ])->save();
        Audit::log('support.replied', $t, ['status' => $status], workspaceId: $t->workspace_id, resellerId: $t->reseller_id);
        self::tellCustomer($t, __('Support replied: :subject', ['subject' => $t->subject]), Str::limit($body, 600)."\n\n".__('Status: :s', ['s' => self::label($status)]));
        self::alertAdmin($t, $staff, __('Reply sent'), $status, $body);
    }

    public static function setStatus(SupportTicket $t, string $status, ?User $by): void
    {
        $t->forceFill(['status' => $status, 'resolved_at' => in_array($status, ['resolved', 'closed'], true) ? ($t->resolved_at ?? now()) : null])->save();
        self::message($t, $by, 'system', __('Status changed to :s', ['s' => self::label($status)]));
        Audit::log('support.status', $t, ['status' => $status], workspaceId: $t->workspace_id, resellerId: $t->reseller_id);
        $extra = $status === 'resolved' ? "\n\n".__('If it is not solved, just reply and the ticket opens again. Otherwise it closes in :n days.', ['n' => SupportTicket::AUTO_CLOSE_DAYS]) : '';
        self::tellCustomer($t, __('Ticket :s: :subject', ['s' => self::label($status), 'subject' => $t->subject]), __('Your ticket :ref is now ":s".', ['ref' => $t->reference(), 's' => self::label($status)]).$extra);
        self::alertAdmin($t, $by, __('Status changed'), $status, null);
    }

    public static function label(string $status): string
    {
        return __(SupportTicket::STATUS_LABELS[$status] ?? $status);
    }

    /** The customer hears about every reply and status change: in-app, email and WhatsApp from the Platform number. */
    public static function tellCustomer(SupportTicket $t, string $title, string $body): void
    {
        if ($t->user) {
            $ws = $t->workspace_id ? Workspace::withoutGlobalScopes()->find($t->workspace_id) : null;
            $send = fn () => $t->user->notify(new SupportUpdateNotification($t, $title, $body));
            rescue(fn () => $ws ? BrandContext::forWorkspace($ws, $send) : $send()); // reseller customers get the reseller's brand
        }
    }

    /** Admin alert on every reply / status change of a platform-handled ticket. */
    public static function alertAdmin(SupportTicket $t, ?User $by, string $what, string $status, ?string $body): void
    {
        if (! $t->handledByPlatform()) {
            return;
        }
        $ws = $t->workspace_id ? Workspace::withoutGlobalScopes()->find($t->workspace_id) : null;
        rescue(fn () => AdminAlerts::fire('ticket_updated', ['ref' => $t->reference(), 'subject' => $t->subject, 'what' => $what, 'status' => self::label($status), 'by' => $by?->name ?? 'MsgCRM', 'workspace' => $ws?->name],
            array_values(array_filter([['Ticket', $t->reference()], ['Subject', $t->subject], ['Change', $what], ['Status', self::label($status)], ['By', $by?->name ?? 'MsgCRM'], ['Workspace', $ws?->name], $body ? ['Message', Str::limit($body, 1500)] : null])),
            '/admin/tickets/'.$t->id, ['tag' => 'ticket-'.$t->id]));
    }

    /** Resolved tickets close by themselves after 3 days without a customer reply. */
    public static function autoClose(): int
    {
        $n = 0;
        SupportTicket::withoutGlobalScopes()->where('status', 'resolved')->where('resolved_at', '<=', now()->subDays(SupportTicket::AUTO_CLOSE_DAYS))
            ->each(function (SupportTicket $t) use (&$n) {
                self::setStatus($t, 'closed', null);
                $n++;
            });

        return $n;
    }

    /** Reseller hands the ticket to the platform. */
    public static function escalate(SupportTicket $t, User $by, ?string $note): void
    {
        $t->forceFill(['escalated_at' => now(), 'status' => 'open', 'assigned_to' => null, 'sla_due_at' => now()->addHours(SupportTicket::SLA_HOURS[$t->priority])])->save();
        self::message($t, $by, 'system', __('Escalated to the platform by :name.', ['name' => $by->name]).($note ? "\n\n".$note : ''), internal: true);
        Audit::log('support.escalated', $t, [], workspaceId: $t->workspace_id, resellerId: $t->reseller_id);
        self::notifyStaff($t, __('Escalated ticket :ref: :subject', ['ref' => $t->reference(), 'subject' => $t->subject]), (string) $note);
    }

    /** Who handles it: the assignee, else the reseller owner (not escalated), else platform support staff. */
    public static function notifyStaff(SupportTicket $t, string $title, string $body, ?User $only = null): void
    {
        $url = $t->handledByPlatform() ? "/admin/tickets/{$t->id}" : "/reseller/tickets/{$t->id}";
        $people = $only ? collect([$only]) : ($t->handledByPlatform() ? self::platformStaff() : collect([Reseller::find($t->reseller_id)?->owner])->filter());
        foreach ($people as $u) {
            $u->notify(new AppNotification('support', $title, $body, $url));
        }
    }

    /** @return Collection<int, User> super admins and sub-admins with the support module */
    public static function platformStaff(): Collection
    {
        return User::whereNull('suspended_at')->where(fn ($q) => $q->where('is_super_admin', true)->orWhereNotNull('admin_role_id'))->get()
            ->filter(fn (User $u) => AdminPermissions::can($u, 'support', 'manage'))->values();
    }

    /** Serve an attachment if it belongs to this message. */
    public static function download(SupportMessage $m, int $index): StreamedResponse
    {
        $a = ($m->attachments ?? [])[$index] ?? null;
        abort_unless($a && Storage::disk('local')->exists($a['path']), 404);

        return Storage::disk('local')->download($a['path'], $a['name'], ['X-Content-Type-Options' => 'nosniff']);
    }

    /** Thread for a viewer: customers never see internal notes. @return list<array<string, mixed>> */
    public static function thread(SupportTicket $t, bool $staff, string $base): array
    {
        return $t->messages()->with('author:id,name')->when(! $staff, fn ($q) => $q->where('internal', false))->orderBy('id')->get()
            ->map(fn (SupportMessage $m) => $m->toCard($base))->all();
    }
}
