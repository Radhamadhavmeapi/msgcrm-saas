import { Head } from '@inertiajs/react';
import { LineChart, TicketPercent } from 'lucide-react';
import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { ChartCard, axis, tooltip } from '@/components/admin/chart-card';
import { DateRange } from '@/components/admin/date-range';
import { KpiTile } from '@/components/admin/kpi-tile';
import { money } from '@/components/crm/types';
import { ExportMenu } from '@/components/export-menu';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { useTrans } from '@/hooks/use-trans';

type Group = { label: string; revenue: number; payments: number; collected_by_reseller?: boolean };
type Gst = { month: string; invoices: number; b2b_invoices: number; b2c_invoices: number; taxable_value: number; cgst: number; sgst: number; igst: number; total_tax: number; invoice_total: number };
type Props = {
    range: { from: string; to: string };
    totals: { revenue: number; tax: number; payments: number; discounts: number };
    byMonth: { month: string; revenue: number; tax: number; payments: number }[];
    byPlan: Group[]; byReseller: Group[]; byMethod: Record<string, number>; gst: Gst[];
    coupons: { id: number; code: string; type: string; value: string; used: number; max_uses: number | null; is_active: boolean; revenue: number; discount: number; reseller: boolean }[];
};

function GroupTable({ rows, total, label }: { rows: Group[]; total: number; label: string }) {
    const { t } = useTrans();

    return (
        <table className="w-full text-sm">
            <thead className="text-xs text-muted-foreground"><tr className="border-b"><th className="py-1.5 text-left font-medium">{label}</th><th className="py-1.5 text-right font-medium">{t('Payments')}</th><th className="py-1.5 text-right font-medium">{t('Revenue')}</th><th className="w-28 py-1.5 text-right font-medium">%</th></tr></thead>
            <tbody>
                {rows.map((r) => (
                    <tr key={r.label + String(r.collected_by_reseller)} className="border-b last:border-0">
                        <td className="py-1.5">{t(r.label)}{r.collected_by_reseller && <Badge variant="reseller" className="ml-2">{t('collected by reseller')}</Badge>}</td>
                        <td className="py-1.5 text-right tabular">{r.payments}</td>
                        <td className="py-1.5 text-right tabular">{money(r.revenue)}</td>
                        <td className="py-1.5 text-right"><span className="inline-flex w-full items-center justify-end gap-2"><span className="h-1.5 w-14 rounded-full bg-muted"><span className="block h-full rounded-full bg-[var(--series-1)]" style={{ width: `${total ? (r.revenue / total) * 100 : 0}%` }} /></span><span className="w-10 tabular text-xs text-muted-foreground">{total ? Math.round((r.revenue / total) * 100) : 0}%</span></span></td>
                    </tr>
                ))}
                {rows.length === 0 && <tr><td colSpan={4} className="py-4 text-center text-muted-foreground">{t('No payments in this range.')}</td></tr>}
            </tbody>
        </table>
    );
}

