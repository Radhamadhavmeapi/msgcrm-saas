<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

/** One API call made with a key (newest 100 per key are kept). */
class ApiRequestLog extends Model
{
    use BelongsToWorkspace;

    public const KEEP = 100;

    public const UPDATED_AT = null;

    protected $fillable = ['workspace_id', 'api_key_id', 'method', 'path', 'status', 'duration_ms', 'error_code', 'ip', 'source'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /** Record a call and trim the key's log to the newest KEEP rows. */
    public static function record(ApiKey $key, string $method, string $path, int $status, int $ms, ?string $error, ?string $ip, string $source): void
    {
        static::withoutGlobalScopes()->insert([
            'workspace_id' => $key->workspace_id, 'api_key_id' => $key->id, 'method' => $method, 'path' => mb_substr($path, 0, 255),
            'status' => $status, 'duration_ms' => $ms, 'error_code' => $error ? mb_substr($error, 0, 64) : null, 'ip' => $ip, 'source' => $source, 'created_at' => now(),
        ]);
        $cut = static::withoutGlobalScopes()->where('api_key_id', $key->id)->orderByDesc('id')->skip(self::KEEP)->value('id');
        if ($cut) {
            static::withoutGlobalScopes()->where('api_key_id', $key->id)->where('id', '<=', $cut)->delete();
        }
    }
}
