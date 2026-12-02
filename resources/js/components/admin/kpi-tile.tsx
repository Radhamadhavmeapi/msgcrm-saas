import { ArrowDownRight, ArrowUpRight, Minus } from 'lucide-react';
import type { ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import { Sparkline } from '@/components/ui/sparkline';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

/**
 * A KPI: value, change vs the previous period (arrow + % + words, never colour alone) and an
 * optional sparkline. `inverse` when going up is bad (churn).
 */
export function KpiTile({ label, value, change, spark, hint, inverse = false, href, testId }: { label: string; value: ReactNode; change?: number | null; spark?: number[]; hint?: ReactNode; inverse?: boolean; href?: string; testId?: string }) {
    const { t } = useTrans();
    const good = change == null || change === 0 ? null : inverse ? change < 0 : change > 0;
    const body = (
        <>
            <span className="text-xs font-medium text-muted-foreground">{label}</span>
            <span className="text-2xl font-semibold tracking-tight tabular">{value}</span>
            <span className="flex min-h-5 items-center gap-2 text-xs">
                {change != null && (
                    <span className={cn('inline-flex items-center gap-0.5 font-medium', good === null ? 'text-muted-foreground' : good ? 'text-success' : 'text-destructive-foreground')} title={t('vs previous period')}>
                        {change > 0 ? <ArrowUpRight className="size-3.5" /> : change < 0 ? <ArrowDownRight className="size-3.5" /> : <Minus className="size-3.5" />}
                        {change > 0 ? '+' : ''}{change}%
                    </span>
                )}
                {hint && <span className="truncate text-muted-foreground">{hint}</span>}
            </span>
            {spark && spark.length > 1 && <Sparkline data={spark} className="mt-1 h-8 w-full" />}
        </>
    );
    const cls = 'grid content-start gap-1 rounded-2xl border bg-card/80 p-4 shadow-soft';

    return href ? <Link href={href} className={cn(cls, 'transition hover:border-[color-mix(in_oklab,var(--primary)_40%,transparent)]')} data-test={testId}>{body}</Link> : <div className={cls} data-test={testId}>{body}</div>;
}
