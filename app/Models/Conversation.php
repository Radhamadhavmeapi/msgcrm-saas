<?php

namespace App\Models;

use App\Jobs\RunResolvedRules;
use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Scopes\NumberAccessScope;
use App\Support\Contacts\ContactIdentity;
use App\Support\Crm\CrmSettings;
use App\Support\Safety\Safety;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One chat thread = one of our numbers x one customer phone.
 *
 * @property int $wa_number_id
 * @property string $phone
 */
class Conversation extends Model
{
    use BelongsToWorkspace;

    public const STATUSES = ['open', 'pending', 'snoozed', 'resolved'];

    protected $fillable = ['workspace_id', 'wa_number_id', 'contact_id', 'phone', 'name', 'status', 'assigned_to', 'unread_count', 'last_message_at', 'last_message_preview', 'last_direction', 'awaiting_since', 'resolved_at', 'resolved_by', 'starred', 'snoozed_until', 'opened_at', 'first_response_at', 'first_response_seconds', 'resolution_seconds', 'assigned_at', 'csat_requested_at', 'csat_score', 'csat_at', 'pinned_at', 'muted_until'];

    protected static function booted(): void
    {
        static::addGlobalScope(new NumberAccessScope('wa_number_id'));
        // "When a chat is resolved" automation rules, for any way a person resolves it (chat, bulk).
        static::updated(function (Conversation $c) {
            if ($c->wasChanged('status') && $c->status === 'resolved' && $c->resolved_by
                && KeywordRule::withoutGlobalScopes()->where('workspace_id', $c->workspace_id)->where('is_active', true)->where('trigger', 'resolved')->exists()
                && $c->messages()->where('direction', 'in')->exists()) {
                RunResolvedRules::dispatch($c->id)->delay(now()->addSeconds(5));
            }
        });
    }

    protected function casts(): array
    {
        return ['starred' => 'boolean', 'snoozed_until' => 'datetime', 'opened_at' => 'datetime', 'first_response_at' => 'datetime', 'assigned_at' => 'datetime', 'csat_requested_at' => 'datetime', 'csat_at' => 'datetime', 'last_message_at' => 'datetime', 'awaiting_since' => 'datetime', 'resolved_at' => 'datetime', 'pinned_at' => 'datetime', 'muted_until' => 'datetime', 'risk_at' => 'datetime'];
    }

    public function number(): BelongsTo
    {
        return $this->belongsTo(WaNumber::class, 'wa_number_id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function labels(): BelongsToMany
    {
        return $this->belongsToMany(ChatLabel::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(ConversationNote::class);
    }

    /** All messages of this thread (campaign sends included). */
    public function messages(): Builder
    {
        return Message::query()->where('wa_number_id', $this->wa_number_id)->where('remote_phone', $this->phone);
    }

    /** @return array<string, mixed> */
    public function toCard(): array
    {
        return [
            'id' => $this->id,
            'phone' => $this->phone,
            'name' => $this->contact?->name ?: $this->name,
            // Identity: bold = saved name (else the number), "~ WhatsApp name" under it, cached photo, Business badge.
            'saved_name' => $this->contact?->savedName(),
            ...ContactIdentity::card($this->contact, $this->name),
            'contact_id' => $this->contact_id,
            'number_id' => $this->wa_number_id,
            'number' => $this->number ? ($this->number->name ?: $this->number->phone) : null,
            'number_badge' => $this->number?->badge(),
            'status' => $this->status,
            'assigned_to' => $this->assignee?->only(['id', 'name']),
            'unread' => $this->unread_count,
            'preview' => $this->last_message_preview,
            'last_direction' => $this->last_direction,
            'last_message_at' => $this->last_message_at?->toIso8601String(),
            'awaiting_since' => $this->awaiting_since?->toIso8601String(),
            'labels' => $this->labels->map->only(['id', 'name', 'color'])->values(),
            'opted_out' => (bool) $this->contact?->opted_out_at,
            'starred' => (bool) $this->starred,
            'pinned' => $this->pinned_at !== null,
            'muted' => (bool) $this->muted_until?->isFuture(),
            // Ticks next to our last message in the chat list (the list query selects it; else one small query).
            'last_status' => $this->last_direction === 'out' ? ($this->getAttribute('last_status') ?? $this->messages()->where('direction', 'out')->latest('id')->value('status')) : null,
            'snoozed_until' => $this->snoozed_until?->toIso8601String(),
            'opened_at' => $this->opened_at?->toIso8601String(),
            'csat' => $this->csat_score,
            'sla' => $this->sla(),
            // Anti-fraud flags (Settings → Safety): name mismatch, risky message, suspicious number, known customer.
            'safety' => Safety::flags($this->contact, $this),
        ];
    }

    /**
     * SLA clocks for the current open period: first response due (while nobody has replied yet) and
     * resolution due. `overdue` when either deadline has passed.
     *
     * @return array{first_due: ?string, resolve_due: ?string, overdue: bool}|null
     */
    public function sla(): ?array
    {
        if ($this->status !== 'open' || ! $this->opened_at) {
            return null;
        }
        $ws = $this->relationLoaded('workspace') ? $this->workspace : Workspace::find($this->workspace_id);
        $t = CrmSettings::get($ws, 'sla');
        $first = $this->first_response_at ? null : $this->opened_at->copy()->addMinutes((int) $t['first_response_minutes']);
        $resolve = $this->opened_at->copy()->addHours((int) $t['resolution_hours']);

        return ['first_due' => $first?->toIso8601String(), 'resolve_due' => $resolve->toIso8601String(), 'overdue' => ($first && $first->isPast()) || $resolve->isPast()];
    }
}
