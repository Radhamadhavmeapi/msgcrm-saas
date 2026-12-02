import { Head, Link } from '@inertiajs/react';
import { AlertTriangle, ArrowRight, Building2, IndianRupee, MessageSquare, Smartphone, UserPlus, Users } from 'lucide-react';
import { Area, AreaChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import type { AuditEntry } from '@/components/audit-list';
import { AuditList } from '@/components/audit-list';
import { PageBody, PageHeader } from '@/components/page-header';
import { StatCard } from '@/components/stat-card';
import { Button } from '@/components/ui/button';
import { Stagger, StaggerItem } from '@/components/ui/motion';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

type Point = { date: string; value: number };
type Props = {
    kpis: { mrr: number; active_workspaces: number; connected_numbers: number; numbers_total: number; messages_today: number; messages_month: number; signups_7d: number; users: number; resellers: number; pending_payments: number };
    charts: { messages: Point[]; signups: Point[] };
    alerts: { level: 'warning' | 'danger'; text: string; href: string; detail?: string | null; action?: string }[];
    recentAudit: AuditEntry[];
};

function Chart({ data, color, label }: { data: Point[]; color: string; label: string }) {
    const { locale } = useTrans();
    const day = (d: string) => new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { day: 'numeric', month: 'short' }).format(new Date(d));
    const id = `g-${label.replace(/\W/g, '')}`;

    return (
        <div className="h-56">
            <ResponsiveContainer width="100%" height="100%">
                <AreaChart data={data} margin={{ left: -18, right: 6, top: 6 }}>
                    <defs>
                        <linearGradient id={id} x1="0" x2="0" y1="0" y2="1">
                            <stop offset="0%" stopColor={color} stopOpacity={0.35} />
                            <stop offset="100%" stopColor={color} stopOpacity={0} />
                        </linearGradient>
                    </defs>
                    <CartesianGrid vertical={false} stroke="var(--border)" />
                    <XAxis dataKey="date" tickFormatter={day} tickLine={false} axisLine={false} tick={{ fill: 'var(--muted-foreground)', fontSize: 11 }} minTickGap={24} />
                    <YAxis allowDecimals={false} tickLine={false} axisLine={false} tick={{ fill: 'var(--muted-foreground)', fontSize: 11 }} width={44} />
                    <Tooltip labelFormatter={(d) => day(String(d))} contentStyle={{ background: 'var(--popover)', border: '1px solid var(--border-strong)', borderRadius: 12, fontSize: 12 }} />
                    <Area type="monotone" dataKey="value" name={label} stroke={color} strokeWidth={2} fill={`url(#${id})`} />
                </AreaChart>
            </ResponsiveContainer>
        </div>
    );
}

export default function AdminOverview({ kpis, charts, alerts, recentAudit }: Props) {
    const { t, locale } = useTrans();
    const nf = new Intl.NumberFormat(locale === 'hi' ? 'hi-IN' : 'en-IN');
    const fmt = (n: number) => nf.format(Math.round(n));
    const inr = (n: number) => new Intl.NumberFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { maximumFractionDigits: 0 }).format(n);

    return (
        <>
            <Head title={t('Admin panel')} />
            <PageBody>
                <PageHeader title={<span className="text-gradient-ai">{t('Platform overview')}</span>} description={t('Revenue, usage and health across every workspace.')} />

                {alerts.length > 0 && (
                    <div className="grid gap-2">
                        {alerts.map((a) => (
                            <Link
                                key={a.text}
                                href={a.href}
                                className={cn(
                                    'flex items-center gap-3 rounded-xl border px-4 py-3 text-sm transition-colors hover:bg-accent',
                                    a.level === 'danger'
                                        ? 'border-[color-mix(in_oklab,var(--destructive)_35%,transparent)] bg-[color-mix(in_oklab,var(--destructive)_10%,transparent)]'
                                        : 'border-[color-mix(in_oklab,var(--warning)_40%,transparent)] bg-[color-mix(in_oklab,var(--warning)_10%,transparent)]',
                                )}
                            >
                                <AlertTriangle className={cn('size-4 shrink-0', a.level === 'danger' ? 'text-destructive-foreground' : 'text-warning')} />
                                <span className="grid min-w-0 flex-1 gap-0.5">
                                    <span>{a.text}</span>
                                    {a.detail && <span className="truncate font-mono text-xs text-muted-foreground">{a.detail}</span>}
                                </span>
                                {a.action && <span className="hidden shrink-0 text-xs font-medium sm:inline">{a.action}</span>}
                                <ArrowRight className="size-4 shrink-0 text-muted-foreground" />
                            </Link>
                        ))}
                    </div>
                )}

                <Stagger className="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-3 xl:grid-cols-6">
                    <StaggerItem>
                        <StatCard label={t('MRR (₹)')} value={kpis.mrr} format={inr} sub={t('from active paid plans')} icon={IndianRupee} />
                    </StaggerItem>
                    <StaggerItem>
                        <StatCard label={t('Active workspaces')} value={kpis.active_workspaces} format={fmt} sub={t(':count users', { count: fmt(kpis.users) })} icon={Building2} />
                    </StaggerItem>
                    <StaggerItem>
                        <StatCard label={t('Connected numbers')} value={kpis.connected_numbers} format={fmt} sub={t('of :total linked', { total: fmt(kpis.numbers_total) })} icon={Smartphone} />
                    </StaggerItem>
                    <StaggerItem>
                        <StatCard label={t('Messages today')} value={kpis.messages_today} format={fmt} sub={t(':count this month', { count: fmt(kpis.messages_month) })} icon={MessageSquare} tone="ai" />
                    </StaggerItem>
                    <StaggerItem>
                        <StatCard label={t('Sign-ups (7 days)')} value={kpis.signups_7d} format={fmt} sub={t(':count resellers', { count: fmt(kpis.resellers) })} icon={UserPlus} />
                    </StaggerItem>
                    <StaggerItem>
                        <StatCard label={t('Pending payments')} value={kpis.pending_payments} format={fmt} sub={t('UPI / bank proofs awaiting review')} icon={Users} />
                    </StaggerItem>
                </Stagger>

                <div className="grid gap-4 lg:grid-cols-2">
                    <section className="rounded-2xl border bg-card/80 p-5 shadow-soft">
                        <h2 className="mb-4 text-sm font-semibold">{t('Messages per day (all workspaces)')}</h2>
                        <Chart data={charts.messages} color="var(--chart-2)" label={t('Messages')} />
                    </section>
                    <section className="rounded-2xl border bg-card/80 p-5 shadow-soft">
                        <h2 className="mb-4 text-sm font-semibold">{t('Sign-ups per day')}</h2>
                        <Chart data={charts.signups} color="var(--chart-1)" label={t('Sign-ups')} />
                    </section>
                </div>

                <section className="rounded-2xl border bg-card/80 p-5 shadow-soft">
                    <div className="mb-2 flex items-center justify-between">
                        <h2 className="text-sm font-semibold">{t('Recent activity')}</h2>
                        <Button asChild variant="ghost" size="sm">
                            <Link href="/admin/audit-logs">{t('View all')}</Link>
                        </Button>
                    </div>
                    <AuditList entries={recentAudit} />
                </section>
            </PageBody>
        </>
    );
}

AdminOverview.layout = { breadcrumbs: [{ title: 'Overview', href: '/admin' }] };
