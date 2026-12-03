import { CreditCard, Globe, Handshake, LayoutDashboard, Layers, LifeBuoy, Palette, Users } from 'lucide-react';
import type { ReactNode } from 'react';
import { PanelLayout } from '@/layouts/panel-layout';
import type { BreadcrumbItem, NavItem } from '@/types';
import type { Crumbs } from '@/types/navigation';

const items: NavItem[] = [
    { title: 'Overview', href: '/reseller', icon: LayoutDashboard, exact: true },
    { title: 'Partner programme', href: '/reseller/programme', icon: Handshake },
    { title: 'Customers', href: '/reseller/customers', icon: Users },
    { title: 'Support tickets', href: '/reseller/tickets', icon: LifeBuoy },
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
    breadcrumbs?: Crumbs;
}) {
    return (
        <PanelLayout title="Reseller panel" items={items} breadcrumbs={breadcrumbs} badge={{ label: 'Reseller', tone: 'reseller' }}>
            {children}
        </PanelLayout>
    );
}
