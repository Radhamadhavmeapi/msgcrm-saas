<?php

namespace App\Support;

/**
 * UI strings for the frontend. Keys are the English text (Laravel JSON translation convention),
 * so en.json only holds keys that are not plain English (e.g. role.owner) and a missing Hindi
 * string falls back to English.
 */
class Translations
{
    /** @var array<string, array<string, string>> */
    private static array $cache = [];

    /**
     * @return array<string, string>
     */
    public static function for(string $locale): array
    {
        return self::$cache[$locale] ??= self::load($locale);
    }

    /**
     * @return array<string, string>
     */
    private static function load(string $locale): array
    {
        $path = lang_path("{$locale}.json");

        if (! is_file($path)) {
            return [];
        }

        return json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    }
}
