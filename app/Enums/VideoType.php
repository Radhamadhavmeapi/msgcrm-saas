<?php

namespace App\Enums;

/**
 * Video types for Episodes (App\Support\Episodes). Only an Episode has a number ("EP 12") and the address
 * ep-12-<slug>; every other type shows its label as the badge and has the address <slug>.
 * Add a case to add a type (no migration). Never remove or rename a value that videos use: rename the label instead.
 */
enum VideoType: string
{
    case Episode = 'episode';
    case Tutorial = 'tutorial';
    case Short = 'short';

    public function label(): string
    {
        return match ($this) {
            self::Episode => 'Episode',
            self::Tutorial => 'Tutorial',
            self::Short => 'Short',
        };
    }

    /** Heading of this type's section on the website. */
    public function section(): string
    {
        return match ($this) {
            self::Episode => 'Episodes',
            self::Tutorial => 'Tutorials',
            self::Short => 'Shorts',
        };
    }

    public function numbered(): bool
    {
        return $this === self::Episode;
    }

    /** @return list<array{key: string, label: string, section: string, numbered: bool}> */
    public static function options(): array
    {
        return array_map(fn (self $t) => ['key' => $t->value, 'label' => $t->label(), 'section' => $t->section(), 'numbered' => $t->numbered()], self::cases());
    }
}
