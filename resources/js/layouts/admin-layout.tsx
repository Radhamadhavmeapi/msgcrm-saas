import { Activity, Building2, CreditCard, FileText, Gauge, Layers, Mail, Megaphone, ScrollText, Settings, Smartphone, Store, TicketPercent, Users } from 'lucide-react';
import type { ReactNode } from 'react';
import { PanelLayout } from '@/layouts/panel-layout';
import type { BreadcrumbItem, NavItem } from '@/types';
import type { Crumbs } from '@/types/navigation';

const items: NavItem[] = [
    { title: 'Overview', href: '/admin', icon: Gauge, exact: true },
    { title: 'Users', href: '/admin/users', icon: Users },
    { title: 'Workspaces', href: '/admin/workspaces', icon: Building2 },
    { title: 'Resellers', href: '/admin/resellers', icon: Store },
    { title: 'Numbers', href: '/admin/numbers', icon: Smartphone },
    { title: 'Plans', href: '/admin/plans', icon: Layers },
    { title: 'Payments', href: '/admin/payments', icon: CreditCard },
    { title: 'Coupons', href: '/admin/coupons', icon: TicketPercent },
    { title: 'Invoices', href: '/admin/invoices', icon: FileText },
    { title: 'Settings', href: '/admin/settings', icon: Settings },
    { title: 'Email templates', href: '/admin/settings/templates', icon: Mail, exact: true },
    { title: 'Announcements', href: '/admin/announcements', icon: Megaphone },
    { title: 'Audit logs', href: '/admin/audit-logs', icon: ScrollText },
    { title: 'System', href: '/admin/system', icon: Activity },
];

export default function AdminLayout({ children, breadcrumbs = [] }: { children: ReactNode; breadcrumbs?: Crumbs }) {
    return (
        <PanelLayout title="Admin panel" items={items} breadcrumbs={breadcrumbs} badge={{ label: 'Admin', tone: 'ai' }}>
            {children}
        </PanelLayout>
    );
}
