import { Link } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import { Dismissible } from '@/components/dismiss-button';
import { useTrans } from '@/hooks/use-trans';

export type DownNumber = { id: number; name: string | null; phone: string | null; status: string; reason?: string | null; since: string | null };

/** Logged-out / disconnected numbers: what is paused and how to fix it (Numbers → Connect → scan again). */
export function NumbersDownBanner({ numbers }: { numbers?: DownNumber[] }) {
    const { t } = useTrans();
    if (!numbers?.length) {
        return null;
    }

    return (
        <div className="grid gap-2" data-test="numbers-down-banner">
            {numbers.map((n) => (
                <Dismissible key={n.id} id={`numdown:${n.id}:${n.since ?? ''}`}>
                <div role="alert" className="flex flex-wrap items-start gap-2 rounded-xl border border-[color-mix(in_oklab,var(--destructive)_45%,transparent)] bg-[color-mix(in_oklab,var(--destructive)_8%,transparent)] px-4 py-3 text-sm">
                    <TriangleAlert className="mt-0.5 size-4 shrink-0 text-destructive" />
                    <span className="flex-1">
                        <span className="font-medium">
                            {t(n.reason === 'relink_needed' ? 'WhatsApp stopped delivering to your number :name: it needs to be linked again.' : n.status === 'logged_out' ? 'Your WhatsApp number :name has been logged out.' : 'Your WhatsApp number :name is disconnected.', { name: `${n.name || '#' + n.id}${n.phone ? ` (+${n.phone})` : ''}` })}
                        </span>{' '}
                        {t('Campaigns and automations on this number are paused. Open Connect and scan again to keep using it.')}
                    </span>
                    <Link href={`/numbers/${n.id}`} className="font-medium text-brand underline-offset-2 hover:underline">
                        {t('Connect')}
                    </Link>
                    <a href="/docs/connect-qr" target="_blank" rel="noreferrer" className="text-muted-foreground underline-offset-2 hover:underline">
                        {t('Guide')}
                    </a>
                    <span className="w-6" aria-hidden />
                </div>
                </Dismissible>
            ))}
        </div>
    );
}
