import { Link, router, usePage } from '@inertiajs/react';
import { Check, ChevronsUpDown, Plus } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { Badge } from '@/components/ui/badge';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { SidebarMenu, SidebarMenuButton, SidebarMenuItem, useSidebar } from '@/components/ui/sidebar';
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
                            className="rounded-xl border border-transparent hover:border-border data-[state=open]:border-border data-[state=open]:bg-sidebar-accent"
                            data-test="workspace-switcher"
                        >
                            <AppLogo
                                subtitle={
                                    workspace && (
                                        <span className="flex items-center gap-1.5">
                                            <span className="truncate">{workspace.name}</span>
                                            <Badge variant="brand" className="h-4 px-1.5 text-[10px]">
                                                {t(workspace.plan.name)}
                                            </Badge>
                                        </span>
                                    )
                                }
                            />
                            <ChevronsUpDown className="ml-auto size-4 text-muted-foreground" />
                        </SidebarMenuButton>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent className="w-(--radix-dropdown-menu-trigger-width) min-w-64 rounded-xl" align="start" side={isMobile ? 'bottom' : 'right'} sideOffset={6}>
                        <DropdownMenuLabel className="text-xs text-muted-foreground">{t('Workspaces')}</DropdownMenuLabel>
                        {(workspaces ?? []).map((ws) => (
                            <DropdownMenuItem
                                key={ws.id}
                                className="gap-2 p-2"
                                onSelect={() => ws.id !== workspace?.id && router.post(`/workspaces/${ws.id}/switch`)}
                            >
                                <div className="flex size-7 items-center justify-center rounded-lg border bg-surface-2 text-xs font-semibold uppercase">
                                    {ws.name.charAt(0)}
                                </div>
                                <div className="grid flex-1 leading-tight">
                                    <span className="truncate">{ws.name}</span>
                                    <span className="text-xs text-muted-foreground">{t(`role.${ws.role}`)}</span>
                                </div>
                                {ws.id === workspace?.id && <Check className="size-4 text-brand" />}
                            </DropdownMenuItem>
                        ))}
                        <DropdownMenuSeparator />
                        <DropdownMenuItem asChild className="gap-2 p-2">
                            <Link href="/workspaces/create">
                                <div className="flex size-7 items-center justify-center rounded-lg border border-dashed">
                                    <Plus className="size-4" />
                                </div>
                                <span className="text-muted-foreground">{t('Create workspace')}</span>
                            </Link>
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </SidebarMenuItem>
        </SidebarMenu>
    );
}
