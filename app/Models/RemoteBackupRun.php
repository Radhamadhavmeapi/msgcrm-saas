<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $trigger
 * @property string $status
 * @property string|null $snapshot
 * @property int $db_bytes
 * @property int $media_uploaded
 * @property int $media_bytes
 * @property int $media_total
 * @property int $pruned
 * @property string|null $error
 * @property Carbon $started_at
 * @property Carbon|null $finished_at
 */
class RemoteBackupRun extends Model
{
    protected $fillable = ['trigger', 'status', 'snapshot', 'db_bytes', 'media_uploaded', 'media_bytes', 'media_total', 'pruned', 'error', 'user_id', 'started_at', 'finished_at'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public static function lastSuccess(): ?self
    {
        return static::where('status', 'ok')->latest('finished_at')->first();
    }
}
