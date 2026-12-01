import { Head, Link } from '@inertiajs/react';
import { Ban, Building2, CheckCircle2, Globe, Store } from 'lucide-react';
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
};

export default function ResellerOverview({ reseller, stats }: Props) {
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
