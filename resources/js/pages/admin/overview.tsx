import { Deferred, Head, Link, router, usePage } from '@inertiajs/react';
import { Activity, AlertTriangle, ArrowRight, CloudUpload, Cpu, GitCommit, HardDrive, MemoryStick, Server, Smartphone, X } from 'lucide-react';
import { Area, AreaChart, Bar, BarChart, CartesianGrid, Cell, Pie, PieChart, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { ChartCard, Legend, OTHER, SERIES, axis, tooltip } from '@/components/admin/chart-card';
import { DateRange } from '@/components/admin/date-range';
import type { FollowupAttention } from '@/components/admin/followup-attention';
import { attentionHref, attentionLines } from '@/components/admin/followup-attention';
import { KpiTile } from '@/components/admin/kpi-tile';
import { AuditList } from '@/components/audit-list';
import type { AuditEntry } from '@/components/audit-list';
import { money } from '@/components/crm/types';
import { relativeTime } from '@/components/numbers/number-card';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

type Kpi = { key: string; value: number; change: number | null; spark: number[]; hint?: number };
type Live = {
    engine: { ok?: boolean; sessions?: number; connected?: number; uptime_s?: number; memory_mb?: number } | null;
    numbers: { id: number; name: string | null; phone: string | null; status: string; last_error: string | null; health_score: number | null; last_seen_at: string | null; workspace: { id: number; name: string } | null }[];
    numberCounts: Record<string, number>;
    queue: { size: number | null; failed: number | null; horizon: string };
    server: { latest: { cpu_pct: number; mem_pct: number | null; load: number[]; cpus: number; at: string; mem_total: number | null } | null; history: { at: string; cpu: number; mem: number | null }[] };
    disk: { free: number; total: number } | null;
    deploy: { commit: string | null; deployed_at: string | null; by: string | null; version: string };
    remoteBackup?: { configured: boolean; last_success: string | null; last_failed: string | null };
};
type Row = { id: number; name: string; value: number };
type Lists = {
    topMessages: Row[]; topRevenue: Row[];
    expiringTrials: { id: number; name: string; owner: string | null; plan: string | null; expires_at: string }[];
    toReview: { id: number; workspace: string | null; total: number; method: string; created_at: string }[];
    signups: { id: number; name: string; email: string; created_at: string; verified: boolean }[];
    recentAudit: AuditEntry[];
};
type Props = {
    range: { from: string; to: string; days: number };
    kpis: Kpi[];
    charts: {
        mrr: { month: string; mrr: number }[];
        revenueByMethod: Record<string, number>;
        planMix: { plan: string; workspaces: number }[];
        messagesBySource: ({ date: string } & Record<string, number | string>)[];
        funnel: { step: string; value: number }[];
        trialConversion: { trials: number; paid: number; rate: number | null };
    };
    live?: Live;
    lists?: Lists;
    alerts: { id: string; level: 'warning' | 'danger'; text: string; href: string; detail?: string | null; action?: string }[];
    /** "Needs attention · Follow-ups" counts (null when the follow-ups module could not be read). */
    followups?: FollowupAttention | null;
};

const SOURCES = ['campaigns', 'team', 'automation', 'api', 'groups'] as const;
const METHODS = ['upi', 'bank', 'razorpay', 'manual'] as const;

function Panel({ title, href, children, className }: { title: string; href?: string; children: React.ReactNode; className?: string }) {
    const { t } = useTrans();

    return (
        <section className={cn('grid min-w-0 content-start gap-2 overflow-hidden rounded-2xl border bg-card/80 p-4 shadow-soft', className)}>
            <div className="flex items-center justify-between">
                <h2 className="text-sm font-semibold">{title}</h2>
                {href && <Link href={href} className="text-xs text-brand hover:underline">{t('View all')}</Link>}
            </div>
            {children}
        </section>
    );
}

const PanelSkeleton = () => <div className="grid gap-2"><Skeleton className="h-4 w-2/3" /><Skeleton className="h-4 w-1/2" /><Skeleton className="h-4 w-3/4" /><Skeleton className="h-4 w-1/3" /></div>;

export default function AdminOverview({ range, kpis, charts, live, lists, alerts, followups }: Props) {
    const dismissedBanners = (usePage().props.dismissedBanners as string[] | undefined) ?? [];
    const { t, locale } = useTrans();
    const nf = new Intl.NumberFormat(locale === 'hi' ? 'hi-IN' : 'en-IN');
    const inr = (n: number, compact = true) => money(n, 'INR', compact);
    const k = Object.fromEntries(kpis.map((x) => [x.key, x])) as Record<string, Kpi>;
    const month = (m: string) => new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { month: 'short', year: '2-digit' }).format(new Date(`${m}-01`));
    const day = (d: string) => new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { day: 'numeric', month: 'short' }).format(new Date(d));
    const sourceLabel: Record<string, string> = { campaigns: t('Campaigns'), team: t('Team (Live Chat)'), automation: t('Automation & bots'), api: t('API'), groups: t('Groups & channels'), other: t('Other') };
    const methodLabel: Record<string, string> = { upi: 'UPI', bank: t('Bank transfer'), razorpay: 'Razorpay', manual: t('Manual'), other: t('Other') };
    const methods = [...METHODS.map((m, i) => ({ key: m, color: SERIES[i] })), { key: 'other', color: OTHER }];
    const byMethod = methods.map((m) => ({ ...m, value: m.key === 'other' ? Object.entries(charts.revenueByMethod).filter(([key]) => !(METHODS as readonly string[]).includes(key)).reduce((a, [, v]) => a + v, 0) : (charts.revenueByMethod[m.key] ?? 0) })).filter((m) => m.value > 0);
    const plans = [...charts.planMix.slice(0, 5), ...(charts.planMix.length > 5 ? [{ plan: t('Other plans'), workspaces: charts.planMix.slice(5).reduce((a, p) => a + p.workspaces, 0) }] : [])];
    const planTotal = plans.reduce((a, p) => a + p.workspaces, 0);
    const funnelMax = Math.max(1, ...charts.funnel.map((f) => f.value));
    const usedSources = [...SOURCES, 'other'].filter((s) => charts.messagesBySource.some((d) => Number(d[s] ?? 0) > 0));

    return (
        <>
            <Head title={t('Admin panel')} />
            <PageBody>
                <PageHeader
                    title={t('Command centre')}
                    description={t('Revenue, growth and platform health. Everything below uses the selected range.')}
                    actions={<DateRange from={range.from} to={range.to} />}
                />

                {alerts.length > 0 && (
                    <div className="grid gap-2" data-test="admin-alerts">
                        {alerts.filter((a) => !dismissedBanners.includes(a.id)).map((a) => (
                            <div key={a.id} className={cn('flex items-center rounded-xl border text-sm', a.level === 'danger' ? 'border-[color-mix(in_oklab,var(--destructive)_35%,transparent)] bg-[color-mix(in_oklab,var(--destructive)_10%,transparent)]' : 'border-[color-mix(in_oklab,var(--warning)_40%,transparent)] bg-[color-mix(in_oklab,var(--warning)_10%,transparent)]')}>
                                <Link href={a.href} className="flex min-w-0 flex-1 items-center gap-3 rounded-l-xl px-4 py-2.5 transition-colors hover:bg-accent">
                                    <AlertTriangle className={cn('size-4 shrink-0', a.level === 'danger' ? 'text-destructive-foreground' : 'text-warning')} />
                                    <span className="grid min-w-0 flex-1 gap-0.5"><span>{a.text}</span>{a.detail && <span className="truncate font-mono text-xs text-muted-foreground">{a.detail}</span>}</span>
                                    {a.action && <span className="hidden shrink-0 text-xs font-medium sm:inline">{a.action}</span>}
                                    <ArrowRight className="size-4 shrink-0 text-muted-foreground" />
                                </Link>
                                <button type="button" aria-label={t('Dismiss')} title={t('Dismiss')} data-test="dismiss-alert" className="shrink-0 rounded-r-xl px-3 py-2.5 text-muted-foreground transition-colors hover:bg-accent hover:text-foreground"
                                    onClick={() => router.post('/banners/dismiss', { id: a.id }, { preserveScroll: true, only: ['dismissedBanners'] })}>
                                    <X className="size-4" />
                                </button>
                            </div>
                        ))}
                    </div>
                )}

                {followups && <FollowupsCard attention={followups} />}

                <div className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6" data-test="kpi-row">
                    <KpiTile label={t('MRR')} value={inr(k.mrr.value)} change={k.mrr.change} spark={k.mrr.spark} hint={t('12 months')} href="/admin/revenue" />
                    <KpiTile label={t('ARR')} value={inr(k.arr.value)} change={k.arr.change} spark={k.arr.spark} />
                    <KpiTile label={t('Revenue')} value={inr(k.revenue.value)} change={k.revenue.change} spark={k.revenue.spark} hint={t(':n days', { n: range.days })} href="/admin/revenue" />
                    <KpiTile label={t('Paying workspaces')} value={nf.format(k.paying.value)} hint={t('of :n active', { n: nf.format(k.paying.hint ?? 0) })} href="/admin/subscriptions?state=active" />
                    <KpiTile label={t('Trials')} value={nf.format(k.trials.value)} hint={t(':n end in 3 days', { n: k.trials.hint ?? 0 })} href="/admin/subscriptions?state=trial" />
                    <KpiTile label={t('Churned')} value={nf.format(k.churned.value)} change={k.churned.change} inverse hint={t('plans not renewed')} href="/admin/subscriptions?state=expired" />
                    <KpiTile label={t('Connected numbers')} value={nf.format(k.numbers.value)} hint={t('of :n linked', { n: nf.format(k.numbers.hint ?? 0) })} href="/admin/numbers" />
                    <KpiTile label={t('Messages today')} value={nf.format(k.messages_today.value)} change={k.messages_today.change} hint={t(':n this month', { n: nf.format(k.messages_today.hint ?? 0) })} />
                    <KpiTile label={t('Messages')} value={nf.format(k.messages.value)} change={k.messages.change} spark={k.messages.spark} hint={t('in range')} />
                    <KpiTile label={t('Sign-ups')} value={nf.format(k.signups.value)} change={k.signups.change} spark={k.signups.spark} href="/admin/users" />
                    <KpiTile label={t('Payment proofs to review')} value={nf.format(k.proofs.value)} href="/admin/payments?status=review" testId="kpi-proofs" />
                    <KpiTile label={t('Trial → paid')} value={charts.trialConversion.rate === null ? '—' : `${charts.trialConversion.rate}%`} hint={t(':paid of :n trials', { paid: charts.trialConversion.paid, n: charts.trialConversion.trials })} />
                </div>

                <div className="grid gap-4 lg:grid-cols-3">
                    <ChartCard className="lg:col-span-2" title={t('MRR, last 12 months')} subtitle={t('Plan payments spread over the month or year they cover.')} table={{ columns: [t('Month'), 'MRR'], rows: charts.mrr.map((m) => [month(m.month), inr(m.mrr, false)]) }}>
                        <div className="h-56">
                            <ResponsiveContainer>
                                <AreaChart data={charts.mrr} margin={{ left: 0, right: 8, top: 6 }}>
                                    <defs><linearGradient id="g-mrr" x1="0" x2="0" y1="0" y2="1"><stop offset="0%" stopColor="var(--series-1)" stopOpacity={0.25} /><stop offset="100%" stopColor="var(--series-1)" stopOpacity={0} /></linearGradient></defs>
                                    <CartesianGrid vertical={false} stroke="var(--border)" />
                                    <XAxis dataKey="month" {...axis} tickFormatter={month} />
                                    <YAxis {...axis} width={60} tickFormatter={(v: number) => inr(v)} />
                                    <Tooltip {...tooltip} labelFormatter={(m) => month(m as string)} formatter={(v) => [inr(Number(v), false), 'MRR']} />
                                    <Area type="monotone" dataKey="mrr" stroke="var(--series-1)" strokeWidth={2} fill="url(#g-mrr)" activeDot={{ r: 4 }} />
                                </AreaChart>
                            </ResponsiveContainer>
                        </div>
                    </ChartCard>
                    <ChartCard title={t('Revenue by method')} legend={<Legend items={byMethod.map((m) => ({ label: methodLabel[m.key], color: m.color, value: inr(m.value) }))} />} table={{ columns: [t('Method'), t('Revenue')], rows: byMethod.map((m) => [methodLabel[m.key], inr(m.value, false)]) }}>
                        {byMethod.length === 0 ? <p className="py-10 text-center text-sm text-muted-foreground">{t('No payments in this range.')}</p> : (
                            <div className="h-44">
                                <ResponsiveContainer>
                                    <BarChart data={byMethod} layout="vertical" margin={{ left: 0, right: 12 }}>
                                        <XAxis type="number" hide />
                                        <YAxis type="category" dataKey="key" {...axis} width={90} tickFormatter={(m: string) => methodLabel[m]} />
                                        <Tooltip {...tooltip} formatter={(v) => [inr(Number(v), false), t('Revenue')]} labelFormatter={(m) => methodLabel[m as string]} />
                                        <Bar dataKey="value" radius={[0, 4, 4, 0]} barSize={14}>{byMethod.map((m) => <Cell key={m.key} fill={m.color} />)}</Bar>
                                    </BarChart>
                                </ResponsiveContainer>
                            </div>
                        )}
                    </ChartCard>
                </div>

                <div className="grid gap-4 lg:grid-cols-3">
                    <ChartCard className="lg:col-span-2" title={t('Messages per day by source')} legend={<Legend items={usedSources.map((s) => ({ label: sourceLabel[s], color: s === 'other' ? OTHER : SERIES[SOURCES.indexOf(s as (typeof SOURCES)[number])] }))} />}
                        table={{ columns: [t('Day'), ...usedSources.map((s) => sourceLabel[s])], rows: charts.messagesBySource.map((d) => [day(d.date), ...usedSources.map((s) => Number(d[s] ?? 0))]) }}>
                        <div className="h-56">
                            <ResponsiveContainer>
                                <BarChart data={charts.messagesBySource} margin={{ left: 0, right: 8, top: 6 }}>
                                    <CartesianGrid vertical={false} stroke="var(--border)" />
                                    <XAxis dataKey="date" {...axis} tickFormatter={day} minTickGap={20} />
                                    <YAxis {...axis} width={44} allowDecimals={false} />
                                    <Tooltip {...tooltip} labelFormatter={(d) => day(d as string)} />
                                    {usedSources.map((s, i) => <Bar key={s} dataKey={s} name={sourceLabel[s]} stackId="a" fill={s === 'other' ? OTHER : SERIES[SOURCES.indexOf(s as (typeof SOURCES)[number])]} stroke="var(--card)" strokeWidth={1} radius={i === usedSources.length - 1 ? [4, 4, 0, 0] : 0} />)}
                                </BarChart>
                            </ResponsiveContainer>
                        </div>
                    </ChartCard>
                    <ChartCard title={t('Plan mix')} subtitle={t('Active workspaces by plan')} legend={<Legend items={plans.map((p, i) => ({ label: p.plan, color: i < 5 ? SERIES[i] : OTHER, value: nf.format(p.workspaces) }))} />} table={{ columns: [t('Plan'), t('Workspaces')], rows: plans.map((p) => [p.plan, p.workspaces]) }}>
                        <div className="relative h-44">
                            <ResponsiveContainer>
                                <PieChart>
                                    <Pie data={plans} dataKey="workspaces" nameKey="plan" innerRadius="62%" outerRadius="92%" paddingAngle={1} stroke="var(--card)" strokeWidth={2}>
                                        {plans.map((p, i) => <Cell key={p.plan} fill={i < 5 ? SERIES[i] : OTHER} />)}
                                    </Pie>
                                    <Tooltip {...tooltip} />
                                </PieChart>
                            </ResponsiveContainer>
                            <div className="pointer-events-none absolute inset-0 grid place-content-center text-center"><span className="text-xl font-semibold tabular">{nf.format(planTotal)}</span><span className="text-[11px] text-muted-foreground">{t('workspaces')}</span></div>
                        </div>
                    </ChartCard>
                </div>

                <ChartCard title={t('Activation funnel')} subtitle={t('Workspaces created in the range: how far they got.')} table={{ columns: [t('Step'), t('Workspaces'), '%'], rows: charts.funnel.map((f) => [t(f.step), f.value, charts.funnel[0].value ? `${Math.round((f.value / charts.funnel[0].value) * 100)}%` : '—']) }}>
                    <ol className="grid gap-2 sm:grid-cols-4" data-test="funnel">
                        {charts.funnel.map((f, i) => (
                            <li key={f.step} className="grid gap-1.5">
                                <div className="flex items-baseline justify-between text-sm"><span className="font-medium">{t(f.step)}</span><span className="tabular">{nf.format(f.value)}</span></div>
                                <div className="h-2 rounded-full bg-muted"><div className="h-full rounded-full bg-[var(--series-1)]" style={{ width: `${(f.value / funnelMax) * 100}%` }} /></div>
                                <span className="text-xs text-muted-foreground">{i === 0 ? t('start') : charts.funnel[0].value ? t(':pct% of sign-ups', { pct: Math.round((f.value / charts.funnel[0].value) * 100) }) : '—'}</span>
                            </li>
                        ))}
                    </ol>
                </ChartCard>

                <Deferred data="live" fallback={<div className="grid gap-4 lg:grid-cols-3">{[0, 1, 2].map((i) => <Panel key={i} title={t('Loading…')}><PanelSkeleton /></Panel>)}</div>}>
                    {live ? <LivePanels live={live} /> : <span />}
                </Deferred>

                <Deferred data="lists" fallback={<div className="grid gap-4 lg:grid-cols-3">{[0, 1, 2].map((i) => <Panel key={i} title={t('Loading…')}><PanelSkeleton /></Panel>)}</div>}>
                    {lists ? (
                        <div className="grid gap-4 lg:grid-cols-3" data-test="admin-lists">
                            <Panel title={t('Top workspaces by messages')} href="/admin/workspaces">
                                <RankList rows={lists.topMessages} format={(v) => nf.format(v)} empty={t('No messages in this range.')} />
                            </Panel>
                            <Panel title={t('Top workspaces by revenue')} href="/admin/revenue">
                                <RankList rows={lists.topRevenue} format={(v) => inr(v)} empty={t('No payments in this range.')} />
                            </Panel>
                            <Panel title={t('Payments to review')} href="/admin/payments?status=review">
                                {lists.toReview.length === 0 ? <p className="text-sm text-muted-foreground">{t('Nothing waiting. 🎉')}</p> : (
                                    <ul className="divide-y text-sm">{lists.toReview.map((p) => <li key={p.id} className="flex items-center justify-between gap-2 py-1.5"><Link href={`/admin/payments?status=review&open=${p.id}`} className="truncate hover:underline">{p.workspace ?? '#' + p.id}</Link><span className="shrink-0 tabular">{inr(p.total, false)} <span className="text-xs uppercase text-muted-foreground">{p.method}</span></span></li>)}</ul>
                                )}
                            </Panel>
                            <Panel title={t('Trials ending in 3 days')} href="/admin/subscriptions?state=trial">
                                {lists.expiringTrials.length === 0 ? <p className="text-sm text-muted-foreground">{t('None.')}</p> : (
                                    <ul className="divide-y text-sm">{lists.expiringTrials.map((w) => <li key={w.id} className="flex items-center justify-between gap-2 py-1.5"><Link href={`/admin/workspaces/${w.id}`} className="truncate hover:underline">{w.name}</Link><span className="shrink-0 text-xs text-muted-foreground">{relativeTime(w.expires_at, locale)}</span></li>)}</ul>
                                )}
                            </Panel>
                            <Panel title={t('Latest sign-ups')} href="/admin/users">
                                <ul className="divide-y text-sm">{lists.signups.map((u) => <li key={u.id} className="flex items-center justify-between gap-2 py-1.5"><Link href={`/admin/users/${u.id}`} className="min-w-0 flex-1 truncate hover:underline">{u.name} <span className="text-xs text-muted-foreground">{u.email}</span></Link><span className="flex shrink-0 items-center gap-1.5 text-xs text-muted-foreground">{!u.verified && <Badge variant="warning">{t('unverified')}</Badge>}{relativeTime(u.created_at, locale)}</span></li>)}</ul>
                            </Panel>
                            <Panel title={t('Recent activity')} href="/admin/audit-logs" className="lg:col-span-3"><AuditList entries={lists.recentAudit} /></Panel>
                        </div>
                    ) : <span />}
                </Deferred>
            </PageBody>
        </>
    );
}

