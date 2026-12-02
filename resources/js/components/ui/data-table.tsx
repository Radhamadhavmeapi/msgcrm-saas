import { router } from '@inertiajs/react';
import { ArrowDown, ArrowUp, ArrowUpDown, Bookmark, Columns3, Download, Trash2 } from 'lucide-react';
import { AnimatePresence, motion } from 'motion/react';
import * as React from 'react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';

export type Column<T> = {
    key: string;
    header: React.ReactNode;
    cell: (row: T) => React.ReactNode;
    className?: string;
    /** Sortable header. Client-side sort uses `value`; server-side when the table has `onSort`. */
    sortable?: boolean;
    /** Plain value for sorting and CSV export. */
    value?: (row: T) => string | number | null | undefined;
    /** Can be hidden with the column picker (default true, except the first column). */
    hideable?: boolean;
    /** Header text for the column picker / CSV when `header` is not a string. */
    label?: string;
};

export type Sort = { key: string; dir: 'asc' | 'desc' };

type Labels = { columns: string; views: string; saveView: string; viewName: string; noViews: string; export: string };

const defaultLabels: Labels = { columns: 'Columns', views: 'Saved views', saveView: 'Save current view', viewName: 'Name this view', noViews: 'No saved views yet', export: 'Export CSV' };

function readStore<T>(key: string, fallback: T): T {
    try {
        const raw = localStorage.getItem(key);

        return raw ? (JSON.parse(raw) as T) : fallback;
    } catch {
        return fallback;
    }
}

function writeStore(key: string, value: unknown): void {
    try {
        localStorage.setItem(key, JSON.stringify(value));
    } catch {
        /* storage unavailable */
    }
}

