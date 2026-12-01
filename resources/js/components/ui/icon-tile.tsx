import type { LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';

export type TileTone = 'emerald' | 'violet' | 'sky' | 'amber' | 'rose' | 'teal' | 'indigo';

/** Coloured icon tile used for module headers, stat cards and menus. */
function IconTile({ icon: Icon, tone = 'emerald', size = 'md', className }: { icon: LucideIcon; tone?: TileTone; size?: 'sm' | 'md' | 'lg'; className?: string }) {
    const box = size === 'lg' ? 'size-12 rounded-2xl' : size === 'sm' ? 'size-7 rounded-lg' : 'size-10 rounded-xl';
    const ico = size === 'lg' ? 'size-6' : size === 'sm' ? 'size-3.5' : 'size-5';

    return (
        <span
            className={cn('relative inline-flex shrink-0 items-center justify-center', box, className)}
            style={{
                background: `linear-gradient(135deg, color-mix(in oklab, var(--tile-${tone}) 26%, transparent), color-mix(in oklab, var(--tile-${tone}) 10%, transparent))`,
                color: `color-mix(in oklab, var(--tile-${tone}) 85%, var(--foreground))`,
                boxShadow: `inset 0 0 0 1px color-mix(in oklab, var(--tile-${tone}) 30%, transparent)`,
            }}
        >
            <Icon className={ico} />
        </span>
    );
}

export { IconTile };
