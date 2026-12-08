import { Head, router } from '@inertiajs/react';
import { ChartNoAxesCombined, Download, FileDown } from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { Bar, BarChart, CartesianGrid, Line, LineChart, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { EmptyState } from '@/components/empty-state';
import { PageBody, PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

type Row = Record<string, string | number | null>;
type Props = {
    range: { from: string; to: string };
    summary: { sent: number; received: number; delivered: number; read: number; failed: number; delivery_rate: number | null; read_rate: number | null; reply_rate: number | null; new_contacts: number; avg_response_seconds: number };
    daily: { date: string; sent: number; received: number }[];
    byNumber: Row[];
    bySource: { source: string; count: number }[];
    campaigns: Row[];
    agents: Row[];
    flows: Row[];
    keywords: Row[];
    words: { word: string; count: number }[];
    growth: { date: string; new: number; opted_out: number; total: number }[];
};

const axis = { stroke: 'var(--muted-foreground)', fontSize: 11, tickLine: false, axisLine: false } as const;
const tip = { contentStyle: { background: 'var(--popover)', border: '1px solid var(--border)', borderRadius: 12, fontSize: 12, color: 'var(--popover-foreground)' }, cursor: { stroke: 'var(--border)', fill: 'color-mix(in oklab, var(--muted) 50%, transparent)' } };

function Section({ title, csv, range, children, empty }: { title: string; csv?: string; range: Props['range']; children: ReactNode; empty?: boolean }) {
    const { t } = useTrans();

    return (
        <section className="grid gap-3 rounded-2xl border bg-card/80 p-5 shadow-soft">
            <div className="flex items-center justify-between gap-2">
                <h2 className="font-semibold">{title}</h2>
                {csv && !empty && (
                    <Button asChild size="sm" variant="ghost">
                        <a href={`/reports/export/${csv}?from=${range.from}&to=${range.to}`}>
                            <Download className="size-3.5" />
                            CSV
                        </a>
                    </Button>
                )}
            </div>
            {empty ? <p className="py-6 text-center text-sm text-muted-foreground">{t('No data in this period.')}</p> : children}
        </section>
    );
}

function Table({ rows, cols }: { rows: Row[]; cols: [string, string, ((v: Row[string]) => string)?][] }) {
    return (
        <div className="overflow-x-auto">
            <table className="w-full text-sm">
                <thead className="text-xs text-muted-foreground">
                    <tr>
                        {cols.map(([k, label], i) => (
                            <th key={k} className={cn('pb-2 font-medium', i ? 'text-right' : 'text-left')}>
                                {label}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {rows.map((r, n) => (
                        <tr key={n} className="border-t">
                            {cols.map(([k, , fmt], i) => (
                                <td key={k} className={cn('py-1.5', i ? 'text-right tabular' : 'max-w-64 truncate')}>
                                    {fmt ? fmt(r[k]) : (r[k] ?? '—')}
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

function Legend({ items }: { items: [string, string][] }) {
    return (
        <div className="flex flex-wrap gap-4 text-xs text-muted-foreground">
            {items.map(([label, color]) => (
                <span key={label} className="inline-flex items-center gap-1.5">
                    <span className="size-2.5 rounded-full" style={{ background: color }} />
                    {label}
                </span>
            ))}
        </div>
    );
}

export default function Reports(p: Props) {
    const { t, locale } = useTrans();
    const [from, setFrom] = useState(p.range.from);
    const [to, setTo] = useState(p.range.to);
    const nf = new Intl.NumberFormat(locale === 'hi' ? 'hi-IN' : 'en-IN');
    const pct = (v: Row[string]) => (v === null || v === undefined ? '—' : `${v}%`);
    const dur = (v: Row[string]) => {
        const s = Number(v ?? 0);
        return s ? (s < 60 ? `${s}s` : s < 3600 ? `${Math.round(s / 60)}m` : `${(s / 3600).toFixed(1)}h`) : '—';
    };
    const short = (d: string) => new Date(d).toLocaleDateString(locale === 'hi' ? 'hi-IN' : 'en-IN', { day: 'numeric', month: 'short' });
    const go = (f: string, tt: string) => router.get('/reports', { from: f, to: tt }, { preserveScroll: true });
    const preset = (days: number) => {
        const end = new Date();
        const start = new Date(Date.now() - (days - 1) * 86400000);
        const iso = (d: Date) => d.toISOString().slice(0, 10);
        setFrom(iso(start));
        setTo(iso(end));
        go(iso(start), iso(end));
    };
    const s = p.summary;
    const noMessages = p.daily.every((d) => !d.sent && !d.received);

    return (
        <>
            <Head title={t('Reports')} />
            <PageBody>
                <PageHeader
                    icon={ChartNoAxesCombined}
                    tone="sky"
                    title={t('Reports')}
                    description={t('How your messaging is doing: delivery, replies, campaigns, team and chatbots.')}
                    actions={
                        <Button asChild variant="outline">
                            <a href={`/reports/export/pdf?from=${p.range.from}&to=${p.range.to}`}>
                                <FileDown />
                                {t('Download PDF')}
                            </a>
                        </Button>
                    }
                />
                <div className="flex flex-wrap items-center gap-2" role="group" aria-label={t('Date range')}>
                    {[7, 30, 90].map((d) => (
                        <Button key={d} size="sm" variant="outline" onClick={() => preset(d)}>
                            {t('Last :n days', { n: d })}
                        </Button>
                    ))}
                    <Input type="date" value={from} max={to} onChange={(e) => setFrom(e.target.value)} className="h-8 w-40" aria-label={t('From')} />
                    <span className="text-muted-foreground">–</span>
                    <Input type="date" value={to} min={from} onChange={(e) => setTo(e.target.value)} className="h-8 w-40" aria-label={t('To')} />
                    <Button size="sm" variant="gradient" onClick={() => go(from, to)}>
                        {t('Apply')}
                    </Button>
                </div>

                <div className="grid grid-cols-2 gap-3 md:grid-cols-4 xl:grid-cols-7">
                    {[
                        [t('Sent'), nf.format(s.sent)],
                        [t('Received'), nf.format(s.received)],
                        [t('Delivery rate'), pct(s.delivery_rate)],
                        [t('Read rate'), pct(s.read_rate)],
                        [t('Reply rate'), pct(s.reply_rate)],
                        [t('New contacts'), nf.format(s.new_contacts)],
                        [t('Avg first response'), dur(s.avg_response_seconds)],
                    ].map(([label, value]) => (
                        <div key={label} className="rounded-2xl border bg-card/80 p-4 shadow-soft">
                            <p className="text-xs text-muted-foreground">{label}</p>
                            <p className="mt-1 text-xl font-semibold tabular">{value}</p>
                        </div>
                    ))}
                </div>

                {noMessages && p.growth.every((g) => !g.new) ? (
                    <EmptyState icon={ChartNoAxesCombined} title={t('Nothing to report yet')} description={t('Send a few messages or run a campaign, then come back to see the numbers.')} />
                ) : (
                    <>
                        <Section title={t('Messages per day')} csv="daily" range={p.range} empty={noMessages}>
                            <Legend items={[[t('Sent'), 'var(--viz-1)'], [t('Received'), 'var(--viz-2)']]} />
                            <div className="h-64">
                                <ResponsiveContainer width="100%" height="100%">
                                    <LineChart data={p.daily} margin={{ left: -12, right: 8, top: 8 }}>
                                        <CartesianGrid vertical={false} stroke="var(--border)" strokeOpacity={0.6} />
                                        <XAxis dataKey="date" tickFormatter={short} {...axis} minTickGap={24} />
                                        <YAxis allowDecimals={false} {...axis} width={44} />
                                        <Tooltip {...tip} labelFormatter={(d) => short(String(d))} />
                                        <Line type="monotone" dataKey="sent" name={t('Sent')} stroke="var(--viz-1)" strokeWidth={2} dot={false} activeDot={{ r: 4, strokeWidth: 2, stroke: 'var(--card)' }} />
                                        <Line type="monotone" dataKey="received" name={t('Received')} stroke="var(--viz-2)" strokeWidth={2} dot={false} activeDot={{ r: 4, strokeWidth: 2, stroke: 'var(--card)' }} />
                                    </LineChart>
                                </ResponsiveContainer>
                            </div>
                        </Section>

                        <div className="grid gap-4 lg:grid-cols-2">
                            <Section title={t('By number')} csv="byNumber" range={p.range} empty={!p.byNumber.length}>
                                <Table rows={p.byNumber} cols={[['number', t('Number')], ['sent', t('Sent')], ['received', t('Received')], ['replied', t('Replied')], ['avg_first_response_seconds', t('First response'), dur], ['open', t('Open')], ['closed', t('Closed')], ['campaign_sent', t('Campaign sent')], ['campaign_read', t('Campaign read')], ['failed', t('Failed')]]} />
                            </Section>
                            <Section title={t('Sent by source')} csv="bySource" range={p.range} empty={!p.bySource.length}>
                                <div style={{ height: Math.max(120, p.bySource.length * 34) }}>
                                    <ResponsiveContainer width="100%" height="100%">
                                        <BarChart data={p.bySource} layout="vertical" margin={{ left: 8, right: 24 }} barCategoryGap={6}>
                                            <XAxis type="number" hide allowDecimals={false} />
                                            <YAxis type="category" dataKey="source" {...axis} width={96} />
                                            <Tooltip {...tip} />
                                            <Bar dataKey="count" name={t('Messages')} fill="var(--viz-1)" radius={[0, 4, 4, 0]} maxBarSize={18} label={{ position: 'right', fill: 'var(--muted-foreground)', fontSize: 11 }} />
                                        </BarChart>
                                    </ResponsiveContainer>
                                </div>
                            </Section>
                        </div>

                        <Section title={t('Campaign comparison')} csv="campaigns" range={p.range} empty={!p.campaigns.length}>
                            <Table rows={p.campaigns} cols={[['name', t('Campaign')], ['sent', t('Sent')], ['delivery_rate', t('Delivered'), pct], ['read_rate', t('Read'), pct], ['reply_rate', t('Replied'), pct], ['failed', t('Failed')]]} />
                        </Section>

                        <div className="grid gap-4 lg:grid-cols-2">
                            <Section title={t('Team performance')} csv="agents" range={p.range} empty={!p.agents.length}>
                                <Table rows={p.agents} cols={[['agent', t('Agent')], ['replies', t('Replies')], ['received', t('Received')], ['chats', t('Chats')], ['avg_first_response_seconds', t('First response'), dur], ['avg_response_seconds', t('Avg response'), dur], ['open', t('Open')], ['closed', t('Closed')], ['resolved', t('Resolved')]]} />
                            </Section>
                            <Section title={t('Chatbot flows')} csv="flows" range={p.range} empty={!p.flows.length}>
                                <Table rows={p.flows} cols={[['flow', t('Flow')], ['started', t('Started')], ['completed', t('Completed')], ['handoff', t('Handed off')], ['completion_rate', t('Completion'), pct]]} />
                            </Section>
                        </div>

                        <div className="grid gap-4 lg:grid-cols-2">
                            <Section title={t('Top words in incoming messages')} csv="words" range={p.range} empty={!p.words.length}>
                                <ul className="flex flex-wrap gap-2">
                                    {p.words.map((w) => (
                                        <li key={w.word} className="rounded-full border px-3 py-1 text-sm">
                                            {w.word} <span className="text-xs text-muted-foreground tabular">{w.count}</span>
                                        </li>
                                    ))}
                                </ul>
                            </Section>
                            <Section title={t('Keyword rules (all time)')} csv="keywords" range={p.range} empty={!p.keywords.length}>
                                <Table rows={p.keywords} cols={[['rule', t('Rule')], ['keywords', t('Keywords')], ['hits', t('Hits')]]} />
                            </Section>
                        </div>

                        <Section title={t('Contact growth')} csv="growth" range={p.range}>
                            <Legend items={[[t('New contacts'), 'var(--viz-1)'], [t('Opted out'), 'var(--viz-3)']]} />
                            <div className="h-56">
                                <ResponsiveContainer width="100%" height="100%">
                                    <BarChart data={p.growth} margin={{ left: -12, right: 8, top: 8 }} barGap={2}>
                                        <CartesianGrid vertical={false} stroke="var(--border)" strokeOpacity={0.6} />
                                        <XAxis dataKey="date" tickFormatter={short} {...axis} minTickGap={24} />
                                        <YAxis allowDecimals={false} {...axis} width={44} />
                                        <Tooltip {...tip} labelFormatter={(d) => short(String(d))} />
                                        <Bar dataKey="new" name={t('New contacts')} fill="var(--viz-1)" radius={[4, 4, 0, 0]} maxBarSize={14} />
                                        <Bar dataKey="opted_out" name={t('Opted out')} fill="var(--viz-3)" radius={[4, 4, 0, 0]} maxBarSize={14} />
                                    </BarChart>
                                </ResponsiveContainer>
                            </div>
                            <p className="text-xs text-muted-foreground">{t('Total contacts at the end of the period: :n', { n: nf.format(p.growth.at(-1)?.total ?? 0) })}</p>
                        </Section>
                    </>
                )}
            </PageBody>
        </>
    );
}

Reports.layout = { breadcrumbs: [{ title: 'Reports', href: '/reports' }] };