export default function Revenue(p: Props) {
    const { t, locale } = useTrans();
    const month = (m: string) => new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { month: 'short', year: '2-digit' }).format(new Date(`${m}-01`));
    const q = `from=${p.range.from}&to=${p.range.to}`;
    const methods = Object.entries(p.byMethod).map(([label, revenue]) => ({ label: label.toUpperCase(), revenue, payments: 0 }));

    return (
        <>
            <Head title={t('Revenue')} />
            <PageBody>
                <PageHeader icon={LineChart} tone="teal" title={t('Revenue')} description={t('Cash collected (approved payments; wallet-paid purchases are not counted twice).')} actions={<DateRange from={p.range.from} to={p.range.to} />} />
                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <KpiTile label={t('Revenue')} value={money(p.totals.revenue)} />
                    <KpiTile label={t('GST collected')} value={money(p.totals.tax)} />
                    <KpiTile label={t('Payments')} value={p.totals.payments} />
                    <KpiTile label={t('Discounts given')} value={money(p.totals.discounts)} />
                </div>
                <ChartCard title={t('Revenue by month')} table={{ columns: [t('Month'), t('Revenue'), t('GST'), t('Payments')], rows: p.byMonth.map((m) => [month(m.month), money(m.revenue), money(m.tax), m.payments]) }}>
                    <div className="h-56">
                        <ResponsiveContainer>
                            <BarChart data={p.byMonth} margin={{ left: 0, right: 8, top: 6 }}>
                                <CartesianGrid vertical={false} stroke="var(--border)" />
                                <XAxis dataKey="month" {...axis} tickFormatter={month} />
                                <YAxis {...axis} width={64} tickFormatter={(v: number) => money(v, 'INR', true)} />
                                <Tooltip {...tooltip} labelFormatter={(m) => month(m as string)} formatter={(v) => [money(Number(v)), t('Revenue')]} />
                                <Bar dataKey="revenue" fill="var(--series-1)" radius={[4, 4, 0, 0]} maxBarSize={36} />
                            </BarChart>
                        </ResponsiveContainer>
                    </div>
                </ChartCard>
                <div className="grid gap-4 lg:grid-cols-3">
                    <ChartCard title={t('By plan')}><GroupTable rows={p.byPlan} total={p.totals.revenue} label={t('Plan')} /></ChartCard>
                    <ChartCard title={t('By reseller')}><GroupTable rows={p.byReseller} total={p.totals.revenue} label={t('Reseller')} /></ChartCard>
                    <ChartCard title={t('By method')}><GroupTable rows={methods} total={p.totals.revenue} label={t('Method')} /></ChartCard>
                </div>
                <ChartCard title={t('GST summary for filing')} subtitle={t('Invoices issued by the platform (reseller-issued invoices are their own filing).')} actions={
                    <div className="flex gap-1.5">
                        <ExportMenu size="sm" href={`/admin/revenue/export/gst_summary?${q}`} label="GST summary" testId="export-gst" />
                        <ExportMenu size="sm" href={`/admin/revenue/export/invoice_register?${q}`} label="Invoice register" testId="export-register" />
                    </div>
                }>
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[46rem] text-sm" data-test="gst-table">
                            <thead className="text-xs text-muted-foreground"><tr className="border-b">{[t('Month'), t('Invoices'), 'B2B', 'B2C', t('Taxable value'), 'CGST', 'SGST', 'IGST', t('Total tax'), t('Invoice total')].map((h, i) => <th key={h} className={`py-1.5 font-medium ${i === 0 ? 'text-left' : 'text-right'}`}>{h}</th>)}</tr></thead>
                            <tbody className="tabular">
                                {p.gst.map((g) => (
                                    <tr key={g.month} className="border-b last:border-0">
                                        <td className="py-1.5">{month(g.month)}</td><td className="py-1.5 text-right">{g.invoices}</td><td className="py-1.5 text-right">{g.b2b_invoices}</td><td className="py-1.5 text-right">{g.b2c_invoices}</td>
                                        <td className="py-1.5 text-right">{money(g.taxable_value)}</td><td className="py-1.5 text-right">{money(g.cgst)}</td><td className="py-1.5 text-right">{money(g.sgst)}</td><td className="py-1.5 text-right">{money(g.igst)}</td>
                                        <td className="py-1.5 text-right font-medium">{money(g.total_tax)}</td><td className="py-1.5 text-right">{money(g.invoice_total)}</td>
                                    </tr>
                                ))}
                                {p.gst.length === 0 && <tr><td colSpan={10} className="py-4 text-center text-muted-foreground">{t('No invoices in this range.')}</td></tr>}
                            </tbody>
                        </table>
                    </div>
                </ChartCard>
                <ChartCard title={t('Coupons')} actions={<TicketPercent className="size-4 text-muted-foreground" />}>
                    <table className="w-full text-sm" data-test="coupon-analytics">
                        <thead className="text-xs text-muted-foreground"><tr className="border-b"><th className="py-1.5 text-left font-medium">{t('Code')}</th><th className="py-1.5 text-right font-medium">{t('Uses')}</th><th className="py-1.5 text-right font-medium">{t('Revenue')}</th><th className="py-1.5 text-right font-medium">{t('Discount given')}</th><th className="py-1.5 text-right font-medium">{t('Status')}</th></tr></thead>
                        <tbody>
                            {p.coupons.map((c) => (
                                <tr key={c.id} className="border-b last:border-0">
                                    <td className="py-1.5 font-mono">{c.code} <span className="font-sans text-xs text-muted-foreground">{c.type === 'percent' ? `${Number(c.value)}%` : money(Number(c.value))}{c.reseller && ` · ${t('reseller')}`}</span></td>
                                    <td className="py-1.5 text-right tabular">{c.used}{c.max_uses ? ` / ${c.max_uses}` : ''}</td>
                                    <td className="py-1.5 text-right tabular">{money(c.revenue)}</td>
                                    <td className="py-1.5 text-right tabular">{money(c.discount)}</td>
                                    <td className="py-1.5 text-right"><Badge variant={c.is_active ? 'success' : 'muted'}>{c.is_active ? t('Active') : t('Off')}</Badge></td>
                                </tr>
                            ))}
                            {p.coupons.length === 0 && <tr><td colSpan={5} className="py-4 text-center text-muted-foreground">{t('No coupons yet.')}</td></tr>}
                        </tbody>
                    </table>
                </ChartCard>
            </PageBody>
        </>
    );
}

Revenue.layout = { breadcrumbs: [{ title: 'Revenue', href: '/admin/revenue' }] };
