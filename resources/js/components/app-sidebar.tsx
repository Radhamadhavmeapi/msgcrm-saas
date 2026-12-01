import { usePage } from '@inertiajs/react';
import { LifeBuoy } from 'lucide-react';
import { NavMain } from '@/components/nav-main';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
} from '@/components/ui/sidebar';
import { WorkspaceSwitcher } from '@/components/workspace-switcher';
import { useTrans } from '@/hooks/use-trans';
import { mainNavItems } from '@/lib/navigation';

export function AppSidebar() {
    const { brand } = usePage().props;
    const { t } = useTrans();

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <WorkspaceSwitcher />
            </SidebarHeader>

            <SidebarContent className="pt-2">
                <NavMain items={mainNavItems} />
            </SidebarContent>

            <SidebarFooter>
                {brand?.support_email && (
                    <a
                        href={`mailto:${brand.support_email}`}
                        className="flex items-center gap-2 rounded-md px-2 py-1.5 text-xs text-muted-foreground hover:text-foreground group-data-[collapsible=icon]:hidden"
                    >
                        <LifeBuoy className="size-4" />
                        <span className="truncate">
                            {t('Support')}: {brand.support_email}
                        </span>
                    </a>
                )}
            </SidebarFooter>
        </Sidebar>
    );
}
