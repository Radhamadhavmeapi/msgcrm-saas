import { router, usePage } from '@inertiajs/react';
import { UserRoundX } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/hooks/use-trans';

export function ImpersonationBanner() {
    const { impersonating, auth } = usePage().props;
    const { t } = useTrans();

    if (!impersonating) {
        return null;
    }

    return (
        <div className="sticky top-0 z-50 flex flex-wrap items-center justify-center gap-x-3 gap-y-1 bg-warning px-4 py-2 text-sm font-medium text-black">
            <span>
                {t('You are signed in as :user (impersonated by :admin).', {
                    user: auth.user?.name ?? '',
                    admin: impersonating.name,
                })}
            </span>
            <Button
                size="sm"
                variant="outline"
                className="h-7 gap-1 border-black/30 bg-white/60 text-black hover:bg-white"
                onClick={() => router.post('/impersonation/stop')}
            >
                <UserRoundX className="size-3.5" />
                {t('Stop impersonating')}
            </Button>
        </div>
    );
}
