import { Head, Link, router } from '@inertiajs/react';
import { ShieldAlert } from 'lucide-react';
import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { Card360 } from '@/components/admin/panels-360';
import { ChartCard, Legend, SERIES, axis, tooltip } from '@/components/admin/chart-card';
import { KpiTile } from '@/components/admin/kpi-tile';
import { relativeTime } from '@/components/numbers/number-card';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/hooks/use-trans';
import { formatDateTime } from '@/lib/time';
import { cn } from '@/lib/utils';

type Ban = { ip: string; jail: string; reason: string; banned_at: string; expires_at: string | null; country: string | null; network: string | null };
type Notice = { id: number; kind: string; title: string; detail: string | null; ip: string | null; country: string | null; created_at: string; reviewed: boolean };
type Props = {
    range: '24h' | '7d';
    status: 'quiet' | 'attack' | 'attention';
    threshold: number;
    blocked10m: number;
    incident: { started_at: string; peak: number; total: number } | null;
    incidents: { started_at: string; ended_at: string | null; peak: number }[];
    metrics: Record<string, string>;
    totals: Record<string, number>;
    series: (Record<string, number> & { hour: string })[];
    bans: { count: number; blocklist: number; rows: Ban[]; exportedAt: string | null };
    topCountries: { name: string; count: number }[];
    topNetworks: { name: string; count: number }[];
    notices: Notice[];
    suspended: { id: number; name: string; email: string; at: string | null }[];
    suspicious: { id: number; name: string; email: string; created_at: string; why: string }[];
    adminLogins: { id: number; user_id: number; name: string; ip: string; device: string | null; country: string | null; success: boolean; created_at: string }[];
};

// Stacked per hour: what was tried against sign-in, sign-up, reset and the API.
const CHART = ['login_failed', 'reset_request', 'signup_attempt', 'turnstile_failed', 'api_refused', 'nginx_blocked'] as const;

const STATUS = {
    quiet: { label: 'Quiet', variant: 'success' },
    attack: { label: 'Under attack (blocked)', variant: 'warning' },
    attention: { label: 'Needs attention', variant: 'danger' },
} as const;

