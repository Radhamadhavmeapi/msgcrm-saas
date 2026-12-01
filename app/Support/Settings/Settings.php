<?php

namespace App\Support\Settings;

use App\Models\Setting;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Platform settings: stored in the settings table (secrets encrypted with APP_KEY), cached as one
 * array, with schema defaults (.env / config) as fallback. A version number in the cache lets
 * long-running queue workers notice changes (see AppServiceProvider).
 */
class Settings
{
    public const CACHE_KEY = 'platform-settings:v1';

    public const VERSION_KEY = 'platform-settings:version';

    /** @var array<string, array{value: string|null, encrypted: bool}>|null */
    private static ?array $loaded = null;

    /**
     * @return array<string, array{value: string|null, encrypted: bool}>
     */
    private static function stored(): array
    {
        if (self::$loaded !== null) {
            return self::$loaded;
        }

        try {
            return self::$loaded = Cache::rememberForever(self::CACHE_KEY, function () {
                if (! Schema::hasTable('settings')) {
                    return [];
                }

                return Setting::query()->get(['key', 'value', 'is_encrypted'])
                    ->mapWithKeys(fn (Setting $s) => [$s->key => ['value' => $s->value, 'encrypted' => $s->is_encrypted]])
                    ->all();
            });
        } catch (Throwable) {
            // No DB / cache yet (install, some console commands): defaults only.
            return self::$loaded = [];
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $field = SettingsSchema::fields()[$key] ?? null;
        $row = self::stored()[$key] ?? null;

        if ($row === null || $row['value'] === null || $row['value'] === '') {
            return $default ?? $field['default'] ?? null;
        }

        $value = $row['value'];

        if ($row['encrypted']) {
            try {
                $value = Crypt::decryptString($value);
            } catch (DecryptException) {
                return $default ?? $field['default'] ?? null;
            }
        }

        return self::cast($value, $field['type'] ?? 'string');
    }

    public static function has(string $key): bool
    {
        $row = self::stored()[$key] ?? null;

        return $row !== null && $row['value'] !== null && $row['value'] !== '';
    }

    /**
     * Save settings. Secret fields left empty keep their current value. Audit-logs the changed
     * keys (never secret values).
     *
     * @param  array<string, mixed>  $values
     * @return list<string> changed keys
     */
    public static function set(array $values, ?User $actor = null): array
    {
        $fields = SettingsSchema::fields();
        $changed = [];

        foreach ($values as $key => $value) {
            if (! isset($fields[$key])) {
                continue;
            }

            $type = $fields[$key]['type'];

            if ($type === 'secret' && ($value === null || $value === '')) {
                continue;
            }

            $stored = self::serialize($value, $type);
            $current = self::stored()[$key] ?? null;
            $currentPlain = $current === null ? null : ($current['encrypted'] ? self::decryptOrNull($current['value']) : $current['value']);

            if ($current !== null && $currentPlain === $stored) {
                continue;
            }

            $encrypted = $type === 'secret' && $stored !== null;
            Setting::updateOrCreate(['key' => $key], [
                'value' => $encrypted ? Crypt::encryptString($stored) : $stored,
                'is_encrypted' => $encrypted,
                'updated_by' => $actor?->id,
            ]);
            $changed[] = $key;
        }

        if ($changed !== []) {
            self::flush();
            Audit::log('settings.updated', null, ['keys' => $changed], actor: $actor);
        }

        return $changed;
    }

    /** Forget the cache and bump the version so queue workers reload. */
    public static function flush(): void
    {
        self::$loaded = null;
        Cache::forget(self::CACHE_KEY);
        Cache::forever(self::VERSION_KEY, (int) Cache::get(self::VERSION_KEY, 0) + 1);
    }

    public static function version(): int
    {
        try {
            return (int) Cache::get(self::VERSION_KEY, 0);
        } catch (Throwable) {
            return 0;
        }
    }

    /** Drop the per-process copy (next get() re-reads the cache). */
    public static function forgetLocal(): void
    {
        self::$loaded = null;
    }

    private static function cast(string $value, string $type): mixed
    {
        return match ($type) {
            'int' => is_numeric($value) ? (int) $value : null,
            'bool' => $value === '1',
            'csv' => $value,
            default => $value,
        };
    }

    private static function serialize(mixed $value, string $type): ?string
    {
        if ($value === null) {
            return null;
        }

        return match ($type) {
            'bool' => filter_var($value, FILTER_VALIDATE_BOOL) ? '1' : '0',
            'int' => $value === '' ? null : (string) (int) $value,
            'csv' => implode(',', array_filter(array_map(fn ($v) => strtoupper(trim($v)), explode(',', (string) $value)))),
            default => trim((string) $value) === '' ? null : (string) $value,
        };
    }

    private static function decryptOrNull(?string $value): ?string
    {
        try {
            return $value === null ? null : Crypt::decryptString($value);
        } catch (DecryptException) {
            return null;
        }
    }
}