/** Compact "Needs attention · Follow-ups" card: each non-zero line opens Follow-ups with the matching filter. */
function FollowupsCard({ attention }: { attention: FollowupAttention }) {
    const { t } = useTrans();
    const lines = attentionLines(attention, t);

    return (
        <Panel title={t('Needs attention · Follow-ups')} href="/admin/followups">
            {lines.length === 0 ? (
                <p className="text-sm text-muted-foreground">{t('Nothing waiting')}</p>
            ) : (
                <ul className="flex flex-wrap gap-x-5 gap-y-1.5 text-sm" data-test="followups-attention-card">
                    {lines.map((l) => (
                        <li key={l.key}>
                            <Link href={attentionHref(l.query)} className="inline-flex items-center gap-1 hover:underline">
                                {l.text}
                                <ArrowRight className="size-3 text-muted-foreground" />
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </Panel>
    );
}

function RankList({ rows, format, empty }: { rows: Row[]; format: (v: number) => string; empty: string }) {
    if (rows.length === 0) return <p className="text-sm text-muted-foreground">{empty}</p>;
    const max = Math.max(...rows.map((r) => r.value), 1);

    return (
        <ol className="grid gap-1.5 text-sm">
            {rows.map((r) => (
                <li key={r.id} className="grid gap-0.5">
                    <span className="flex justify-between gap-2"><Link href={`/admin/workspaces/${r.id}`} className="truncate hover:underline">{r.name}</Link><span className="shrink-0 tabular">{format(r.value)}</span></span>
                    <span className="h-1 rounded-full bg-muted"><span className="block h-full rounded-full bg-[var(--series-2)]" style={{ width: `${(r.value / max) * 100}%` }} /></span>
                </li>
            ))}
        </ol>
    );
}

function Meter({ icon: Icon, label, pct, detail }: { icon: typeof Cpu; label: string; pct: number | null; detail?: string }) {
    const level = pct === null ? 'muted' : pct >= 90 ? 'danger' : pct >= 75 ? 'warning' : 'ok';

    return (
        <div className="grid gap-1">
            <div className="flex items-center gap-1.5 text-xs"><Icon className="size-3.5 text-muted-foreground" /><span className="flex-1">{label}</span><span className="tabular font-medium">{pct === null ? '—' : `${pct}%`}</span></div>
            <div className="h-1.5 rounded-full bg-muted"><div className={cn('h-full rounded-full', level === 'danger' ? 'bg-destructive' : level === 'warning' ? 'bg-warning' : 'bg-[var(--series-1)]')} style={{ width: `${pct ?? 0}%` }} /></div>
            {detail && <span className="text-[11px] text-muted-foreground">{detail}</span>}
        </div>
    );
}

function LivePanels({ live }: { live: Live }) {
    const { t, locale } = useTrans();
    const gb = (b: number | null | undefined) => (b ? `${(b / 1024 ** 3).toFixed(1)} GB` : '—');
    const s = live.server.latest;
    const status: Record<string, { label: string; variant: 'success' | 'warning' | 'danger' | 'muted' }> = {
        connected: { label: t('Connected'), variant: 'success' }, connecting: { label: t('Reconnecting'), variant: 'warning' }, qr: { label: t('Waiting for QR'), variant: 'warning' },
        pairing: { label: t('Pairing'), variant: 'warning' }, disconnected: { label: t('Disconnected'), variant: 'danger' }, logged_out: { label: t('Logged out'), variant: 'danger' },
    };

    return (
        <div className="grid gap-4 lg:grid-cols-3" data-test="admin-live">
            <Panel title={t('Numbers (engine)')} href="/admin/numbers" className="lg:col-span-2">
                <div className="flex flex-wrap gap-2 text-xs">
                    <Badge variant={live.engine?.ok ? 'success' : 'danger'}><Server className="size-3" />{live.engine?.ok ? t('Engine up') : t('Engine unreachable')}</Badge>
                    {Object.entries(live.numberCounts).map(([k, v]) => <Badge key={k} variant={status[k]?.variant ?? 'muted'}>{status[k]?.label ?? k}: {v}</Badge>)}
                    {live.engine?.memory_mb && <Badge variant="muted">{t(':n MB engine memory', { n: live.engine.memory_mb })}</Badge>}
                </div>
                <ul className="divide-y text-sm">
                    {live.numbers.map((n) => (
                        <li key={n.id} className="flex flex-wrap items-center gap-2 py-1.5">
                            <Smartphone className="size-3.5 text-muted-foreground" />
                            <span className="min-w-0 flex-1 truncate">{n.name || n.phone || '#' + n.id} <span className="text-xs text-muted-foreground">{n.workspace?.name}</span></span>
                            {n.last_error && n.status !== 'connected' && <span className="hidden max-w-48 truncate text-xs text-muted-foreground md:inline" title={n.last_error}>{n.last_error}</span>}
                            <span className="text-xs text-muted-foreground">{n.last_seen_at ? relativeTime(n.last_seen_at, locale) : '—'}</span>
                            <Badge variant={status[n.status]?.variant ?? 'muted'}>{status[n.status]?.label ?? n.status}</Badge>
                        </li>
                    ))}
                </ul>
            </Panel>
            <Panel title={t('Server & queues')} href="/admin/system">
                <div className="grid gap-3">
                    <Meter icon={Cpu} label={t('CPU')} pct={s?.cpu_pct ?? null} detail={s ? t('load :l on :n cores', { l: s.load.join(' / '), n: s.cpus }) : t('Waiting for the first sample (every minute).')} />
                    <Meter icon={MemoryStick} label={t('Memory')} pct={s?.mem_pct ?? null} detail={s?.mem_total ? t(':total total', { total: gb(s.mem_total) }) : undefined} />
                    <Meter icon={HardDrive} label={t('Disk')} pct={live.disk ? Math.round(100 - (live.disk.free / live.disk.total) * 100) : null} detail={live.disk ? t(':free free of :total', { free: gb(live.disk.free), total: gb(live.disk.total) }) : undefined} />
                    <div className="flex flex-wrap gap-1.5 text-xs">
                        <Badge variant={live.queue.horizon === 'running' ? 'success' : 'danger'}><Activity className="size-3" />{t('Queue: :s', { s: live.queue.horizon })}</Badge>
                        <Badge variant="muted">{t(':n waiting', { n: live.queue.size ?? '—' })}</Badge>
                        <Link href="/admin/system#failed-jobs"><Badge variant={live.queue.failed ? 'danger' : 'muted'}>{t(':n failed', { n: live.queue.failed ?? '—' })}</Badge></Link>
                    </div>
                    <div className="flex items-center gap-1.5 border-t pt-2 text-xs text-muted-foreground" data-test="deploy-info">
                        <GitCommit className="size-3.5" />
                        <span>{t('v:v · :commit', { v: live.deploy.version, commit: live.deploy.commit ?? '—' })}</span>
                        {live.deploy.deployed_at && <span>· {t('deployed :when', { when: relativeTime(live.deploy.deployed_at, locale) ?? '' })}</span>}
                    </div>
                </div>
                {live.remoteBackup && (
                    <div className="flex items-center gap-1.5 text-xs text-muted-foreground" data-test="remote-backup-info">
                        <CloudUpload className="size-3.5" />
                        {!live.remoteBackup.configured
                            ? t('Off-server backup: not set up')
                            : live.remoteBackup.last_success
                              ? t('Off-server backup: last success :when', { when: relativeTime(live.remoteBackup.last_success, locale) ?? '' })
                              : t('Off-server backup: no success yet')}
                    </div>
                )}
                {live.remoteBackup && (
                    <div className="flex items-center gap-1.5 text-xs text-muted-foreground" data-test="remote-backup-info">
                        <CloudUpload className="size-3.5" />
                        {!live.remoteBackup.configured ? t('Off-server backup: not set up') : live.remoteBackup.last_success ? t('Off-server backup: last success :when', { when: relativeTime(live.remoteBackup.last_success, locale) ?? '' }) : t('Off-server backup: no success yet')}
                    </div>
                )}
                <Button asChild variant="ghost" size="sm" className="w-fit"><Link href="/admin/backups">{t('Backups')}</Link></Button>
            </Panel>
        </div>
    );
}

AdminOverview.layout = { breadcrumbs: [{ title: 'Command centre', href: '/admin' }] };
