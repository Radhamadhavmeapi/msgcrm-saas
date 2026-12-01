import { CreditCard, Globe, LayoutDashboard, Layers, Palette, Users } from 'lucide-react';
import type { ReactNode } from 'react';
import { PanelLayout } from '@/layouts/panel-layout';
import type { BreadcrumbItem, NavItem } from '@/types';

const items: NavItem[] = [
    { title: 'Overview', href: '/reseller', icon: LayoutDashboard, exact: true },
    { title: 'Customers', href: '/reseller/customers', icon: Users },
    { title: 'Plans', href: '/reseller/plans', icon: Layers },
    { title: 'Payments', href: '/reseller/payments', icon: CreditCard },
    { title: 'Branding', href: '/reseller/branding', icon: Palette },
    { title: 'Domains', href: '/reseller/domains', icon: Globe },
];

export default function ResellerLayout({
    children,
    breadcrumbs = [],
}: {
    children: ReactNode;
    breadcrumbs?: BreadcrumbItem[];
}) {
    return (
        <PanelLayout title="Reseller panel" items={items} breadcrumbs={breadcrumbs} badge={{ label: 'Reseller', tone: 'warning' }}>
            {children}
        </PanelLayout>
    );
}
