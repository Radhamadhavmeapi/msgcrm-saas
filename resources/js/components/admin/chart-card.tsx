import { Table2 } from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

/** Fixed-order categorical series colours (validated light + dark); gray = Other. */
export const SERIES = ['var(--series-1)', 'var(--series-2)', 'var(--series-3)', 'var(--series-4)', 'var(--series-5)'];
export const OTHER = 'var(--series-other)';

export const axis = { stroke: 'var(--muted-foreground)', fontSize: 11, tickLine: false, axisLine: false } as const;
export const tooltip = { contentStyle: { background: 'var(--popover)', border: '1px solid var(--border)', borderRadius: 12, fontSize: 12, color: 'var(--popover-foreground)' }, cursor: { fill: 'color-mix(in oklab, var(--muted) 50%, transparent)' } };

/** Legend with swatch + text (text in text colour, never the series colour). */
export function Legend({ items }: { items: { label: string; color: string; value?: string }[] }) {
    return (
        <ul className="flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
            {items.map((i) => (
                <li key={i.label} className="flex items-center gap-1.5">
                    <span className="size-2.5 rounded-sm" style={{ background: i.color }} aria-hidden />
                    <span className="text-foreground">{i.label}</span>
                    {i.value && <span className="tabular">{i.value}</span>}
                </li>
            ))}
        </ul>
    );
}

/** Chart frame: title, optional legend and a "Table" toggle so every chart has a data table view. */
export function ChartCard({ title, subtitle, legend, table, children, className, actions }: { title: string; subtitle?: ReactNode; legend?: ReactNode; table?: { columns: string[]; rows: (string | number)[][] }; children: ReactNode; className?: string; actions?: ReactNode }) {
    const { t } = useTrans();
    const [asTable, setAsTable] = useState(false);

    return (
        <section className={cn('grid min-w-0 content-start gap-3 rounded-2xl border bg-card/80 p-4 shadow-soft', className)}>
            <div className="flex flex-wrap items-start gap-2">
                <div className="grid flex-1 gap-0.5">
                    <h2 className="text-sm font-semibold">{title}</h2>
                    {subtitle && <p className="text-xs text-muted-foreground">{subtitle}</p>}
                </div>
                {actions}
                {table && (
                    <Button size="sm" variant="ghost" className="h-7 px-2 text-xs" aria-pressed={asTable} onClick={() => setAsTable((v) => !v)}>
                        <Table2 className="size-3.5" />{asTable ? t('Chart') : t('Table')}
                    </Button>
                )}
            </div>
            {legend}
            {asTable && table ? (
                <div className="max-h-72 overflow-auto rounded-lg border">
                    <table className="w-full text-xs">
                        <thead className="sticky top-0 bg-surface-2"><tr>{table.columns.map((c) => <th key={c} className="px-2 py-1.5 text-left font-medium text-muted-foreground">{c}</th>)}</tr></thead>
                        <tbody className="tabular">{table.rows.map((r, i) => <tr key={i} className="border-t">{r.map((v, j) => <td key={j} className="px-2 py-1">{v}</td>)}</tr>)}</tbody>
                    </table>
                </div>
            ) : (
                children
            )}
        </section>
    );
}
