<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Scopes\NumberAccessScope;
use Database\Factories\WaNumberFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A WhatsApp number linked to a workspace (QR or pairing code).
 *
 * @property int $id
 * @property int $workspace_id
 * @property string $connect_method
 * @property string|null $phone
 * @property string|null $name
 * @property string $status
 * @property string|null $last_error
 * @property Carbon|null $connected_at
 * @property Carbon|null $last_seen_at
 * @property int|null $hourly_cap
 * @property int|null $daily_cap
 * @property Carbon|null $first_linked_at
 * @property Carbon|null $sending_paused_at
 * @property array<string, mixed>|null $wa_profile
 */
class WaNumber extends Model
{
    /** @use HasFactory<WaNumberFactory> */
    use BelongsToWorkspace, HasFactory, SoftDeletes;

    public const STATUSES = ['pending', 'qr', 'pairing', 'connecting', 'connected', 'disconnected', 'logged_out', 'waiting_qr'];

    /** Preset badge colours for Live Chat (keys; the UI maps them to its palette). */
    public const COLORS = ['emerald', 'sky', 'violet', 'amber', 'rose', 'teal', 'orange', 'indigo'];

    protected $fillable = ['workspace_id', 'connect_method', 'phone', 'name', 'nickname', 'color', 'avatar_path', 'status', 'last_error', 'connected_at', 'last_seen_at', 'hourly_cap', 'daily_cap', 'health_score', 'first_linked_at', 'sending_paused_at', 'safety_paused_at', 'safety_reason', 'safety_since', 'safety_settings', 'wa_profile', 'interactive_text_until', 'branch_id', 'routing_mode'];

    protected function casts(): array
    {
        return [
            'connected_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'first_linked_at' => 'datetime', 'unscanned_alerted_at' => 'datetime', 'down_alerted_at' => 'datetime',
            'sending_paused_at' => 'datetime', 'safety_paused_at' => 'datetime', 'safety_since' => 'datetime', 'safety_settings' => 'array',
            'interactive_text_until' => 'datetime',
            'wa_profile' => 'array',
            'hourly_cap' => 'integer',
            'daily_cap' => 'integer',
            'health_score' => 'integer',
        ];
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(WaNumberEvent::class);
    }

    /** Sending switched off by the workspace (campaigns, automations, API, posts). Live Chat replies still go. */
    public function sendingPaused(): bool
    {
        return $this->sending_paused_at !== null;
    }

    public function isConnected(): bool
    {
        return $this->status === 'connected';
    }

    /**
     * @return array<string, mixed>
     */
    protected static function booted(): void
    {
        static::addGlobalScope(new NumberAccessScope('id'));
        // New numbers: a colour not yet used in the workspace (cycles when all 8 are taken).
        static::creating(function (WaNumber $n) {
            if (! $n->color && $n->workspace_id) {
                $used = self::withoutGlobalScopes()->withTrashed()->where('workspace_id', $n->workspace_id)->pluck('color')->all();
                $n->color = collect(self::COLORS)->first(fn ($c) => ! in_array($c, $used, true)) ?? self::COLORS[count($used) % count(self::COLORS)];
            }
        });
    }

    /** "Sales" (nickname, else name, else "Number"). */
    public function nick(): string
    {
        return trim((string) ($this->nickname ?: $this->name)) ?: __('Number');
    }

    /** Last 4 digits of the number, or '' before it is linked. */
    public function last4(): string
    {
        return substr((string) preg_replace('/\D/', '', (string) $this->phone), -4);
    }

    /** "Sales ·5202": how a number is named in Live Chat and its alerts. */
    public function tag(): string
    {
        return trim($this->nick().($this->last4() !== '' ? ' ·'.$this->last4() : ''));
    }

    /** @return array{id: int, nickname: string, last4: string, color: string, phone: ?string} */
    public function badge(): array
    {
        return ['id' => $this->id, 'nickname' => $this->nick(), 'last4' => $this->last4(), 'color' => in_array($this->color, self::COLORS, true) ? $this->color : self::COLORS[$this->id % count(self::COLORS)], 'phone' => $this->phone];
    }

    /** Numbers that count towards the plan's number limit: ones that were linked at least once (an unscanned "Waiting for QR scan" number does not). */
    public static function countsTowardsLimit(int $workspaceId): int
    {
        return self::withoutGlobalScopes()->where('workspace_id', $workspaceId)->whereNull('deleted_at')
            ->where(fn ($q) => $q->whereNotNull('first_linked_at')->orWhere('status', 'connected'))->count();
    }

    /** Linked numbers of the current workspace that are logged out / down now: the in-app banner on Dashboard and Numbers. */
    public static function downBanner(): array
    {
        return self::query()->whereNotNull('first_linked_at')->whereIn('status', ['logged_out', 'disconnected'])->get(['id', 'name', 'phone', 'status', 'last_error', 'updated_at'])
            ->map(fn (self $n) => ['id' => $n->id, 'name' => $n->name, 'phone' => $n->phone, 'status' => $n->status, 'reason' => $n->last_error, 'since' => $n->updated_at?->toIso8601String()])->all();
    }

    public function toCard(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'nickname' => $this->nickname,
            'color' => $this->badge()['color'],
            'colors' => self::COLORS,
            'phone' => $this->phone,
            'avatar_url' => $this->avatar_path ? '/storage/'.$this->avatar_path : null,
            'status' => $this->status,
            'connect_method' => $this->connect_method,
            'last_error' => $this->last_error,
            'connected_at' => $this->connected_at?->toIso8601String(),
            'last_seen_at' => $this->last_seen_at?->toIso8601String(),
            'unlinked' => $this->first_linked_at === null && $this->status !== 'connected', // never scanned: no health score, not counted in the plan
            'hourly_cap' => $this->hourly_cap,
            'daily_cap' => $this->daily_cap,
            'health_score' => $this->health_score,
            'sending_paused' => $this->sending_paused_at !== null,
        ];
    }
}
