<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A support request from a customer. Customers of a reseller are handled by that reseller first
 * (reseller_id set) until escalated to the platform (escalated_at). Not workspace-scoped: staff
 * read across workspaces, customers see their own (user / workspace) via explicit queries.
 */
class SupportTicket extends Model
{
    public const CATEGORIES = ['billing', 'numbers', 'sending', 'technical', 'account', 'other'];

    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];

    /** Open -> Replied -> Waiting on customer ('pending') -> Resolved -> Closed (auto 3 days after Resolved). */
    public const STATUSES = ['open', 'replied', 'pending', 'resolved', 'closed'];

    public const STATUS_LABELS = ['open' => 'Open', 'replied' => 'Replied', 'pending' => 'Waiting on customer', 'resolved' => 'Resolved', 'closed' => 'Closed'];

    public const AUTO_CLOSE_DAYS = 3;

    /** First-response target per priority, in hours. */
    public const SLA_HOURS = ['urgent' => 2, 'high' => 8, 'normal' => 24, 'low' => 72];

    protected $fillable = ['workspace_id', 'user_id', 'reseller_id', 'subject', 'category', 'priority', 'status', 'assigned_to', 'escalated_at', 'first_response_at', 'sla_due_at',
        'last_customer_reply_at', 'last_staff_reply_at', 'resolved_at'];

    protected function casts(): array
    {
        return ['escalated_at' => 'datetime', 'first_response_at' => 'datetime', 'sla_due_at' => 'datetime', 'last_customer_reply_at' => 'datetime', 'last_staff_reply_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function reseller(): BelongsTo
    {
        return $this->belongsTo(Reseller::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SupportMessage::class);
    }

    /** Who handles it now: the platform, or the customer's reseller. */
    public function handledByPlatform(): bool
    {
        return $this->reseller_id === null || $this->escalated_at !== null;
    }

    public function overdue(): bool
    {
        return in_array($this->status, ['open'], true) && $this->sla_due_at?->isPast() === true;
    }

    public function reference(): string
    {
        return 'T-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    /** @return array<string, mixed> */
    public function toCard(): array
    {
        return [
            'id' => $this->id, 'ref' => $this->reference(), 'subject' => $this->subject, 'category' => $this->category, 'priority' => $this->priority, 'status' => $this->status,
            'overdue' => $this->overdue(), 'platform' => $this->handledByPlatform(), 'escalated' => $this->escalated_at !== null,
            'user' => $this->user?->only(['id', 'name', 'email']), 'workspace' => $this->workspace?->only(['id', 'name']), 'reseller' => $this->reseller?->only(['id', 'name']),
            'assignee' => $this->assignee?->only(['id', 'name']),
            'sla_due_at' => $this->sla_due_at?->toIso8601String(), 'first_response_at' => $this->first_response_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(), 'updated_at' => $this->updated_at?->toIso8601String(),
            'last_customer_reply_at' => $this->last_customer_reply_at?->toIso8601String(), 'last_staff_reply_at' => $this->last_staff_reply_at?->toIso8601String(),
        ];
    }
}