function toCsv<T>(rows: T[], columns: Column<T>[]): string {
    const esc = (v: unknown) => {
        let s = v === null || v === undefined ? '' : String(v);

        // Defuse spreadsheet formula injection.
        if (/^[=+\-@\t\r]/.test(s)) {
            s = `'${s}`;
        }

        return /[",\n]/.test(s) ? `"${s.replace(/"/g, '""')}"` : s;
    };
    const cols = columns.filter((c) => c.value);

    return [cols.map((c) => esc(c.label ?? (typeof c.header === 'string' ? c.header : c.key))).join(','), ...rows.map((r) => cols.map((c) => esc(c.value!(r))).join(','))].join('\n');
}

/**
 * Table with sticky header, sorting, column picker, saved views, CSV export, row selection and a
 * bulk-action bar. Column visibility and saved views are remembered per browser (`id`).
 */
function DataTable<T extends { id: number }>({
    id,
    rows,
    columns,
    selectable = false,
    bulkActions,
    empty,
    label,
    selectLabel = 'Select row',
    selectAllLabel = 'Select all',
    selectedLabel = (n: number) => `${n} selected`,
    sort,
    onSort,
    exportName,
    labels: labelOverrides,
    toolbar = true,
    className,
    dense = false,
    onRowOpen,
    toolbarExtra,
}: {
    id?: string;
    rows: T[];
    columns: Column<T>[];
    selectable?: boolean;
    bulkActions?: (ids: number[], clear: () => void) => React.ReactNode;
    empty?: React.ReactNode;
    label: string;
    selectLabel?: string;
    selectAllLabel?: string;
    selectedLabel?: (n: number) => string;
    sort?: Sort | null;
    onSort?: (sort: Sort) => void;
    exportName?: string;
    labels?: Partial<Labels>;
    toolbar?: boolean;
    className?: string;
    /** Compact rows for admin lists. */
    dense?: boolean;
    /** Enter / double-click on a row (keyboard: J/K or ↑/↓ to move, Enter to open, X to select). */
    onRowOpen?: (row: T) => void;
    /** Extra controls on the left of the toolbar (filters). */
    toolbarExtra?: React.ReactNode;
}) {
    const labels = { ...defaultLabels, ...labelOverrides };
    const [selected, setSelected] = React.useState<Set<number>>(new Set());
    const [localSort, setLocalSort] = React.useState<Sort | null>(null);
    const [hidden, setHidden] = React.useState<string[]>(() => (id ? readStore(`dt:${id}:hidden`, []) : []));
    const [views, setViews] = React.useState<{ name: string; query: string }[]>(() => (id ? readStore(`dt:${id}:views`, []) : []));
    const activeSort = onSort ? (sort ?? null) : localSort;
    const [cursor, setCursor] = React.useState(-1);
    const bodyRef = React.useRef<HTMLTableSectionElement>(null);

    const visible = columns.filter((c) => !hidden.includes(c.key));
    const sorted = React.useMemo(() => {
        if (onSort || !localSort) {
            return rows;
        }

        const col = columns.find((c) => c.key === localSort.key);

        if (!col?.value) {
            return rows;
        }

        return [...rows].sort((a, b) => {
            const x = col.value!(a) ?? '';
            const y = col.value!(b) ?? '';
            const r = typeof x === 'number' && typeof y === 'number' ? x - y : String(x).localeCompare(String(y), undefined, { numeric: true });

            return localSort.dir === 'asc' ? r : -r;
        });
    }, [rows, columns, localSort, onSort]);

    const ids = rows.map((r) => r.id);
    const allSelected = ids.length > 0 && ids.every((i) => selected.has(i));
    const someSelected = !allSelected && ids.some((i) => selected.has(i));

    React.useEffect(() => {
        setSelected((prev) => new Set([...prev].filter((i) => ids.includes(i))));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [ids.join(',')]);

    const toggleSort = (key: string) => {
        const next: Sort = activeSort?.key === key && activeSort.dir === 'asc' ? { key, dir: 'desc' } : { key, dir: 'asc' };
        onSort ? onSort(next) : setLocalSort(next);
    };

    const toggleColumn = (key: string) => {
        const next = hidden.includes(key) ? hidden.filter((k) => k !== key) : [...hidden, key];
        setHidden(next);

        if (id) {
            writeStore(`dt:${id}:hidden`, next);
        }
    };

    const saveView = () => {
        const name = window.prompt(labels.viewName)?.trim();

        if (!name || !id) {
            return;
        }

        const next = [...views.filter((v) => v.name !== name), { name, query: window.location.search }];
        setViews(next);
        writeStore(`dt:${id}:views`, next);
    };

    const removeView = (name: string) => {
        const next = views.filter((v) => v.name !== name);
        setViews(next);

        if (id) {
            writeStore(`dt:${id}:views`, next);
        }
    };

    const exportCsv = () => {
        const blob = new Blob(['﻿' + toCsv(sorted, visible)], { type: 'text/csv;charset=utf-8' });
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = `${exportName ?? id ?? 'export'}-${new Date().toISOString().slice(0, 10)}.csv`;
        a.click();
        URL.revokeObjectURL(a.href);
    };

    const onKeyDown = (e: React.KeyboardEvent) => {
        if ((e.target as HTMLElement).closest('input, textarea, select, button, a, [role=menuitem]') && e.target !== e.currentTarget) return;
        const k = e.key.toLowerCase();
        if (k === 'j' || k === 'arrowdown') {
            e.preventDefault();
            setCursor((c) => Math.min(sorted.length - 1, c + 1));
        } else if (k === 'k' || k === 'arrowup') {
            e.preventDefault();
            setCursor((c) => Math.max(0, c - 1));
        } else if (k === 'enter' && cursor >= 0 && onRowOpen) {
            e.preventDefault();
            onRowOpen(sorted[cursor]);
        } else if (k === 'x' && cursor >= 0 && selectable) {
            e.preventDefault();
            toggle(sorted[cursor].id);
        }
    };

    React.useEffect(() => {
        if (cursor >= 0) bodyRef.current?.querySelectorAll('tr')[cursor]?.scrollIntoView({ block: 'nearest' });
    }, [cursor]);

    const toggle = (rowId: number) =>
        setSelected((prev) => {
            const next = new Set(prev);
            next.has(rowId) ? next.delete(rowId) : next.add(rowId);

            return next;
        });

    if (rows.length === 0 && empty) {
        return <>{empty}</>;
    }

    const hideable = columns.filter((c, i) => (c.hideable ?? i > 0) && (c.label || typeof c.header === 'string'));

    return (
        <div className={cn('grid gap-2', className)}>
            {toolbar && (id || exportName || toolbarExtra) && (
                <div className="flex flex-wrap items-center justify-end gap-1.5">
                    {toolbarExtra && <div className="mr-auto flex flex-wrap items-center gap-1.5">{toolbarExtra}</div>}
                    {id && (
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button variant="outline" size="sm">
                                    <Bookmark className="size-3.5" />
                                    {labels.views}
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end" className="w-60">
                                <DropdownMenuLabel className="text-xs text-muted-foreground">{labels.views}</DropdownMenuLabel>
                                {views.length === 0 && <p className="px-2 py-1.5 text-xs text-muted-foreground">{labels.noViews}</p>}
                                {views.map((v) => (
                                    <DropdownMenuItem key={v.name} onSelect={() => router.visit(window.location.pathname + v.query, { preserveScroll: true })} className="justify-between">
                                        <span className="truncate">{v.name}</span>
                                        <button
                                            type="button"
                                            aria-label={`Delete ${v.name}`}
                                            className="rounded p-0.5 text-muted-foreground hover:text-destructive-foreground"
                                            onClick={(e) => {
                                                e.stopPropagation();
                                                removeView(v.name);
                                            }}
                                        >
                                            <Trash2 className="size-3.5" />
                                        </button>
                                    </DropdownMenuItem>
                                ))}
                                <DropdownMenuSeparator />
                                <DropdownMenuItem onSelect={saveView}>{labels.saveView}</DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    )}
                    {id && hideable.length > 0 && (
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button variant="outline" size="sm">
                                    <Columns3 className="size-3.5" />
                                    {labels.columns}
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end">
                                {hideable.map((c) => (
                                    <DropdownMenuCheckboxItem key={c.key} checked={!hidden.includes(c.key)} onCheckedChange={() => toggleColumn(c.key)} onSelect={(e) => e.preventDefault()}>
                                        {c.label ?? (c.header as string)}
                                    </DropdownMenuCheckboxItem>
                                ))}
                            </DropdownMenuContent>
                        </DropdownMenu>
                    )}
                    {exportName !== undefined && (
                        <Button variant="outline" size="sm" onClick={exportCsv}>
                            <Download className="size-3.5" />
                            {labels.export}
                        </Button>
                    )}
                </div>
            )}
            <div className="relative overflow-hidden rounded-2xl border bg-card/70 shadow-soft backdrop-blur-sm">
                <div className="max-h-[70vh] overflow-auto focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none" tabIndex={0} onKeyDown={onKeyDown} aria-label={label}>
                    <table className="w-full caption-bottom text-sm" aria-label={label}>
                        <thead className="sticky top-0 z-10 bg-surface-2/95 backdrop-blur">
                            <tr className="border-b">
                                {selectable && (
                                    <th className="w-10 px-3">
                                        <Checkbox checked={allSelected ? true : someSelected ? 'indeterminate' : false} onCheckedChange={(v) => setSelected(v ? new Set(ids) : new Set())} aria-label={selectAllLabel} />
                                    </th>
                                )}
                                {visible.map((c) => {
                                    const dir = activeSort?.key === c.key ? activeSort.dir : null;

                                    return (
                                        <th
                                            key={c.key}
                                            scope="col"
                                            aria-sort={dir === 'asc' ? 'ascending' : dir === 'desc' ? 'descending' : undefined}
                                            className={cn('h-10 px-3 text-left align-middle text-xs font-medium whitespace-nowrap text-muted-foreground', c.className)}
                                        >
                                            {c.sortable ? (
                                                <button type="button" onClick={() => toggleSort(c.key)} className="inline-flex items-center gap-1 rounded hover:text-foreground">
                                                    {c.header}
                                                    {dir === 'asc' ? <ArrowUp className="size-3" /> : dir === 'desc' ? <ArrowDown className="size-3" /> : <ArrowUpDown className="size-3 opacity-50" />}
                                                </button>
                                            ) : (
                                                c.header
                                            )}
                                        </th>
                                    );
                                })}
                            </tr>
                        </thead>
                        <tbody ref={bodyRef}>
                            {sorted.map((row, ri) => (
                                <tr
                                    key={row.id}
                                    data-state={selected.has(row.id) ? 'selected' : undefined}
                                    data-active={ri === cursor || undefined}
                                    onDoubleClick={onRowOpen ? () => onRowOpen(row) : undefined}
                                    onClick={() => setCursor(ri)}
                                    className="border-b transition-colors last:border-0 hover:bg-accent/60 data-[active]:bg-accent/70 data-[active]:shadow-[inset_3px_0_0_var(--primary)] data-[state=selected]:bg-[color-mix(in_oklab,var(--primary)_8%,transparent)]"
                                >
                                    {selectable && (
                                        <td className="w-10 px-3">
                                            <Checkbox checked={selected.has(row.id)} onCheckedChange={() => toggle(row.id)} aria-label={selectLabel} />
                                        </td>
                                    )}
                                    {visible.map((c) => (
                                        <td key={c.key} className={cn('px-3 align-middle', dense ? 'py-1.5' : 'py-3', c.className)}>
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
        </div>
    );
}

export { DataTable, toCsv };
