import { Link } from '@inertiajs/react';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';
import type { NavItem } from '@/types';

/** One sidebar group. Active item = gradient pill (violet for AI/automation entries). */
export function NavMain({ items, label }: { items: NavItem[]; label?: string }) {
    const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();
    const { t } = useTrans();

    return (
        <SidebarGroup className="px-2 py-1">
            {label && (
                <SidebarGroupLabel className="text-[11px] font-medium tracking-wider text-muted-foreground/80 uppercase">
                    {t(label)}
                </SidebarGroupLabel>
            )}
            <SidebarMenu className="gap-0.5">
                {items.map((item) => {
                    const active = item.exact ? isCurrentUrl(item.href) : isCurrentOrParentUrl(item.href);
                    const ai = item.tone === 'ai';

                    return (
                        <SidebarMenuItem key={item.title}>
                            <SidebarMenuButton
                                asChild
                                isActive={active}
                                tooltip={{ children: t(item.title) }}
                                className={cn(
                                    'relative h-9 rounded-xl text-sidebar-foreground transition-colors hover:text-foreground [&>svg]:size-[18px]',
                                    active &&
                                        (ai
                                            ? 'bg-[linear-gradient(90deg,color-mix(in_oklab,var(--ai-from)_22%,transparent),color-mix(in_oklab,var(--ai-to)_8%,transparent))] font-medium text-foreground shadow-[inset_0_0_0_1px_color-mix(in_oklab,var(--ai-to)_30%,transparent)] data-[active=true]:bg-[linear-gradient(90deg,color-mix(in_oklab,var(--ai-from)_22%,transparent),color-mix(in_oklab,var(--ai-to)_8%,transparent))] [&>svg]:text-ai'
                                            : 'bg-[linear-gradient(90deg,color-mix(in_oklab,var(--brand-from)_20%,transparent),color-mix(in_oklab,var(--brand-teal)_6%,transparent))] font-medium text-foreground shadow-[inset_0_0_0_1px_color-mix(in_oklab,var(--brand-to)_28%,transparent)] data-[active=true]:bg-[linear-gradient(90deg,color-mix(in_oklab,var(--brand-from)_20%,transparent),color-mix(in_oklab,var(--brand-teal)_6%,transparent))] [&>svg]:text-brand'),
                                )}
                            >
                                <Link href={item.href} prefetch aria-current={active ? 'page' : undefined}>
                                    {item.icon && <item.icon />}
                                    <span>{t(item.title)}</span>
                                    {ai && !active && (
                                        <span className="ml-auto rounded-full bg-ai-gradient px-1.5 py-px text-[9px] font-semibold tracking-wide text-white group-data-[collapsible=icon]:hidden">
                                            AI
                                        </span>
                                    )}
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    );
                })}
            </SidebarMenu>
        </SidebarGroup>
    );
}
