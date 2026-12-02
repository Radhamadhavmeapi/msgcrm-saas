import type { InertiaLinkProps } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';

export type BreadcrumbItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    /** Data (a campaign or contact name): shown as is, not translated. */
    raw?: boolean;
};

/** Detail pages set breadcrumbs from their props: `Page.layout = (props) => ({ breadcrumbs: [...] })` (parent trail + current page; the back link points at the last parent). */
export type Crumbs = BreadcrumbItem[];

export type NavItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon | null;
    isActive?: boolean;
    tone?: 'brand' | 'ai';
    /** Only active on an exact URL match (panel overview pages). */
    exact?: boolean;
    /** Permission module (workspace or admin): hidden when the user's role cannot view it. "super" = super admins only. */
    module?: string;
};

export type NavGroup = {
    label: string;
    items: NavItem[];
};
