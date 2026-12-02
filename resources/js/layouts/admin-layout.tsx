import { usePage } from '@inertiajs/react';
import { Activity, Building2, CreditCard, FileText, Gauge, Layers, LayoutTemplate, Mail, Megaphone, ScrollText, Settings, ShieldCheck, Smartphone, Store, TicketPercent, Users } from 'lucide-react';
import type { ReactNode } from 'react';
import { PanelLayout } from '@/layouts/panel-layout';
import type { NavItem } from '@/types';
import type { Crumbs } from '@/types/navigation';

const items: NavItem[] = [
    { title: 'Overview', href: '/admin', icon: Gauge, exact: true, module: 'overview' },
    { title: 'Users', href: '/admin/users', icon: Users, module: 'users' },
    { title: 'Workspaces', href: '/admin/workspaces', icon: Building2, module: 'workspaces' },
    { title: 'Resellers', href: '/admin/resellers', icon: Store, module: 'resellers' },
    { title: 'Numbers', href: '/admin/numbers', icon: Smartphone, module: 'numbers' },
    { title: 'Plans', href: '/admin/plans', icon: Layers, module: 'plans' },
    { title: 'Payments', href: '/admin/payments', icon: CreditCard, module: 'payments' },
    { title: 'Coupons', href: '/admin/coupons', icon: TicketPercent, module: 'coupons' },
    { title: 'Invoices', href: '/admin/invoices', icon: FileText, module: 'payments' },
    { title: 'Settings', href: '/admin/settings', icon: Settings, module: 'settings' },
    { title: 'Email templates', href: '/admin/settings/templates', icon: Mail, exact: true, module: 'settings' },
    { title: 'Announcements', href: '/admin/announcements', icon: Megaphone, module: 'announcements' },
    { title: 'Template gallery', href: '/admin/gallery', icon: LayoutTemplate, module: 'gallery' },
    { title: 'Roles & admins', href: '/admin/roles', icon: ShieldCheck, module: 'super' },
    { title: 'Audit logs', href: '/admin/audit-logs', icon: ScrollText, module: 'audit' },
    { title: 'System', href: '/admin/system', icon: Activity, module: 'system' },
];

export default function AdminLayout({ children, breadcrumbs = [] }: { children: ReactNode; breadcrumbs?: Crumbs }) {
    const { access } = usePage<{ access: { superAdmin: boolean; adminModules: Record<string, string> } }>().props;
    // Sub-admins see only the modules their admin role grants.
    const visible = items.filter((i) => access.superAdmin || (i.module && i.module !== 'super' && access.adminModules[i.module]));

    return (
        <PanelLayout title="Admin panel" items={visible} breadcrumbs={breadcrumbs} badge={{ label: 'Admin', tone: 'admin' }}>
            {children}
        </PanelLayout>
    );
}
