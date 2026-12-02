import { router, usePage } from '@inertiajs/react';
import { Bookmark, Trash2, Users } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/hooks/use-trans';

export type SavedViewRow = { id: number; name: string; filters: Record<string, unknown>; shared: boolean; mine: boolean };

/** Saved filter views for a list page: private or shared with the team (owners/admins can share). */
export function SavedViews({ page, views, filters, onApply }: { page: 'contacts' | 'deals' | 'inbox'; views: SavedViewRow[]; filters: Record<string, unknown>; onApply: (filters: Record<string, unknown>) => void }) {
    const { t } = useTrans();
    const canShare = usePage<{ access: { modules: Record<string, string | null> | null } }>().props.access?.modules?.settings === 'manage';
    const [name, setName] = useState('');
    const [shared, setShared] = useState(false);
    const active = Object.fromEntries(Object.entries(filters).filter(([, v]) => v !== null && v !== undefined && v !== '' && !(Array.isArray(v) && v.length === 0)));

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button variant="outline" size="sm">
                    <Bookmark className="size-4" />
                    {t('Views')}
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-72">
                <DropdownMenuLabel>{t('Saved views')}</DropdownMenuLabel>
                {views.length === 0 && <p className="px-2 py-1.5 text-xs text-muted-foreground">{t('No saved views yet')}</p>}
                {views.map((v) => (
                    <DropdownMenuItem key={v.id} onSelect={() => onApply(v.filters)} className="flex items-center gap-2">
                        <span className="flex-1 truncate">{v.name}</span>
                        {v.shared && <Users className="size-3.5 text-muted-foreground" aria-label={t('Shared with the team')} />}
                        {(v.mine || canShare) && (
                            <button
                                type="button"
                                className="rounded p-0.5 text-muted-foreground hover:text-destructive-foreground"
                                aria-label={t('Delete :name', { name: v.name })}
                                onClick={(e) => {
                                    e.stopPropagation();
                                    e.preventDefault();
                                    router.delete(`/saved-views/${v.id}`, { preserveScroll: true, preserveState: true });
                                }}
                            >
                                <Trash2 className="size-3.5" />
                            </button>
                        )}
                    </DropdownMenuItem>
                ))}
                <DropdownMenuSeparator />
                <div className="grid gap-2 p-2" onKeyDown={(e) => e.stopPropagation()}>
                    <Input value={name} onChange={(e) => setName(e.target.value)} placeholder={t('Name this view')} aria-label={t('Name this view')} className="h-8" />
                    {canShare && (
                        <label className="flex items-center gap-2 text-xs">
                            <Checkbox checked={shared} onCheckedChange={(c) => setShared(!!c)} />
                            {t('Share with the team')}
                        </label>
                    )}
                    <Button size="sm" disabled={!name.trim() || Object.keys(active).length === 0} onClick={() => router.post('/saved-views', { page, name: name.trim(), filters: active as Record<string, string>, shared }, { preserveScroll: true, preserveState: true, onSuccess: () => setName('') })}>
                        {t('Save current filters')}
                    </Button>
                </div>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
