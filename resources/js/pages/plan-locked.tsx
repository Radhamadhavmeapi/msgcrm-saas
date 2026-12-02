import { Head, Link } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import { PageBody } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/hooks/use-trans';

const NAMES: Record<string, string> = { crm_pipeline: 'CRM pipeline' };

/** Shown when the workspace plan does not include a feature. */
export default function PlanLocked({ feature, plan }: { feature: string; plan: string }) {
    const { t } = useTrans();

    return (
        <>
            <Head title={t(NAMES[feature] ?? feature)} />
            <PageBody>
                <section className="mx-auto grid max-w-lg justify-items-center gap-4 rounded-3xl border bg-card/80 p-10 text-center shadow-soft">
                    <span className="flex size-14 items-center justify-center rounded-2xl bg-muted"><Lock className="size-6 text-muted-foreground" /></span>
                    <h1 className="text-xl font-semibold">{t(':feature is not in your plan', { feature: t(NAMES[feature] ?? feature) })}</h1>
                    <p className="text-sm text-muted-foreground">{t('Your plan (:plan) does not include this. Upgrade to use deals, the pipeline board, quotations and sales reports.', { plan })}</p>
                    <Button variant="gradient" asChild><Link href="/billing">{t('See plans')}</Link></Button>
                </section>
            </PageBody>
        </>
    );
}
