import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { PanelLayout } from '@/layouts/panel-layout';
import { visibleAdminGroups } from '@/lib/admin-navigation';
import type { Crumbs } from '@/types/navigation';

export default function AdminLayout({ children, breadcrumbs = [] }: { children: ReactNode; breadcrumbs?: Crumbs }) {
    const { access } = usePage<{ access: { superAdmin: boolean; adminModules: Record<string, string> } }>().props;
    // Sub-admins see only the modules their admin role grants.
    const groups = visibleAdminGroups(access);

    return (
        <PanelLayout title="Admin panel" items={groups.flatMap((g) => g.items)} groups={groups} breadcrumbs={breadcrumbs} badge={{ label: 'Admin', tone: 'admin' }}>
            {children}
        </PanelLayout>
    );
}
