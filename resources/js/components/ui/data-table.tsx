import { AnimatePresence, motion } from 'motion/react';
import * as React from 'react';
import { Checkbox } from '@/components/ui/checkbox';
import { cn } from '@/lib/utils';

export type Column<T> = {
    key: string;
    header: React.ReactNode;
    cell: (row: T) => React.ReactNode;
    className?: string;
};

/**
 * Table with sticky header, optional row selection and a bulk-action bar.
 * `bulkActions` receives the selected ids and a clear() callback.
 */
function DataTable<T extends { id: number }>({
    rows,
    columns,
    selectable = false,
    bulkActions,
    empty,
    label,
    selectLabel = 'Select row',
    selectAllLabel = 'Select all',
    selectedLabel = (n: number) => `${n} selected`,
    className,
}: {
    rows: T[];
    columns: Column<T>[];
    selectable?: boolean;
    bulkActions?: (ids: number[], clear: () => void) => React.ReactNode;
    empty?: React.ReactNode;
    label: string;
    selectLabel?: string;
    selectAllLabel?: string;
    selectedLabel?: (n: number) => string;
    className?: string;
}) {
    const [selected, setSelected] = React.useState<Set<number>>(new Set());
    const ids = rows.map((r) => r.id);
    const allSelected = ids.length > 0 && ids.every((id) => selected.has(id));
    const someSelected = !allSelected && ids.some((id) => selected.has(id));

    React.useEffect(() => {
        // Drop selections that are no longer on the page (after filter/pagination).
        setSelected((prev) => new Set([...prev].filter((id) => ids.includes(id))));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [ids.join(',')]);

    const toggle = (id: number) =>
        setSelected((prev) => {
            const next = new Set(prev);
            next.has(id) ? next.delete(id) : next.add(id);

            return next;
        });

    if (rows.length === 0 && empty) {
        return <>{empty}</>;
    }

    return (
        <div className={cn('relative overflow-hidden rounded-2xl border bg-card/70 shadow-soft backdrop-blur-sm', className)}>
            <div className="max-h-[70vh] overflow-auto">
                <table className="w-full caption-bottom text-sm" aria-label={label}>
                    <thead className="sticky top-0 z-10 bg-surface-2/95 backdrop-blur">
                        <tr className="border-b">
                            {selectable && (
                                <th className="w-10 px-3">
                                    <Checkbox
                                        checked={allSelected ? true : someSelected ? 'indeterminate' : false}
                                        onCheckedChange={(v) => setSelected(v ? new Set(ids) : new Set())}
                                        aria-label={selectAllLabel}
                                    />
                                </th>
                            )}
                            {columns.map((c) => (
                                <th key={c.key} scope="col" className={cn('h-10 px-3 text-left align-middle text-xs font-medium whitespace-nowrap text-muted-foreground', c.className)}>
                                    {c.header}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((row) => (
                            <tr
                                key={row.id}
                                data-state={selected.has(row.id) ? 'selected' : undefined}
                                className="border-b transition-colors last:border-0 hover:bg-accent/60 data-[state=selected]:bg-[color-mix(in_oklab,var(--primary)_8%,transparent)]"
                            >
                                {selectable && (
                                    <td className="w-10 px-3">
                                        <Checkbox checked={selected.has(row.id)} onCheckedChange={() => toggle(row.id)} aria-label={selectLabel} />
                                    </td>
                                )}
                                {columns.map((c) => (
                                    <td key={c.key} className={cn('px-3 py-3 align-middle', c.className)}>
                                        {c.cell(row)}
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <AnimatePresence>
                {selectable && selected.size > 0 && bulkActions && (
                    <motion.div
                        initial={{ y: 40, opacity: 0 }}
                        animate={{ y: 0, opacity: 1 }}
                        exit={{ y: 40, opacity: 0 }}
                        transition={{ duration: 0.18 }}
                        className="sticky bottom-0 flex flex-wrap items-center gap-2 border-t bg-popover/95 px-3 py-2 backdrop-blur"
                        role="region"
                        aria-label={selectedLabel(selected.size)}
                    >
                        <span className="mr-auto text-sm font-medium tabular">{selectedLabel(selected.size)}</span>
                        {bulkActions([...selected], () => setSelected(new Set()))}
                    </motion.div>
                )}
            </AnimatePresence>
        </div>
    );
}

export { DataTable };
