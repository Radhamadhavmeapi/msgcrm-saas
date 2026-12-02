import AppLayoutTemplate from '@/layouts/app/app-sidebar-layout';
import type { BreadcrumbItem } from '@/types';
import type { Crumbs } from '@/types/navigation';

export default function AppLayout({
    breadcrumbs = [],
    children,
}: {
    breadcrumbs?: Crumbs;
    children: React.ReactNode;
}) {
    return (
        <AppLayoutTemplate breadcrumbs={breadcrumbs}>
            {children}
        </AppLayoutTemplate>
    );
}
