import { Link, usePage } from '@inertiajs/react';

/** Small footer line: platform version ("v2026.12.08 · a172389"), links to Settings → About. */
export function PlatformFooter() {
    const { platform } = usePage<{ platform?: { label: string } }>().props;
    if (!platform?.label) return null;

    return (
        <footer className="px-4 py-3 text-center text-[11px] text-muted-foreground" data-test="platform-version">
            <Link href="/settings/about" className="hover:text-foreground">
                {platform.label}
            </Link>
        </footer>
    );
}
