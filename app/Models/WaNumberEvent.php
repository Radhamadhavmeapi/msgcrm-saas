<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Connection history of a number: connected / reconnecting / disconnected / logged_out, plus
 * paused / resumed (sending switched off by the workspace). Source for the timeline and uptime.
 *
 * @property int $id
 * @property int $wa_number_id
 * @property string $type
 * @property string|null $reason
 * @property Carbon $created_at
 */
class WaNumberEvent extends Model
{
    use BelongsToWorkspace;

    public const UPDATED_AT = null;

    /** Types that start a "down" period (paused/resumed don't change the connection). */
    public const DOWN = ['reconnecting', 'disconnected', 'logged_out'];

    protected $fillable = ['workspace_id', 'wa_number_id', 'type', 'reason', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /** Record an event for a number (works outside a request: the workspace comes from the number). */
    public static function record(WaNumber $number, string $type, ?string $reason = null, ?Carbon $at = null): void
    {
        // Collapse repeats (e.g. several reconnect attempts in a row) into the first one.
        $last = static::withoutGlobalScopes()->where('wa_number_id', $number->id)->latest('id')->first(['type']);
        if ($last && $last->type === $type && $type !== 'connected') {
            return;
        }

        static::withoutGlobalScopes()->create([
            'workspace_id' => $number->workspace_id,
            'wa_number_id' => $number->id,
            'type' => $type,
            'reason' => $reason !== null ? mb_substr($reason, 0, 100) : null,
            'created_at' => $at ?? now(),
        ]);
    }
}
