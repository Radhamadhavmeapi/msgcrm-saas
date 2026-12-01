import type { LucideIcon } from 'lucide-react';
import { ArrowDownRight, ArrowUpRight } from 'lucide-react';
import { CountUp } from '@/components/ui/motion';
import { Sparkline } from '@/components/ui/sparkline';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

/** KPI card: value (counts up), % change vs previous period, sparkline. */
export function StatCard({
    label,
    value,
    format,
    suffix,
    sub,
    change,
    trend,
    icon: Icon,
    tone = 'brand',
}: {
    label: string;
    value: number | null;
    format?: (n: number) => string;
    suffix?: string;
    sub?: string;
    change?: number | null;
    trend?: number[];
    icon: LucideIcon;
    tone?: 'brand' | 'ai';
}) {
    const { t } = useTrans();
    const up = (change ?? 0) >= 0;

    return (
        <div className="group relative flex h-full flex-col gap-2 overflow-hidden rounded-2xl border bg-card/80 p-4 shadow-soft backdrop-blur-sm hover-lift sm:p-5">
            <div className="flex items-start justify-between gap-2">
                <p className="text-xs text-muted-foreground sm:text-sm">{label}</p>
                <div className={cn('flex size-7 shrink-0 items-center justify-center rounded-xl sm:size-8', tone === 'ai' ? 'bg-[color-mix(in_oklab,var(--ai-from)_14%,transparent)] text-ai' : 'bg-[color-mix(in_oklab,var(--primary)_12%,transparent)] text-brand')}>
                    <Icon className="size-4" />
                </div>
            </div>
            <div className="flex items-end justify-between gap-3">
                <p className="text-2xl leading-none font-semibold tracking-tight sm:text-[28px]">
                    {value === null ? <span className="text-muted-foreground">—</span> : <CountUp value={value} format={format} />}
                    {value !== null && suffix && <span className="ml-0.5 text-lg text-muted-foreground">{suffix}</span>}
                </p>
                {trend && <Sparkline data={trend} tone={tone} className="hidden h-8 w-20 shrink-0 opacity-90 sm:block" />}
            </div>
            <p className="flex flex-wrap items-center gap-1 text-xs">
                {change === null || change === undefined ? (
                    <span className="text-muted-foreground">{sub ?? t('No previous data')}</span>
                ) : (
                    <>
                        <span className={cn('inline-flex items-center font-medium tabular', up ? 'text-success' : 'text-destructive-foreground')}>
                            {up ? <ArrowUpRight className="size-3.5" /> : <ArrowDownRight className="size-3.5" />}
                            {Math.abs(change)}%
                        </span>
                        <span className="text-muted-foreground">{t('vs previous 14 days')}</span>
                    </>
                )}
            </p>
        </div>
    );
}
