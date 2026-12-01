import { Head } from '@inertiajs/react';
import { Rocket } from 'lucide-react';
import { Illustration } from '@/components/illustrations';
import { PageBody } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { useTrans } from '@/hooks/use-trans';

const copy = {
    coupons: { title: 'Coupons', text: 'Percent or flat discounts with expiry, usage limits and plan restrictions.' },
    invoices: { title: 'Invoices', text: 'Auto-numbered GST tax invoices (PDF) for every approved payment.' },
} as const;

export default function AdminComingSoon({ module }: { module: keyof typeof copy }) {
    const { t } = useTrans();
    const c = copy[module];

    return (
        <>
            <Head title={t(c.title)} />
            <PageBody>
                <section className="relative grid items-center gap-8 overflow-hidden rounded-3xl border-gradient p-8 shadow-soft lg:grid-cols-2">
                    <div className="pointer-events-none absolute inset-0 bg-grid opacity-60 mask-radial" />
                    <div className="relative space-y-4">
                        <Badge variant="brand" className="gap-1">
                            <Rocket className="size-3" />
                            {t('Coming soon')}
                        </Badge>
                        <h1 className="text-3xl font-semibold tracking-tight text-gradient">{t(c.title)}</h1>
                        <p className="text-muted-foreground">{t(c.text)}</p>
                        <p className="text-xs text-muted-foreground">{t('Planned for milestone :m', { m: 'M7' })}</p>
                    </div>
                    <div className="relative flex justify-center">
                        <Illustration name="billing" className="w-full max-w-xs animate-float" />
                    </div>
                </section>
            </PageBody>
        </>
    );
}
