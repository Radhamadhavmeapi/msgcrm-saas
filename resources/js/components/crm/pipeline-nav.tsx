import { Link, router } from '@inertiajs/react';
import { BarChart3, Kanban, List, Package, Settings2 } from 'lucide-react';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTrans } from '@/hooks/use-trans';

/** Pipeline switcher + section tabs (board, list, products, reports, settings). */
export function PipelineNav({ current, pipelines, pipelineId }: { current: 'board' | 'list' | 'products' | 'reports' | 'settings'; pipelines?: { id: number; name: string }[]; pipelineId?: number }) {
    const { t } = useTrans();
    const q = pipelineId ? `?pipeline=${pipelineId}` : '';
    const tabs = [
        { id: 'board', label: t('Board'), href: `/pipeline${q}`, icon: Kanban },
        { id: 'list', label: t('List'), href: `/pipeline/list${q}`, icon: List },
        { id: 'products', label: t('Products'), href: '/pipeline/products', icon: Package },
        { id: 'reports', label: t('Reports'), href: `/pipeline/reports${q}`, icon: BarChart3 },
        { id: 'settings', label: t('Pipeline settings'), href: '/pipeline/settings', icon: Settings2 },
    ];

    return (
        <div className="flex flex-wrap items-center gap-2">
            {pipelines && pipelines.length > 0 && pipelineId && (
                <Select value={String(pipelineId)} onValueChange={(v) => router.get(current === 'list' ? '/pipeline/list' : current === 'reports' ? '/pipeline/reports' : '/pipeline', { pipeline: v })}>
                    <SelectTrigger className="h-9 w-48" aria-label={t('Pipeline')}>
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {pipelines.map((p) => (
                            <SelectItem key={p.id} value={String(p.id)}>
                                {p.name}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            )}
            <nav role="tablist" aria-label={t('Pipeline sections')} className="flex flex-wrap gap-1">
                {tabs.map((x) => (
                    <Link key={x.id} href={x.href} role="tab" aria-selected={current === x.id} className="nav-item nav-tab inline-flex h-9 shrink-0 items-center gap-2 rounded-xl px-3 text-sm text-muted-foreground">
                        <x.icon className="size-4" />
                        {x.label}
                    </Link>
                ))}
            </nav>
        </div>
    );
}
