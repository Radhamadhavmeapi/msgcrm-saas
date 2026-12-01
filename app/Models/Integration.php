<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property array<string, mixed>|null $settings
 */
class Integration extends Model
{
    use BelongsToWorkspace;

    public const TYPES = ['woocommerce', 'shopify', 'webhook', 'sheets'];

    /** Events each store type can send, and what we do with them. */
    public const EVENTS = [
        'woocommerce' => ['order_created', 'order_shipped', 'order_cancelled'],
        'shopify' => ['order_created', 'order_shipped', 'order_cancelled', 'abandoned_cart'],
        'webhook' => ['incoming'],
        'sheets' => ['new_row'],
    ];

    protected $fillable = ['workspace_id', 'type', 'name', 'token', 'secret', 'wa_number_id', 'settings', 'is_active', 'events_count', 'last_event_at'];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return ['secret' => 'encrypted', 'settings' => 'array', 'is_active' => 'boolean', 'last_event_at' => 'datetime'];
    }

    public function log(): HasMany
    {
        return $this->hasMany(IntegrationEvent::class)->latest('id');
    }

    /** @return array<string, mixed>|null rule for an event: template_id, text, delay_minutes, enabled */
    public function rule(string $event): ?array
    {
        $r = ($this->settings['rules'] ?? [])[$event] ?? null;

        return is_array($r) && ($r['enabled'] ?? false) ? $r : null;
    }
}