export default function Security(p: Props) {
    const { t, locale } = useTrans();
    const hourLabel = (iso: string) => new Date(iso).toLocaleString(locale === 'hi' ? 'hi-IN' : 'en-IN', p.range === '7d' ? { day: 'numeric', month: 'short', hour: 'numeric' } : { hour: 'numeric', minute: '2-digit' });
    const s = STATUS[p.status];
    const stale = !p.bans.exportedAt || Date.now() - new Date(p.bans.exportedAt).getTime() > 5 * 60_000;
    const open = p.notices.filter((n) => !n.reviewed);

    return (
        <>
            <Head title={t('Security')} />
            <PageBody>
                <PageHeader
                    icon={ShieldAlert}
                    tone="rose"
                    title={t('Security')}
                    description={t('Sign-in, sign-up, reset and API attempts, firewall bans, and what needs you.')}
                    actions={
                        <div className="flex items-center gap-2">
                            {(['24h', '7d'] as const).map((r) => (
                                <Button key={r} asChild size="sm" variant={p.range === r ? 'default' : 'outline'}>
                                    <Link href={`/admin/security?range=${r}`} preserveScroll>{r === '24h' ? t('Last 24 h') : t('Last 7 days')}</Link>
                                </Button>
                            ))}
                        </div>
                    }
                />

                <section className={cn('flex flex-wrap items-center gap-3 rounded-2xl border p-4 text-sm', p.status === 'attention' ? 'border-destructive/40 bg-destructive/10' : p.status === 'attack' ? 'border-[color-mix(in_oklab,var(--warning)_40%,transparent)] bg-[color-mix(in_oklab,var(--warning)_12%,transparent)]' : 'bg-card/80')} data-test="security-status">
                    <Badge variant={s.variant}>{t(s.label)}</Badge>
                    <span className="flex-1">
                        {p.status === 'attention' && t(':count security notice(s) to review below.', { count: open.length })}
                        {p.status === 'attack' && (p.incident
                            ? t('Since :since: :total attempts blocked (peak :peak in 10 min). Everything was refused.', { since: formatDateTime(p.incident.started_at), total: p.incident.total.toLocaleString(), peak: p.incident.peak })
                            : t(':n attempts blocked in the last 10 minutes.', { n: p.blocked10m }))}
                        {p.status === 'quiet' && t(':n blocked in the last 10 minutes (alert above :threshold).', { n: p.blocked10m, threshold: p.threshold })}
                    </span>
                    {stale && <span className="text-xs text-muted-foreground">{t('Firewall data is not fresh (exporter last ran :when).', { when: relativeTime(p.bans.exportedAt, locale) ?? t('never') })}</span>}
                </section>

                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <KpiTile label={t('Sign-ins')} value={p.totals.login_ok.toLocaleString()} hint={t(':n failed, :l locked out', { n: p.totals.login_failed, l: p.totals.lockout })} />
                    <KpiTile label={t('Password-reset requests')} value={p.totals.reset_request.toLocaleString()} hint={t(':n refused', { n: p.totals.reset_blocked })} />
                    <KpiTile label={t('Sign-ups')} value={p.totals.signup_ok.toLocaleString()} hint={t(':a attempts, :b refused', { a: p.totals.signup_attempt, b: p.totals.signup_blocked })} />
                    <KpiTile label={t('Turnstile failures')} value={p.totals.turnstile_failed.toLocaleString()} />
                    <KpiTile label={t('API calls refused')} value={p.totals.api_refused.toLocaleString()} hint={t('401 and 403')} />
                    <KpiTile label={t('Blocklisted IP hits')} value={p.totals.nginx_blocked.toLocaleString()} hint={t('refused by nginx')} />
                    <KpiTile label={t('Banned IPs now')} value={p.bans.count.toLocaleString()} hint={t(':n new in this period, :b on the permanent blocklist', { n: p.totals.ip_banned, b: p.bans.blocklist })} />
                    <KpiTile label={t('Attacks')} value={p.incidents.filter((i) => !i.ended_at || new Date(i.ended_at) > new Date(Date.now() - (p.range === '7d' ? 7 * 864e5 : 864e5))).length} hint={t('over :n blocked in 10 min', { n: p.threshold })} />
                </div>

                <ChartCard
                    title={t('Attempts per hour')}
                    legend={<Legend items={CHART.map((m, i) => ({ label: t(p.metrics[m]), color: SERIES[i % SERIES.length] }))} />}
                    table={{ columns: [t('Hour'), ...CHART.map((m) => t(p.metrics[m])), t('Sign-ins')], rows: p.series.map((r) => [hourLabel(r.hour), ...CHART.map((m) => r[m]), r.login_ok]) }}
                >
                    <div className="h-64">
                        <ResponsiveContainer>
                            <BarChart data={p.series} margin={{ left: 0, right: 8, top: 6 }}>
                                <CartesianGrid vertical={false} stroke="var(--border)" />
                                <XAxis dataKey="hour" {...axis} tickFormatter={hourLabel} minTickGap={24} />
                                <YAxis {...axis} width={40} allowDecimals={false} />
                                <Tooltip {...tooltip} labelFormatter={(h) => formatDateTime(h as string)} formatter={(v, name) => [Number(v).toLocaleString(), t(p.metrics[name as string] ?? String(name))]} />
                                {CHART.map((m, i) => <Bar key={m} dataKey={m} stackId="a" fill={SERIES[i % SERIES.length]} maxBarSize={28} />)}
                            </BarChart>
                        </ResponsiveContainer>
                    </div>
                </ChartCard>

                <Card360
                    title={t('Needs attention')}
                    action={open.length > 0 && <Button size="sm" variant="outline" onClick={() => router.post('/admin/security/notices/review', {}, { preserveScroll: true })}>{t('Mark all reviewed')}</Button>}
                >
                    {p.notices.length === 0 ? <p className="text-sm text-muted-foreground">{t('Nothing yet. Admin sign-ins from a new device or country, sign-ins to suspended accounts, new admins, API keys on new accounts and admin email changes show up here.')}</p> : (
                        <ul className="divide-y text-sm" data-test="security-notices">
                            {p.notices.map((n) => (
                                <li key={n.id} className={cn('flex flex-wrap items-start gap-2 py-2', n.reviewed && 'opacity-60')}>
                                    <div className="min-w-0 flex-1">
                                        <div className="font-medium">{n.title}</div>
                                        <div className="break-words text-muted-foreground">{n.detail}{n.ip && ` · ${n.ip}`}{n.country && ` (${n.country})`}</div>
                                    </div>
                                    <span className="text-xs text-muted-foreground" title={formatDateTime(n.created_at)}>{relativeTime(n.created_at, locale)}</span>
                                    {!n.reviewed && <Button size="sm" variant="ghost" onClick={() => router.post(`/admin/security/notices/${n.id}/review`, {}, { preserveScroll: true })}>{t('Reviewed')}</Button>}
                                </li>
                            ))}
                        </ul>
                    )}
                </Card360>

                <div className="grid gap-4 lg:grid-cols-3">
                    <Card360 title={t('Banned IPs (:n)', { n: p.bans.count })} className="lg:col-span-2">
                        <div className="max-h-96 overflow-auto">
                            <table className="w-full text-left text-sm">
                                <thead className="sticky top-0 bg-card text-xs text-muted-foreground">
                                    <tr><th className="py-1 pr-2">{t('IP')}</th><th className="pr-2">{t('Country / network')}</th><th className="pr-2">{t('Reason')}</th><th>{t('Expires')}</th></tr>
                                </thead>
                                <tbody className="divide-y">
                                    {p.bans.rows.map((b) => (
                                        <tr key={b.ip + b.jail}>
                                            <td className="py-1 pr-2 font-mono text-xs">{b.ip}</td>
                                            <td className="pr-2 text-xs">{b.country ?? '—'} <span className="text-muted-foreground">{b.network}</span></td>
                                            <td className="pr-2 text-xs">{t(b.reason)}</td>
                                            <td className="text-xs" title={b.expires_at ? formatDateTime(b.expires_at) : ''}>{b.expires_at ? formatDateTime(b.expires_at) : t('never')}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                            {p.bans.count > p.bans.rows.length && <p className="pt-2 text-xs text-muted-foreground">{t('Showing the newest :n.', { n: p.bans.rows.length })}</p>}
                        </div>
                    </Card360>
                    <div className="grid content-start gap-4">
                        <TopList title={t('Top countries')} rows={p.topCountries} />
                        <TopList title={t('Top networks')} rows={p.topNetworks} />
                    </div>
                </div>

                <div className="grid gap-4 lg:grid-cols-2">
                    <Card360 title={t('Suspended and suspicious accounts')}>
                        <ul className="divide-y text-sm">
                            {p.suspended.map((u) => <li key={`s${u.id}`} className="flex gap-2 py-1.5"><Link href={`/admin/users/${u.id}`} className="min-w-0 flex-1 truncate hover:underline">{u.name} · {u.email}</Link><Badge variant="danger">{t('suspended')}</Badge></li>)}
                            {p.suspicious.map((u) => <li key={`q${u.id}`} className="flex gap-2 py-1.5"><Link href={`/admin/users/${u.id}`} className="min-w-0 flex-1 truncate hover:underline">{u.name} · {u.email}</Link><Badge variant="warning">{t(u.why)}</Badge></li>)}
                            {p.suspended.length + p.suspicious.length === 0 && <li className="py-1.5 text-muted-foreground">{t('None.')}</li>}
                        </ul>
                    </Card360>
                    <Card360 title={t('Admin sign-ins')}>
                        <ul className="divide-y text-sm" data-test="admin-logins">
                            {p.adminLogins.map((l) => (
                                <li key={l.id} className="flex flex-wrap gap-2 py-1.5">
                                    <span className="min-w-0 flex-1 truncate">{l.name} · {l.device ?? '—'} · {l.country ?? '—'} · <span className="font-mono text-xs">{l.ip}</span></span>
                                    {!l.success && <Badge variant="danger">{t('failed')}</Badge>}
                                    <span className="text-xs text-muted-foreground" title={formatDateTime(l.created_at)}>{relativeTime(l.created_at, locale)}</span>
                                </li>
                            ))}
                            {p.adminLogins.length === 0 && <li className="py-1.5 text-muted-foreground">{t('None in this period.')}</li>}
                        </ul>
                    </Card360>
                </div>
            </PageBody>
        </>
    );
}

function TopList({ title, rows }: { title: string; rows: { name: string; count: number }[] }) {
    const { t } = useTrans();
    const max = Math.max(1, ...rows.map((r) => r.count));
    return (
        <Card360 title={title}>
            {rows.length === 0 ? <p className="text-sm text-muted-foreground">{t('None.')}</p> : (
                <ul className="grid gap-1.5 text-sm">
                    {rows.map((r) => (
                        <li key={r.name} className="grid gap-0.5">
                            <div className="flex justify-between gap-2"><span className="truncate">{r.name}</span><span className="tabular-nums text-muted-foreground">{r.count}</span></div>
                            <div className="h-1.5 rounded-full bg-muted"><div className="h-full rounded-full bg-[var(--series-1)]" style={{ width: `${(r.count / max) * 100}%` }} /></div>
                        </li>
                    ))}
                </ul>
            )}
        </Card360>
    );
}

Security.layout = { breadcrumbs: [{ title: 'Security', href: '/admin/security' }] };
