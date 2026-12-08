import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import type { TileTone } from '@/components/ui/icon-tile';
import { IconTile } from '@/components/ui/icon-tile';
import { cn } from '@/lib/utils';

export type HeaderStat = { label: string; value: ReactNode; hint?: ReactNode };

/**
 * Page header: optional module icon tile, title, description, primary/secondary actions and a
 * stats strip, over a soft dot-grid + glow backdrop.
 */
export function PageHeader({
    title,
    description,
    actions,
    eyebrow,
    gradient = false,
    icon,
    tone = 'emerald',
    stats,
}: {
    title: ReactNode;
    description?: ReactNode;
    actions?: ReactNode;
    eyebrow?: ReactNode;
    gradient?: boolean;
    icon?: LucideIcon;
    tone?: TileTone;
    stats?: HeaderStat[];
}) {
    return (
        <div className="relative isolate">
            <div aria-hidden className="pointer-events-none absolute -inset-x-6 -top-8 -bottom-4 -z-10 overflow-hidden">
                <div className="absolute inset-0 bg-dots mask-radial opacity-70" />
                <div className="absolute -top-24 left-1/4 size-72 rounded-full blur-3xl" style={{ background: `var(--tile-${tone})`, opacity: 'calc(var(--orb-opacity) * 0.25)' }} />
            </div>
            <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                <div className="flex items-start gap-4">
                    {icon && <IconTile icon={icon} tone={tone} size="lg" className="hidden sm:inline-flex" />}
                    <div className="space-y-1.5">
                        {eyebrow && <div className="text-xs font-medium tracking-wide text-muted-foreground uppercase">{eyebrow}</div>}
                        <h1 className={cn('text-2xl font-semibold tracking-tight sm:text-[28px]', gradient && 'text-gradient')}>{title}</h1>
                        {description && <p className="max-w-2xl text-sm text-muted-foreground">{description}</p>}
                    </div>
                </div>
                {actions && <div className="flex shrink-0 flex-wrap gap-2">{actions}</div>}
            </div>
            {stats && stats.length > 0 && (
                <dl className={cn('mt-5 grid grid-cols-2 gap-px overflow-hidden rounded-2xl border bg-border', stats.length === 1 ? 'grid-cols-1' : stats.length === 2 ? 'sm:grid-cols-2' : stats.length === 3 ? 'grid-cols-3' : 'sm:grid-cols-4')}>
                    {stats.map((s) => (
                        <div key={s.label} className="min-w-0 bg-card/85 px-4 py-3 backdrop-blur-sm">
                            <dt className="text-xs text-muted-foreground max-sm:leading-snug sm:truncate">{s.label}</dt>
                            <dd className="mt-0.5 text-xl font-semibold tabular max-sm:text-base max-sm:leading-snug max-sm:break-words sm:truncate" title={typeof s.value === 'string' ? s.value : undefined}>{s.value}</dd>
                            {s.hint && <dd className="truncate text-[11px] text-muted-foreground">{s.hint}</dd>}
                        </div>
                    ))}
                </dl>
            )}
        </div>
    );
}

export function PageBody({ children, className }: { children: ReactNode; className?: string }) {
    return <div className={cn('mx-auto flex w-full max-w-7xl flex-1 flex-col gap-6 p-4 md:p-6 lg:p-8', className)}>{children}</div>;
}
