import { router } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Copy, GripVertical, MoreHorizontal, Pencil, Trash2, Zap } from 'lucide-react';
import { useEffect, useState } from 'react';
import { relativeTime } from '@/components/numbers/number-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Switch } from '@/components/ui/switch';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';
import type { AutomationProps, Rule } from './shared';
import { Help, ruleSentence } from './shared';

/** Rule cards in run order. Drag the handle (or use Move up / down) to change which rule runs first. */
export function RuleList({ p, onEdit }: { p: AutomationProps; onEdit: (r: Rule) => void }) {
    const { t, locale } = useTrans();
    const [order, setOrder] = useState(p.rules);
    const [dragging, setDragging] = useState<number | null>(null);
    const [over, setOver] = useState<number | null>(null);

    useEffect(() => setOrder(p.rules), [p.rules]);

    const save = (next: Rule[]) => {
        setOrder(next);
        router.post('/automation/rules/reorder', { ids: next.map((r) => r.id) }, { preserveScroll: true, preserveState: true });
    };
    const move = (from: number, to: number) => {
        if (to < 0 || to >= order.length || from === to) return;
        const next = [...order];
        const [x] = next.splice(from, 1);
        next.splice(to, 0, x);
        save(next);
    };
    const triggerLabel: Record<string, string> = { keyword: t('Keywords'), any_message: t('Any message'), first_message: t('New contact'), resolved: t('Chat resolved') };

    return (
        <ol className="grid gap-2" aria-label={t('Rules, in the order they run')}>
            {order.map((r, i) => (
                <li
                    key={r.id}
                    draggable={p.canManage}
                    onDragStart={(e) => {
                        setDragging(i);
                        e.dataTransfer.effectAllowed = 'move';
                    }}
                    onDragOver={(e) => {
                        if (dragging === null) return;
                        e.preventDefault();
                        setOver(i);
                    }}
                    onDragLeave={() => setOver((o) => (o === i ? null : o))}
                    onDrop={(e) => {
                        e.preventDefault();
                        if (dragging !== null) move(dragging, i);
                        setDragging(null);
                        setOver(null);
                    }}
                    onDragEnd={() => {
                        setDragging(null);
                        setOver(null);
                    }}
                    className={cn(
                        'group flex items-start gap-3 rounded-2xl border bg-card/80 p-4 shadow-soft transition-[opacity,box-shadow]',
                        !r.is_active && 'opacity-60',
                        dragging === i && 'opacity-40',
                        over === i && dragging !== i && 'ring-2 ring-[color-mix(in_oklab,var(--primary)_60%,transparent)]',
                    )}
                >
                    {p.canManage && (
                        <span className="mt-0.5 hidden cursor-grab text-muted-foreground active:cursor-grabbing sm:block" title={t('Drag to change the order')} aria-hidden>
                            <GripVertical className="size-4" />
                        </span>
                    )}
                    <span className="mt-0.5 grid size-6 shrink-0 place-items-center rounded-full bg-muted text-xs font-semibold tabular text-muted-foreground" title={t('Runs #:n', { n: i + 1 })}>
                        {i + 1}
                    </span>
                    <div className="min-w-0 flex-1">
                        <p className="flex flex-wrap items-center gap-2 font-medium">
                            {r.name}
                            <Badge variant="outline" className="font-normal">
                                {triggerLabel[r.trigger] ?? r.trigger}
                            </Badge>
                            {!r.is_active && <Badge variant="outline">{t('Off')}</Badge>}
                        </p>
                        <p className="mt-0.5 line-clamp-2 text-sm text-muted-foreground">{ruleSentence(r, p, t)}</p>
                        <p className="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground">
                            <span className="inline-flex items-center gap-1">
                                <Zap className="size-3.5 text-amber-500" />
                                <span className="font-medium text-foreground tabular">{r.fired_7d.toLocaleString()}</span> {t('fired in 7 days')}
                            </span>
                            <span>{r.last_hit_at ? t('Last triggered :when', { when: relativeTime(r.last_hit_at, locale) ?? '' }) : t('Never triggered yet')}</span>
                        </p>
                    </div>
                    <div className="flex items-center gap-1">
                        <Switch checked={r.is_active} disabled={!p.canManage} onCheckedChange={() => router.post(`/automation/rules/${r.id}/toggle`, {}, { preserveScroll: true })} aria-label={r.is_active ? t('Turn off :name', { name: r.name }) : t('Turn on :name', { name: r.name })} />
                        {p.canManage && (
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button variant="ghost" size="icon" className="size-8" aria-label={t('Actions for :name', { name: r.name })}>
                                        <MoreHorizontal className="size-4" />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    <DropdownMenuItem onSelect={() => onEdit(r)}>
                                        <Pencil className="size-4" />
                                        {t('Edit')}
                                    </DropdownMenuItem>
                                    <DropdownMenuItem onSelect={() => router.post(`/automation/rules/${r.id}/duplicate`, {}, { preserveScroll: true })}>
                                        <Copy className="size-4" />
                                        {t('Duplicate')}
                                    </DropdownMenuItem>
                                    <DropdownMenuItem disabled={i === 0} onSelect={() => move(i, i - 1)}>
                                        <ArrowUp className="size-4" />
                                        {t('Move up')}
                                    </DropdownMenuItem>
                                    <DropdownMenuItem disabled={i === order.length - 1} onSelect={() => move(i, i + 1)}>
                                        <ArrowDown className="size-4" />
                                        {t('Move down')}
                                    </DropdownMenuItem>
                                    <DropdownMenuSeparator />
                                    <DropdownMenuItem variant="destructive" onSelect={() => confirm(t('Delete the rule ":name"? This can\'t be undone.', { name: r.name })) && router.delete(`/automation/rules/${r.id}`, { preserveScroll: true })}>
                                        <Trash2 className="size-4" />
                                        {t('Delete')}
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        )}
                    </div>
                </li>
            ))}
            {order.length > 1 && (
                <li className="flex items-center gap-1.5 px-1 text-xs text-muted-foreground">
                    {t('Top rules run first.')}
                    <Help>{t('When a message arrives, rules are checked from the top. Drag a card (or use Move up / down) to change the order.')}</Help>
                </li>
            )}
        </ol>
    );
}
