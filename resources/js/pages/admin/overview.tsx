import { Head, Link } from '@inertiajs/react';
import { Ban, Building2, ShieldAlert, Store, UserPlus, Users } from 'lucide-react';
import type { AuditEntry } from '@/components/audit-list';
import { AuditList } from '@/components/audit-list';
import { PageBody, PageHeader } from '@/components/page-header';
import { StatCard } from '@/components/stat-card';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useTrans } from '@/hooks/use-trans';

type Props = {
    stats: { users: number; users_new_7d: number; workspaces: number; workspaces_suspended: number; resellers: number; users_suspended: number };
    recentAudit: AuditEntry[];
    twoFactorMissing: boolean;
};

export default function AdminOverview({ stats, recentAudit, twoFactorMissing }: Props) {
    const { t, locale } = useTrans();
    const nf = new Intl.NumberFormat(locale === 'hi' ? 'hi-IN' : 'en-IN');

    return (
        <>
            <Head title={t('Admin panel')} />
            <PageBody>
                <PageHeader title={t('Admin panel')} description={t('Platform-wide view of resellers, workspaces and users.')} />

                {twoFactorMissing && (
                    <Alert variant="destructive">
                        <ShieldAlert className="size-4" />
                        <AlertTitle>{t('Turn on two-factor authentication')}</AlertTitle>
                        <AlertDescription>
                            <p>{t('Super admin accounts can impersonate any user. Protect yours with 2FA.')}</p>
                            <Button asChild size="sm" variant="outline" className="mt-2">
                                <Link href="/settings/security">{t('Set up 2FA')}</Link>
                            </Button>
                        </AlertDescription>
                    </Alert>
                )}

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    <StatCard label={t('Users')} value={stats.users} format={(n: number) => nf.format(Math.round(n))} sub={t(':count new in 7 days', { count: nf.format(stats.users_new_7d) })} icon={Users} />
                    <StatCard label={t('Workspaces')} value={stats.workspaces} format={(n: number) => nf.format(Math.round(n))} sub={t(':count suspended', { count: nf.format(stats.workspaces_suspended) })} icon={Building2} />
                    <StatCard label={t('Resellers')} value={stats.resellers} format={(n: number) => nf.format(Math.round(n))} icon={Store} />
                    <StatCard label={t('Suspended users')} value={stats.users_suspended} format={(n: number) => nf.format(Math.round(n))} icon={Ban} />
                    <StatCard label={t('Sign-ups this week')} value={stats.users_new_7d} format={(n: number) => nf.format(Math.round(n))} icon={UserPlus} />
                </div>

                <Card>
                    <CardHeader className="flex flex-row items-center justify-between">
                        <CardTitle>{t('Recent activity')}</CardTitle>
                        <Button asChild variant="outline" size="sm">
                            <Link href="/admin/audit-logs">{t('View all')}</Link>
                        </Button>
                    </CardHeader>
                    <CardContent>
                        <AuditList entries={recentAudit} />
                    </CardContent>
                </Card>
            </PageBody>
        </>
    );
}

AdminOverview.layout = { breadcrumbs: [{ title: 'Overview', href: '/admin' }] };
