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

    if (replace) {
        for (const [name, value] of Object.entries(replace)) {
            text = text.replaceAll(`:${name}`, String(value));
        }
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
