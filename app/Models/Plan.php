<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string $price
 * @property string $interval
 * @property int|null $max_numbers
 * @property int|null $max_messages_month
 */
class Plan extends Model
{
    use HasFactory;

    protected $fillable = ['reseller_id', 'name', 'price', 'price_yearly', 'currency', 'interval', 'max_numbers', 'max_messages_month', 'max_contacts', 'max_storage_mb', 'max_agents', 'max_campaigns_month', 'max_flows', 'max_api_calls_month', 'max_ai_tokens_month', 'features', 'is_public', 'is_active', 'sort'];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'price_yearly' => 'decimal:2',
            'features' => 'array',
            'is_public' => 'boolean',
            'is_active' => 'boolean',
            'max_numbers' => 'integer',
            'max_messages_month' => 'integer',
            'max_contacts' => 'integer',
            'max_storage_mb' => 'integer',
            'max_agents' => 'integer',
            'max_campaigns_month' => 'integer',
            'max_flows' => 'integer',
            'max_api_calls_month' => 'integer',
        ];
    }

    /** Feature toggles a plan can switch on (Admin -> Plans). */
    public const FEATURES = ['api', 'webhooks', 'chatbot', 'flow_builder', 'ai', 'group_tools', 'white_label', 'crm_pipeline'];

    public function hasFeature(string $feature): bool
    {
        return in_array($feature, $this->features ?? [], true);
    }

    public function workspaces(): HasMany
    {
        return $this->hasMany(Workspace::class);
    }
}
