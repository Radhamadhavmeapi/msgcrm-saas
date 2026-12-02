import { Link, usePage } from '@inertiajs/react';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useTrans } from '@/hooks/use-trans';
import type { NavItem } from '@/types';

/** One sidebar group. Active item = tinted pill + left bar + bold label + coloured icon (.nav-item in app.css; lime for AI entries). */
export function NavMain({ items, label }: { items: NavItem[]; label?: string }) {
    const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();
    // A page may name the section it belongs to (e.g. a Quick Send result shown at /campaigns/{id}).
    const navActive = usePage<{ navActive?: string }>().props.navActive;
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
                    const active = navActive ? item.href === navActive : item.exact ? isCurrentUrl(item.href) : isCurrentOrParentUrl(item.href);
                    const ai = item.tone === 'ai';

                    return (
                        <SidebarMenuItem key={item.title}>
                            <SidebarMenuButton
                                asChild
                                isActive={active}
                                tooltip={{ children: t(item.title) }}
                                data-tone={ai ? 'ai' : undefined}
                                className="nav-item h-9 rounded-xl text-sidebar-foreground [&>svg]:size-[18px]"
                            >
                                <Link href={item.href} prefetch aria-current={active ? 'page' : undefined}>
                                    {item.icon && <item.icon />}
                                    <span>{t(item.title)}</span>
                                    {ai && !active && (
                                        <span className="ml-auto rounded-full bg-ai-gradient px-1.5 py-px text-[9px] font-semibold tracking-wide text-[var(--ai-foreground)] group-data-[collapsible=icon]:hidden">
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
