import { Head, router } from '@inertiajs/react';
import { BarChart3 } from 'lucide-react';
import { Bar, BarChart, CartesianGrid, Legend, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { PipelineNav } from '@/components/crm/pipeline-nav';
import type { PipelineShared } from '@/components/crm/types';
import { money, SOURCE_LABELS } from '@/components/crm/types';
import { PageBody, PageHeader } from '@/components/page-header';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/hooks/use-trans';

type Group = { key: string | number | null; label: string | null; deals: number; won: number; lost: number; open_value: number; won_value: number; win_rate: number | null };
type Props = PipelineShared & {
    range: { from: string; to: string };
    kpis: { open_value: number; weighted: number; won_value: number; win_rate: number | null; avg_deal: number | null; cycle_days: number | null; won: number; lost: number; open: number };
    byStage: { stage: string; color: string; type: string; count: number; value: number; weighted: number }[];
    forecast: { month: string; expected: number; weighted: number; won: number }[];
    byOwner: Group[];
    bySource: Group[];
    lostReasons: { reason: string | null; c: number }[];
};

const axis = { stroke: 'var(--muted-foreground)', fontSize: 11, tickLine: false, axisLine: false } as const;
const tip = { contentStyle: { background: 'var(--popover)', border: '1px solid var(--border)', borderRadius: 12, fontSize: 12, color: 'var(--popover-foreground)' }, cursor: { fill: 'color-mix(in oklab, var(--muted) 50%, transparent)' } };

export default function PipelineReports(p: Props) {
    const { t, locale } = useTrans();
    const go = (patch: Record<string, string>) => router.get('/pipeline/reports', { pipeline: p.pipeline.id, ...p.range, ...patch }, { preserveState: true, replace: true });
    const month = (m: string) => new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { month: 'short', year: '2-digit' }).format(new Date(`${m}-01`));
    const compact = (v: number) => money(v, p.currency, true);
    const table = (title: string, rows: Group[], labelFor: (g: Group) => string) => (
        <section className="grid min-w-0 gap-3 rounded-2xl border bg-card/80 p-4 shadow-soft">
            <h2 className="text-sm font-semibold">{title}</h2>
            <div className="overflow-x-auto">
                <table className="w-full min-w-[30rem] text-sm">
                    <thead className="text-xs text-muted-foreground">
                        <tr>
                            <th className="py-1 text-left font-medium">{t('Name')}</th>
                            <th className="py-1 text-right font-medium">{t('Deals')}</th>
                            <th className="py-1 text-right font-medium">{t('Open value')}</th>
                            <th className="py-1 text-right font-medium">{t('Won value')}</th>
                            <th className="py-1 text-right font-medium">{t('Win rate')}</th>
                        </tr>
                    </thead>
                    <tbody className="tabular">
                        {rows.map((g, i) => (
                            <tr key={i} className="border-t">
                                <td className="max-w-48 truncate py-1.5">{labelFor(g)}</td>
                                <td className="py-1.5 text-right">{g.deals}</td>
                                <td className="py-1.5 text-right">{compact(g.open_value)}</td>
                                <td className="py-1.5 text-right">{compact(g.won_value)}</td>
                                <td className="py-1.5 text-right">{g.win_rate === null ? '—' : `${g.win_rate}%`}</td>
                            </tr>
                        ))}
                        {rows.length === 0 && (
                            <tr>
                                <td colSpan={5} className="py-3 text-center text-muted-foreground">{t('No deals in this period.')}</td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>
        </section>
    );

    return (
        <>
            <Head title={t('Sales reports')} />
            <PageBody>
                <PageHeader
                    icon={BarChart3}
                    tone="violet"
                    title={t('Sales reports')}
                    description={p.pipeline.name}
                    stats={[
                        { label: t('Open pipeline'), value: compact(p.kpis.open_value), hint: t('weighted :v', { v: compact(p.kpis.weighted) }) },
                        { label: t('Won in period'), value: compact(p.kpis.won_value), hint: t(':n deals', { n: p.kpis.won }) },
                        { label: t('Win rate'), value: p.kpis.win_rate === null ? '—' : `${p.kpis.win_rate}%`, hint: t(':won won · :lost lost', { won: p.kpis.won, lost: p.kpis.lost }) },
                        { label: t('Average deal · cycle'), value: p.kpis.avg_deal === null ? '—' : compact(p.kpis.avg_deal), hint: p.kpis.cycle_days === null ? undefined : t(':d days to win', { d: p.kpis.cycle_days }) },
                    ]}
                />
                <div className="flex flex-wrap items-center gap-3">
                    <PipelineNav current="reports" pipelines={p.pipelines} pipelineId={p.pipeline.id} />
                    <div className="ml-auto flex items-center gap-1 text-xs text-muted-foreground">
                        {t('Closed between')}
                        <Input type="date" className="h-9 w-36" value={p.range.from} onChange={(e) => e.target.value && go({ from: e.target.value })} aria-label={t('From')} />
                        –
                        <Input type="date" className="h-9 w-36" value={p.range.to} onChange={(e) => e.target.value && go({ to: e.target.value })} aria-label={t('To')} />
                    </div>
                </div>
                <div className="grid gap-4 lg:grid-cols-2">
                    <section className="grid gap-3 rounded-2xl border bg-card/80 p-4 shadow-soft">
                        <h2 className="text-sm font-semibold">{t('Pipeline value by stage')}</h2>
                        <div className="h-64">
                            <ResponsiveContainer>
                                <BarChart data={p.byStage} margin={{ left: 8, right: 8 }}>
                                    <CartesianGrid vertical={false} stroke="var(--border)" />
                                    <XAxis dataKey="stage" {...axis} interval={0} tick={{ fontSize: 10 }} />
                                    <YAxis {...axis} tickFormatter={compact} width={64} />
                                    <Tooltip {...tip} formatter={(v) => money(Number(v), p.currency)} />
                                    <Legend wrapperStyle={{ fontSize: 12 }} />
                                    <Bar dataKey="value" name={t('Value')} fill="var(--tile-indigo)" radius={[6, 6, 0, 0]} />
                                    <Bar dataKey="weighted" name={t('Weighted')} fill="var(--tile-emerald)" radius={[6, 6, 0, 0]} />
                                </BarChart>
                            </ResponsiveContainer>
                        </div>
                    </section>
                    <section className="grid gap-3 rounded-2xl border bg-card/80 p-4 shadow-soft">
                        <h2 className="text-sm font-semibold">{t('Forecast by month')}</h2>
                        <div className="h-64">
                            <ResponsiveContainer>
                                <BarChart data={p.forecast} margin={{ left: 8, right: 8 }}>
                                    <CartesianGrid vertical={false} stroke="var(--border)" />
                                    <XAxis dataKey="month" {...axis} tickFormatter={month} />
                                    <YAxis {...axis} tickFormatter={compact} width={64} />
                                    <Tooltip {...tip} labelFormatter={(m) => month(String(m))} formatter={(v) => money(Number(v), p.currency)} />
                                    <Legend wrapperStyle={{ fontSize: 12 }} />
                                    <Bar dataKey="won" name={t('Won')} stackId="a" fill="var(--tile-emerald)" />
                                    <Bar dataKey="weighted" name={t('Expected (weighted)')} stackId="a" fill="var(--tile-sky)" radius={[6, 6, 0, 0]} />
                                </BarChart>
                            </ResponsiveContainer>
                        </div>
                        <p className="text-xs text-muted-foreground">{t('Open deals by expected close month, weighted by probability; won deals by the month they closed.')}</p>
                    </section>
                    {table(t('By owner'), p.byOwner, (g) => g.label ?? t('No owner'))}
                    {table(t('By source'), p.bySource, (g) => (g.label ? t(SOURCE_LABELS[g.label] ?? g.label) : t('Unknown')))}
                    <section className="grid gap-2 rounded-2xl border bg-card/80 p-4 shadow-soft">
                        <h2 className="text-sm font-semibold">{t('Why deals were lost')}</h2>
                        {p.lostReasons.length === 0 && <p className="text-sm text-muted-foreground">{t('No lost deals in this period.')}</p>}
                        {p.lostReasons.map((r) => {
                            const max = Math.max(...p.lostReasons.map((x) => x.c));

                            return (
                                <div key={r.reason ?? '-'} className="grid gap-1 text-sm">
                                    <div className="flex justify-between gap-2"><span className="truncate">{r.reason ?? t('No reason given')}</span><span className="tabular text-muted-foreground">{r.c}</span></div>
                                    <div className="h-1.5 rounded-full bg-muted"><div className="h-full rounded-full bg-[var(--tile-rose)]" style={{ width: `${(r.c / max) * 100}%` }} /></div>
                                </div>
                            );
                        })}
                    </section>
                </div>
            </PageBody>
        </>
    );
}

PipelineReports.layout = { breadcrumbs: [{ title: 'Pipeline', href: '/pipeline' }, { title: 'Sales reports', href: '/pipeline/reports' }] };
