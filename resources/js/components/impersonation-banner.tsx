import { router, usePage } from '@inertiajs/react';
import { UserRoundX } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/hooks/use-trans';

/** Always visible while an admin is signed in as a customer: who, as whom, since when, why, and the way out. */
export function ImpersonationBanner() {
    const { impersonating, auth } = usePage().props as { impersonating?: { name: string; since?: string | null; reason?: string | null } | null; auth: { user?: { name: string; email: string } | null } };
    const { t } = useTrans();
    const [, tick] = useState(0);

    useEffect(() => {
        const id = setInterval(() => tick((n) => n + 1), 30000);

        return () => clearInterval(id);
    }, []);

    if (!impersonating) {
        return null;
    }
    const minutes = impersonating.since ? Math.max(0, Math.round((Date.now() - new Date(impersonating.since).getTime()) / 60000)) : null;

    return (
        <div role="status" className="sticky top-0 z-50 flex flex-wrap items-center justify-center gap-x-3 gap-y-1 bg-warning px-4 py-2 text-sm font-medium text-black" data-test="impersonation-banner">
            <span>
                {t(':admin is signed in as :user (:email).', { admin: impersonating.name, user: auth.user?.name ?? '', email: auth.user?.email ?? '' })}
                {minutes !== null && <> {t('Since :n min.', { n: minutes })}</>}
                {impersonating.reason && <span className="font-normal"> · {t('Reason: :r', { r: impersonating.reason })}</span>}
            </span>
            <Button size="sm" variant="outline" className="h-7 gap-1 border-black/30 bg-white/70 text-black hover:bg-white" onClick={() => router.post('/impersonation/stop')} data-test="stop-impersonating">
                <UserRoundX className="size-3.5" />
                {t('Exit impersonation')}
            </Button>
        </div>
    );
}
