import type { ReactNode } from 'react';
import { useState } from 'react';
import { cn } from '@/lib/utils';

export type KanbanColumn<T> = { id: string; title: string; items: T[]; tone?: string };

/**
 * Kanban board with native drag & drop (and keyboard: focus a card, press 1-9 to move it to that
 * column). onMove(itemId, toColumnId) persists the change. On phones the columns are swipeable
 * (one column per screen, snapping). `cardClassName` adds classes per card (e.g. a stale edge).
 */
function Kanban<T extends { id: number }>({ columns, renderCard, onMove, label, cardClassName }: { columns: KanbanColumn<T>[]; renderCard: (item: T) => ReactNode; onMove: (id: number, to: string) => void; label: string; cardClassName?: (item: T) => string | undefined }) {
    const [over, setOver] = useState<string | null>(null);

    return (
        <div className="-mx-1 flex snap-x snap-mandatory gap-4 overflow-x-auto px-1 pb-2 md:snap-none" role="list" aria-label={label} data-test="kanban">
            {columns.map((col) => (
                <section
                    key={col.id}
                    role="listitem"
                    aria-label={col.title}
                    onDragOver={(e) => {
                        e.preventDefault();
                        setOver(col.id);
                    }}
                    onDragLeave={() => setOver(null)}
                    onDrop={(e) => {
                        e.preventDefault();
                        setOver(null);
                        const id = Number(e.dataTransfer.getData('text/plain'));

                        if (id) {
                            onMove(id, col.id);
                        }
                    }}
                    className={cn('flex w-[85vw] max-w-80 shrink-0 snap-start flex-col gap-2 rounded-2xl border bg-surface/60 p-3 transition-colors sm:w-72', over === col.id && 'border-[color-mix(in_oklab,var(--primary)_50%,transparent)] bg-[color-mix(in_oklab,var(--primary)_6%,transparent)]')}
                >
                    <header className="flex items-center justify-between px-1 text-sm font-medium">
                        <span className="flex items-center gap-2">
                            <span className="size-2 rounded-full" style={{ background: col.tone ?? 'var(--primary)' }} />
                            {col.title}
                        </span>
                        <span className="text-xs text-muted-foreground tabular">{col.items.length}</span>
                    </header>
                    <div className="grid min-h-16 gap-2">
                        {col.items.map((item) => (
                            <div
                                key={item.id}
                                draggable
                                tabIndex={0}
                                onDragStart={(e) => e.dataTransfer.setData('text/plain', String(item.id))}
                                onKeyDown={(e) => {
                                    const n = Number(e.key);

                                    if (n >= 1 && n <= columns.length && columns[n - 1].id !== col.id) {
                                        onMove(item.id, columns[n - 1].id);
                                    }
                                }}
                                className={cn('group relative min-w-0 cursor-grab rounded-xl border bg-card p-3 shadow-soft active:cursor-grabbing', cardClassName?.(item))}
                            >
                                {renderCard(item)}
                            </div>
                        ))}
                    </div>
                </section>
            ))}
        </div>
    );
}

export { Kanban };
