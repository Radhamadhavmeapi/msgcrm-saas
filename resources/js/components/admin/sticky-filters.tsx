import { router, usePage } from '@inertiajs/react';
import { useEffect } from 'react';

const KEY = (path: string) => `admin-filters:${path}`;
const IGNORE = ['page', 'open', 'cursor'];

/**
 * Sticky filters for admin lists: the last filter query of a page is remembered per browser and
 * restored when you come back without one. Render once on a list page.
 */
export function StickyFilters() {
    const { url } = usePage();
    const [path, qs = ''] = url.split('?');

    useEffect(() => {
        const params = new URLSearchParams(qs);
        IGNORE.forEach((k) => params.delete(k));
        try {
            if ([...params.keys()].length === 0) {
                const saved = localStorage.getItem(KEY(path));
                if (saved && !qs) {
                    router.get(`${path}?${saved}`, {}, { replace: true, preserveScroll: true, preserveState: true });
                }

                return;
            }
            localStorage.setItem(KEY(path), params.toString());
        } catch {
            /* storage unavailable */
        }
    }, [path, qs]);

    return null;
}

/** "Clear filters" also forgets them. */
export function clearStickyFilters(path: string) {
    try {
        localStorage.removeItem(KEY(path));
    } catch {
        /* ignore */
    }
    router.get(path, {}, { replace: true });
}
