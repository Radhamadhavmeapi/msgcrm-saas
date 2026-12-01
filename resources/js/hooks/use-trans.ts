import { usePage } from '@inertiajs/react';
import { useCallback } from 'react';

export type Replacements = Record<string, string | number>;

/**
 * Translate UI text. Keys are the English strings (lang/hi.json maps them to Hindi);
 * placeholders use Laravel style, e.g. t('Hello :name', { name }).
 */
export function translate(
    translations: Record<string, string>,
    key: string,
    replace?: Replacements,
): string {
    let text = translations[key] ?? key;

    if (replace && Object.keys(replace).length > 0) {
        // Longest names first so ":to" never eats the start of ":total" (same rule as Laravel).
        const names = Object.keys(replace).sort((a, b) => b.length - a.length);
        text = text.replace(new RegExp(`:(${names.map((n) => n.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('|')})`, 'g'), (_, n: string) => String(replace[n]));
    }

    return text;
}

export function useTrans() {
    const { translations, locale } = usePage().props;

    const t = useCallback(
        (key: string, replace?: Replacements) =>
            translate(translations ?? {}, key, replace),
        [translations],
    );

    return { t, locale };
}
