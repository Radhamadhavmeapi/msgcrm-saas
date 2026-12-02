import { Link, usePage } from '@inertiajs/react';
import { Briefcase, Check, ChevronDown, ShieldCheck, Store } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

export type PanelKey = 'workspace' | 'reseller' | 'admin';
export type Panel = { key: PanelKey; label: string; href: string };

/** Accent per panel: admin violet, reseller blue, workspace green. */
export const PANEL_META: Record<PanelKey, { icon: LucideIcon; badge: 'admin' | 'reseller' | 'brand'; dot: string; short: string }> = {
    workspace: { icon: Briefcase, badge: 'brand', dot: 'bg-primary', short: 'Workspace' },
    reseller: { icon: Store, badge: 'reseller', dot: 'bg-[var(--panel-reseller)]', short: 'Reseller' },
    admin: { icon: ShieldCheck, badge: 'admin', dot: 'bg-[var(--panel-admin)]', short: 'Admin' },
};

export function currentPanel(url: string): PanelKey {
    const path = url.split('?')[0];
    if (path === '/admin' || path.startsWith('/admin/')) return 'admin';
    if (path === '/reseller' || path.startsWith('/reseller/')) return 'reseller';

    return 'workspace';
}

/** The panels this user can open; empty when there is only one (nothing to switch). */
export function usePanels(): { panels: Panel[]; current: PanelKey } {
    const { panels } = usePage().props as { panels?: Panel[] };
    const { url } = usePage();
    const list = panels ?? [];

    return { panels: list.length > 1 ? list : [], current: currentPanel(url) };
}

/** Top-bar pill: shows the current panel; a dropdown lists every panel the user can access. */
export function PanelSwitcher({ fallback }: { fallback?: { label: string; tone: 'admin' | 'reseller' | 'brand' } }) {
    const { t } = useTrans();
    const { panels, current } = usePanels();
    const meta = PANEL_META[current];

    if (panels.length === 0) {
        // Single-panel users: the static panel badge (admin / reseller), nothing in the app.
        return fallback ? (
            <Badge variant={fallback.tone} className="hidden sm:inline-flex">
                {t(fallback.label)}
            </Badge>
        ) : null;
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <button type="button" data-test="panel-switcher" aria-label={t('Switch panel')} className="rounded-full focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none">
                    <Badge variant={meta.badge} className="h-7 cursor-pointer gap-1.5 px-2.5 text-xs">
                        <meta.icon className="size-3.5" />
                        <span className="hidden sm:inline">{t(meta.short)}</span>
                        <ChevronDown className="size-3 opacity-70" />
                    </Badge>
                </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start" className="w-56">
                <DropdownMenuLabel className="text-xs text-muted-foreground">{t('Switch panel')}</DropdownMenuLabel>
                {panels.map((p) => (
                    <PanelItem key={p.key} panel={p} active={p.key === current} />
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

export function PanelItem({ panel, active, onSelect }: { panel: Panel; active: boolean; onSelect?: () => void }) {
    const { t } = useTrans();
    const m = PANEL_META[panel.key];

    return (
        <DropdownMenuItem asChild>
            <Link href={panel.href} className="flex w-full cursor-pointer items-center gap-2" onClick={onSelect} data-test={`panel-${panel.key}`}>
                <span className={cn('size-2 shrink-0 rounded-full', m.dot)} aria-hidden />
                <m.icon className="size-4 text-muted-foreground" />
                <span className="flex-1">{t(panel.label)}</span>
                {active && <Check className="size-4" />}
            </Link>
        </DropdownMenuItem>
    );
}
