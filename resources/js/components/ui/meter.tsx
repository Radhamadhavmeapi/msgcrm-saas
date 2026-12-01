import { cn } from '@/lib/utils';

/** Usage bar. limit null = unlimited. */
function Meter({ label, used, limit, unlimitedLabel = 'Unlimited', className }: { label: string; used: number; limit: number | null; unlimitedLabel?: string; className?: string }) {
    const pct = limit ? Math.min(1, used / limit) : 0;
    const tone = pct >= 0.9 ? 'bg-destructive' : pct >= 0.75 ? 'bg-warning' : 'bg-brand-gradient';

    return (
        <div className={cn('grid gap-1.5', className)}>
            <div className="flex items-center justify-between text-xs">
                <span className="text-muted-foreground">{label}</span>
                <span className="font-medium tabular">
                    {used.toLocaleString()} / {limit === null ? unlimitedLabel : limit.toLocaleString()}
                </span>
            </div>
            <div
                className="h-1.5 overflow-hidden rounded-full bg-muted"
                role="progressbar"
                aria-label={label}
                aria-valuenow={used}
                aria-valuemin={0}
                aria-valuemax={limit ?? undefined}
            >
                <div className={cn('h-full rounded-full transition-[width] duration-700', tone)} style={{ width: `${limit ? Math.max(pct * 100, used > 0 ? 3 : 0) : 0}%` }} />
            </div>
        </div>
    );
}

export { Meter };
