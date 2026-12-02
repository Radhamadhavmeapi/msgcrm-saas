<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property array{enabled?: bool, links?: bool, allow_domains?: list<string>, spam?: bool, spam_keywords?: list<string>, max_warnings?: int, warn_text?: ?string}|null $moderation
 */
class WaGroup extends Model
{
    use BelongsToWorkspace;

    public const DEFAULT_WELCOME = "Welcome {{members}} 👋\nPlease read the group description and keep it friendly.";

    public const DEFAULT_WARNING = '⚠️ {{member}}, please don\'t post that here ({{reason}}). Warning {{count}} of {{max}}: the next one removes you from the group.';

    protected $fillable = ['workspace_id', 'wa_number_id', 'jid', 'subject', 'description', 'size', 'is_admin', 'announce', 'locked', 'welcome_enabled', 'welcome_text', 'auto_reply', 'moderation', 'admins', 'admins_synced_at', 'synced_at'];

    protected function casts(): array
    {
        return ['is_admin' => 'boolean', 'announce' => 'boolean', 'locked' => 'boolean', 'welcome_enabled' => 'boolean', 'auto_reply' => 'boolean',
            'moderation' => 'array', 'admins' => 'array', 'admins_synced_at' => 'datetime', 'synced_at' => 'datetime'];
    }

    public function number(): BelongsTo
    {
        return $this->belongsTo(WaNumber::class, 'wa_number_id');
    }

    public function moderates(): bool
    {
        return $this->is_admin && ! empty($this->moderation['enabled']);
    }

    /** Messages of this group are forwarded by the engine only when needed. */
    public function watched(): bool
    {
        return $this->moderates() || $this->auto_reply;
    }

    public function isGroupAdmin(?string $phone, ?string $jid): bool
    {
        $admins = $this->admins ?? [];

        return ($phone && in_array($phone, $admins, true)) || ($jid && in_array(preg_replace('/:\d+@/', '@', $jid), $admins, true));
    }
}
