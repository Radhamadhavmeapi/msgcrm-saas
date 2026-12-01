import { Building2, LayoutDashboard, ScrollText, Store, Users } from 'lucide-react';
import type { ReactNode } from 'react';
import { PanelLayout } from '@/layouts/panel-layout';
import type { BreadcrumbItem, NavItem } from '@/types';

const items: NavItem[] = [
    { title: 'Overview', href: '/admin', icon: LayoutDashboard, exact: true },
    { title: 'Resellers', href: '/admin/resellers', icon: Store },
    { title: 'Workspaces', href: '/admin/workspaces', icon: Building2 },
    { title: 'Users', href: '/admin/users', icon: Users },
    { title: 'Audit log', href: '/admin/audit-logs', icon: ScrollText },
];

export default function AdminLayout({ children, breadcrumbs = [] }: { children: ReactNode; breadcrumbs?: BreadcrumbItem[] }) {
    return (
        <PanelLayout title="Admin panel" items={items} breadcrumbs={breadcrumbs} badge={{ label: 'Admin', tone: 'ai' }}>
            {children}
        </PanelLayout>
    );
}
