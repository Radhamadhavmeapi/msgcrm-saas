<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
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
 */
class WaNumber extends Model
{
    /** @use HasFactory<WaNumberFactory> */
    use BelongsToWorkspace, HasFactory, SoftDeletes;

    public const STATUSES = ['pending', 'qr', 'pairing', 'connecting', 'connected', 'disconnected', 'logged_out'];

    protected $fillable = ['workspace_id', 'connect_method', 'phone', 'name', 'avatar_path', 'status', 'last_error', 'connected_at', 'last_seen_at', 'hourly_cap', 'daily_cap', 'health_score'];

    protected function casts(): array
    {
        return [
            'connected_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'hourly_cap' => 'integer',
            'daily_cap' => 'integer',
            'health_score' => 'integer',
        ];
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function isConnected(): bool
    {
        return $this->status === 'connected';
    }

    /**
     * @return array<string, mixed>
     */
    public function toCard(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'avatar_url' => $this->avatar_path ? '/storage/'.$this->avatar_path : null,
            'status' => $this->status,
            'connect_method' => $this->connect_method,
            'last_error' => $this->last_error,
            'connected_at' => $this->connected_at?->toIso8601String(),
            'last_seen_at' => $this->last_seen_at?->toIso8601String(),
            'hourly_cap' => $this->hourly_cap,
            'daily_cap' => $this->daily_cap,
            'health_score' => $this->health_score,
        ];
    }
}
