import { Link, router, usePage } from '@inertiajs/react';
import { Check, ChevronsUpDown, Plus } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useTrans } from '@/hooks/use-trans';

export function WorkspaceSwitcher() {
    const { workspace, workspaces } = usePage().props;
    const { isMobile } = useSidebar();
    const { t } = useTrans();

    return (
        <SidebarMenu>
            <SidebarMenuItem>
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <SidebarMenuButton
                            size="lg"
                            className="data-[state=open]:bg-sidebar-accent data-[state=open]:text-sidebar-accent-foreground"
                            data-test="workspace-switcher"
                        >
                            <AppLogo subtitle={workspace?.name} />
                            <ChevronsUpDown className="ml-auto size-4 text-muted-foreground" />
                        </SidebarMenuButton>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        className="w-(--radix-dropdown-menu-trigger-width) min-w-60 rounded-lg"
                        align="start"
                        side={isMobile ? 'bottom' : 'right'}
                        sideOffset={4}
                    >
                        <DropdownMenuLabel className="text-xs text-muted-foreground">
                            {t('Workspaces')}
                        </DropdownMenuLabel>
                        {(workspaces ?? []).map((ws) => (
                            <DropdownMenuItem
                                key={ws.id}
                                className="gap-2 p-2"
                                onSelect={() =>
                                    ws.id !== workspace?.id &&
                                    router.post(`/workspaces/${ws.id}/switch`)
                                }
                            >
                                <div className="flex size-6 items-center justify-center rounded-md border bg-background text-xs font-semibold uppercase">
                                    {ws.name.charAt(0)}
                                </div>
                                <div className="grid flex-1 leading-tight">
                                    <span className="truncate">{ws.name}</span>
                                    <span className="text-xs text-muted-foreground">
                                        {t(`role.${ws.role}`)}
                                    </span>
                                </div>
                                {ws.id === workspace?.id && (
                                    <Check className="size-4" />
                                )}
                            </DropdownMenuItem>
                        ))}
                        <DropdownMenuSeparator />
                        <DropdownMenuItem asChild className="gap-2 p-2">
                            <Link href="/workspaces/create">
                                <div className="flex size-6 items-center justify-center rounded-md border bg-background">
                                    <Plus className="size-4" />
                                </div>
                                <span className="text-muted-foreground">
                                    {t('Create workspace')}
                                </span>
                            </Link>
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </SidebarMenuItem>
        </SidebarMenu>
    );
}
