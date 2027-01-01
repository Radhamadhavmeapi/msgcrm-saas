import { Activity, BellRing, Clapperboard, MessageCircleReply, BookOpen, Handshake, Target, Building2, CreditCard, DatabaseBackup, FileText, Gauge, Layers, LayoutTemplate, LifeBuoy, LineChart, Mail, Megaphone, Repeat, ScrollText, Settings, ShieldAlert, ShieldCheck, Smartphone, Store, TicketPercent, Users } from 'lucide-react';
import type { NavGroup } from '@/types/navigation';

/** Admin sidebar, grouped. `module` = admin permission module; 'super' = super admins only. */
export const adminNavGroups: NavGroup[] = [
    { label: 'Overview', items: [{ title: 'Command centre', href: '/admin', icon: Gauge, exact: true, module: 'overview' }] },
    {
        label: 'Customers',
        items: [
            { title: 'Users', href: '/admin/users', icon: Users, module: 'users' },
            { title: 'Workspaces', href: '/admin/workspaces', icon: Building2, module: 'workspaces' },
            { title: 'Resellers', href: '/admin/resellers', icon: Store, module: 'resellers' },
            { title: 'Partners', href: '/admin/partners', icon: Handshake, module: 'partners' },
            { title: 'Partner plans', href: '/admin/partner-plans', icon: Layers, module: 'partners' },
            { title: 'Support tickets', href: '/admin/tickets', icon: LifeBuoy, module: 'support' },
        ],
    },
    {
        label: 'Sales & growth',
        items: [
            { title: 'Follow-ups', href: '/admin/followups', icon: MessageCircleReply, module: 'marketing' },
            { title: 'Marketing leads', href: '/admin/marketing-leads', icon: Target, module: 'marketing' },
        ],
    },
    {
        label: 'Billing',
        items: [
            { title: 'Payments', href: '/admin/payments', icon: CreditCard, module: 'payments' },
            { title: 'Subscriptions', href: '/admin/subscriptions', icon: Repeat, module: 'payments' },
            { title: 'Revenue', href: '/admin/revenue', icon: LineChart, module: 'revenue' },
            { title: 'Invoices', href: '/admin/invoices', icon: FileText, module: 'payments' },
            { title: 'Coupons', href: '/admin/coupons', icon: TicketPercent, module: 'coupons' },
            { title: 'Plans', href: '/admin/plans', icon: Layers, module: 'plans' },
        ],
    },
    {
        label: 'Platform',
        items: [
            { title: 'Numbers', href: '/admin/numbers', icon: Smartphone, module: 'numbers' },
            { title: 'Abuse & safety', href: '/admin/abuse', icon: ShieldAlert, module: 'safety' },
            { title: 'Announcements', href: '/admin/announcements', icon: Megaphone, module: 'announcements' },
            { title: 'Template gallery', href: '/admin/gallery', icon: LayoutTemplate, module: 'gallery' },
            { title: 'Help centre', href: '/admin/help-centre', icon: BookOpen, module: 'help' },
        ],
    },
    { label: 'Website', items: [{ title: 'Episodes', href: '/admin/episodes', icon: Clapperboard, module: 'super' }] },
    {
        label: 'System',
        items: [
            { title: 'Settings', href: '/admin/settings', icon: Settings, module: 'settings' },
            { title: 'Email templates', href: '/admin/settings/templates', icon: Mail, exact: true, module: 'settings' },
            { title: 'Roles & admins', href: '/admin/roles', icon: ShieldCheck, module: 'super' },
            { title: 'Audit logs', href: '/admin/audit-logs', icon: ScrollText, module: 'audit' },
            { title: 'System', href: '/admin/system', icon: Activity, module: 'system' },
            { title: 'Security', href: '/admin/security', icon: ShieldAlert, module: 'super' },
            { title: 'Admin alerts', href: '/admin/admin-alerts', icon: BellRing, module: 'super' },
            { title: 'Backups', href: '/admin/backups', icon: DatabaseBackup, module: 'super' },
            { title: 'Android App', href: '/admin/app-releases', icon: Smartphone, module: 'super' },
        ],
    },
];

export function visibleAdminGroups(access: { superAdmin: boolean; adminModules: Record<string, string> }): NavGroup[] {
    return adminNavGroups
        .map((g) => ({ ...g, items: g.items.filter((i) => access.superAdmin || (i.module && i.module !== 'super' && access.adminModules[i.module])) }))
        .filter((g) => g.items.length > 0);
}
