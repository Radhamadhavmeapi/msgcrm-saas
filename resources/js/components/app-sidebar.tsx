import { Link, usePage } from '@inertiajs/react';
import { Sparkles } from 'lucide-react';
import { NavMain } from '@/components/nav-main';
import { Button } from '@/components/ui/button';
import { Meter } from '@/components/ui/meter';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader } from '@/components/ui/sidebar';
import { WorkspaceSwitcher } from '@/components/workspace-switcher';
import { useTrans } from '@/hooks/use-trans';
import { navGroups } from '@/lib/navigation';

function UsageCard() {
    const { workspace } = usePage().props;
    const { t } = useTrans();

    if (!workspace) {
        return null;
    }

    return (
        <div className="grid gap-3 rounded-2xl border bg-surface/60 p-3 group-data-[collapsible=icon]:hidden">
            <Meter label={t('Messages this month')} used={workspace.usage.messages} limit={workspace.plan.max_messages_month} unlimitedLabel={t('Unlimited')} />
            <Meter label={t('Numbers')} used={workspace.usage.numbers} limit={workspace.plan.max_numbers} unlimitedLabel={t('Unlimited')} />
            {workspace.can.billing && (
                <div className="relative overflow-hidden rounded-xl border-gradient p-3">
                    <div className="pointer-events-none absolute -top-8 -right-8 size-24 rounded-full bg-brand-gradient opacity-20 blur-2xl" />
                    <p className="flex items-center gap-1.5 text-sm font-semibold">
                        <Sparkles className="size-4 text-brand" />
                        {t('Upgrade your plan')}
                    </p>
                    <p className="mt-1 text-xs text-muted-foreground">{t('More numbers, more messages and AI automation.')}</p>
                    <Button asChild size="sm" variant="gradient" className="mt-3 w-full">
                        <Link href="/billing">{t('See plans')}</Link>
                    </Button>
                </div>
            )}
        </div>
    );
}

export function AppSidebar() {
    const modules = usePage<{ access: { modules: Record<string, string | null> | null } }>().props.access?.modules;
    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <WorkspaceSwitcher />
            </SidebarHeader>

            <SidebarContent className="gap-1 pt-1">
                {navGroups.map((group) => {
                    // Hide modules the member's role cannot view (Settings -> Members -> Roles & permissions).
                    const items = group.items.filter((i) => !i.module || !modules || modules[i.module]);

                    return items.length > 0 && <NavMain key={group.label} label={group.label} items={items} />;
                })}
            </SidebarContent>

            <SidebarFooter>
                <UsageCard />
            </SidebarFooter>
        </Sidebar>
    );
}
