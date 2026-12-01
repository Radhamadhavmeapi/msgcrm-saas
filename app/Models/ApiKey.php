<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Workspace API key. The secret is shown once; only a SHA-256 hash is stored.
 * Format: msk_<prefix>_<secret>.
 *
 * @property array<int, string> $scopes
 */
class ApiKey extends Model
{
    use BelongsToWorkspace;

    public const SCOPES = ['messages.send', 'messages.read', 'numbers.read', 'contacts.read', 'contacts.write', 'groups', 'campaigns', 'flows'];

    protected $fillable = ['workspace_id', 'name', 'prefix', 'key_hash', 'scopes', 'rate_limit', 'last_used_at', 'last_ip', 'revoked_at', 'created_by'];

    protected $hidden = ['key_hash'];

    protected function casts(): array
    {
        return ['scopes' => 'array', 'last_used_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    /** @return array{0: self, 1: string} model + plain key (show once) */
    public static function issue(string $name, array $scopes, int $rateLimit, ?int $by): array
    {
        $prefix = Str::lower(Str::random(8));
        $secret = Str::random(40);
        $plain = "msk_{$prefix}_{$secret}";

        $key = static::create(['name' => $name, 'prefix' => $prefix, 'key_hash' => hash('sha256', $plain), 'scopes' => array_values($scopes), 'rate_limit' => $rateLimit, 'created_by' => $by]);

        return [$key, $plain];
    }

    public function can(string $scope): bool
    {
        return in_array($scope, $this->scopes ?? [], true);
    }
}
