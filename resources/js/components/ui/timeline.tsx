import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import type { TileTone } from '@/components/ui/icon-tile';
import { IconTile } from '@/components/ui/icon-tile';

export type TimelineItem = { id: string | number; icon: LucideIcon; tone?: TileTone; title: ReactNode; body?: ReactNode; time?: ReactNode };

/** Vertical activity timeline (contact history, audit trails). */
function Timeline({ items }: { items: TimelineItem[] }) {
    return (
        <ol className="relative grid gap-5 before:absolute before:top-2 before:bottom-2 before:left-[13px] before:w-px before:bg-border">
            {items.map((it) => (
                <li key={it.id} className="relative flex gap-3">
                    <IconTile icon={it.icon} tone={it.tone} size="sm" className="z-10 bg-card" />
                    <div className="grid min-w-0 flex-1 gap-0.5">
                        <div className="flex items-baseline justify-between gap-2">
                            <span className="text-sm font-medium">{it.title}</span>
                            {it.time && <span className="shrink-0 text-xs text-muted-foreground">{it.time}</span>}
                        </div>
                        {it.body && <div className="text-sm break-words text-muted-foreground">{it.body}</div>}
                    </div>
                </li>
            ))}
        </ol>
    );
}

export { Timeline };
