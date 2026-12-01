import { Head, Link } from '@inertiajs/react';
import { CreditCard, KeyRound, Landmark, Receipt } from 'lucide-react';
import { Illustration } from '@/components/illustrations';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Stagger, StaggerItem } from '@/components/ui/motion';
import { useTrans } from '@/hooks/use-trans';

const meta = {
    razorpay: { label: 'Razorpay', icon: CreditCard },
    upi: { label: 'UPI (direct)', icon: KeyRound },
    bank: { label: 'Bank transfer', icon: Landmark },
    manual: { label: 'Manual payments', icon: Receipt },
} as const;

export default function AdminPayments({ methods }: { methods: { key: keyof typeof meta; enabled: boolean; configured: boolean }[] }) {
    const { t } = useTrans();

    return (
        <>
            <Head title={t('Payments')} />
            <PageBody>
                <PageHeader icon={CreditCard} tone="teal" title={t('Payments')} description={t('Payment review queue, invoices and wallet arrive in milestone M7.')} actions={<Button asChild variant="gradient"><Link href="/admin/settings/payments">{t('Payment settings')}</Link></Button>} />
                <Stagger className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    {methods.map((m) => {
                        const M = meta[m.key];

                        return (
                            <StaggerItem key={m.key}>
                                <div className="flex h-full flex-col gap-3 rounded-2xl border bg-card/80 p-5 shadow-soft hover-lift">
                                    <div className="flex size-10 items-center justify-center rounded-xl bg-[color-mix(in_oklab,var(--primary)_12%,transparent)] text-brand">
                                        <M.icon className="size-5" />
                                    </div>
                                    <p className="font-semibold">{t(M.label)}</p>
                                    <div className="mt-auto flex gap-1.5">
                                        <Badge variant={m.enabled ? 'success' : 'muted'}>{m.enabled ? t('Enabled') : t('Off')}</Badge>
                                        {m.enabled && !m.configured && <Badge variant="warning">{t('Needs details')}</Badge>}
                                    </div>
                                </div>
                            </StaggerItem>
                        );
                    })}
                </Stagger>
                <div className="flex flex-col items-center gap-3 rounded-2xl border border-dashed bg-surface/40 py-12 text-center">
                    <Illustration name="billing" />
                    <p className="font-medium">{t('No payments yet')}</p>
                    <p className="max-w-md text-sm text-muted-foreground">{t('Once checkout is live, UPI and bank-transfer payments wait here for review.')}</p>
                </div>
            </PageBody>
        </>
    );
}

AdminPayments.layout = { breadcrumbs: [{ title: 'Payments', href: '/admin/payments' }] };
