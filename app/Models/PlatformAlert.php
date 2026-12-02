<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $key
 * @property string $level
 * @property string $title
 * @property string|null $detail
 * @property string $status
 * @property int $checks
 * @property Carbon $first_seen_at
 * @property Carbon $last_seen_at
 * @property Carbon|null $notified_at
 * @property Carbon|null $reminded_at
 * @property Carbon|null $resolved_at
 */
class PlatformAlert extends Model
{
    protected $fillable = ['key', 'level', 'title', 'detail', 'status', 'checks', 'first_seen_at', 'last_seen_at', 'notified_at', 'reminded_at', 'resolved_at'];

    protected function casts(): array
    {
        return ['first_seen_at' => 'datetime', 'last_seen_at' => 'datetime', 'notified_at' => 'datetime', 'reminded_at' => 'datetime', 'resolved_at' => 'datetime'];
    }
}
