import { Head, Link } from '@inertiajs/react';
import { Ban, Building2, CheckCircle2, Globe, IndianRupee, MessageSquare, Smartphone, Store, TimerReset } from 'lucide-react';
import { Meter } from '@/components/ui/meter';
import { PageBody, PageHeader } from '@/components/page-header';
import { StatCard } from '@/components/stat-card';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useTrans } from '@/hooks/use-trans';

type Props = {
    reseller: {
        name: string;
        slug: string;
        max_workspaces: number | null;
        max_numbers: number | null;
        monthly_message_pool: number | null;
        credits: string;
    };
    stats: { customers: number; active: number; suspended: number; domains: number };
    revenue: { month: number; to_review: number; months: { month: string; total: number }[] };
    usage: { messages: number; numbers: number; expiring: number; paused: number };
};

export default function ResellerOverview({ reseller, stats, revenue, usage }: Props) {
    const { t, locale } = useTrans();
    const nf = new Intl.NumberFormat(locale === 'hi' ? 'hi-IN' : 'en-IN');
    const limit = (v: number | null) => (v === null ? t('Unlimited') : nf.format(v));

    return (
        <>
            <Head title={t('Reseller panel')} />
            <PageBody>
                <PageHeader icon={Store} tone="amber"
                    title={reseller.name}
                    description={t('Manage your customers, brand and domains.')}
                    actions={
                        <Button asChild>
                            <Link href="/reseller/customers/create">{t('Add customer')}</Link>
                        </Button>
                    }
                />
                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard label={t('Customers')} value={stats.customers} format={(n: number) => nf.format(Math.round(n))} sub={t('of :limit allowed', { limit: limit(reseller.max_workspaces) })} icon={Building2} />
                    <StatCard label={t('Active')} value={stats.active} format={(n: number) => nf.format(Math.round(n))} icon={CheckCircle2} />
                    <StatCard label={t('Suspended')} value={stats.suspended} format={(n: number) => nf.format(Math.round(n))} icon={Ban} />
                    <StatCard label={t('Domains')} value={stats.domains} format={(n: number) => nf.format(Math.round(n))} icon={Globe} />
                </div>
                <div className="grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <IndianRupee className="size-4" />
                                {t('Revenue')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-3">
                            <p className="text-2xl font-bold tabular">₹{nf.format(Math.round(revenue.month))}</p>
                            <p className="text-xs text-muted-foreground">
                                {t('This month, from payments you collected.')}{' '}
                                {revenue.to_review > 0 && (
                                    <Link href="/reseller/payments" className="text-brand underline">
                                        {t(':n to review', { n: revenue.to_review })}
                                    </Link>
                                )}
                            </p>
                            <div className="flex h-24 items-end gap-2" role="img" aria-label={t('Revenue for the last 6 months')}>
                                {revenue.months.map((m) => {
                                    const max = Math.max(1, ...revenue.months.map((x) => x.total));
                                    return (
                                        <div key={m.month} className="flex flex-1 flex-col items-center gap-1">
                                            <div className="w-full rounded-t-md bg-brand-gradient" style={{ height: `${Math.max(2, (m.total / max) * 72)}px` }} title={`₹${nf.format(Math.round(m.total))}`} />
                                            <span className="text-[10px] text-muted-foreground">{m.month}</span>
                                        </div>
                                    );
                                })}
                            </div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Usage across customers')}</CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-4">
                            <Meter label={t('Messages this month')} used={usage.messages} limit={reseller.monthly_message_pool} unlimitedLabel={t('Unlimited')} />
                            <Meter label={t('WhatsApp numbers')} used={usage.numbers} limit={reseller.max_numbers} unlimitedLabel={t('Unlimited')} />
                            <dl className="grid grid-cols-2 gap-2 text-sm">
                                <div className="flex items-center gap-2">
                                    <TimerReset className="size-4 text-warning" />
                                    <dt className="text-muted-foreground">{t('Expiring in 7 days')}</dt>
                                    <dd className="ml-auto font-semibold">{usage.expiring}</dd>
                                </div>
                                <div className="flex items-center gap-2">
                                    <Ban className="size-4 text-destructive-foreground" />
                                    <dt className="text-muted-foreground">{t('Sending paused')}</dt>
                                    <dd className="ml-auto font-semibold">{usage.paused}</dd>
                                </div>
                            </dl>
                        </CardContent>
                    </Card>
                </div>
                <Card>
                    <CardHeader>
                        <CardTitle>{t('Your limits')}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <dl className="grid gap-4 text-sm sm:grid-cols-3">
                            <div>
                                <dt className="text-muted-foreground">{t('Customer workspaces')}</dt>
                                <dd className="text-lg font-semibold">{limit(reseller.max_workspaces)}</dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground">{t('WhatsApp numbers')}</dt>
                                <dd className="text-lg font-semibold">{limit(reseller.max_numbers)}</dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground">{t('Messages per month')}</dt>
                                <dd className="text-lg font-semibold">{limit(reseller.monthly_message_pool)}</dd>
                            </div>
                        </dl>
                        <p className="mt-4 text-xs text-muted-foreground">{t('Limits are set by the platform. Contact support to change them.')}</p>
                    </CardContent>
                </Card>
            </PageBody>
        </>
    );
}

ResellerOverview.layout = { breadcrumbs: [{ title: 'Overview', href: '/reseller' }] };
