import {
    Bot,
    Code2,
    CreditCard,
    LayoutDashboard,
    Megaphone,
    MessagesSquare,
    Settings,
    Smartphone,
    Users,
} from 'lucide-react';
import type { NavItem } from '@/types';

/** The customer app's sidebar: exactly these sections, in this order. */
export const mainNavItems: NavItem[] = [
    { title: 'Dashboard', href: '/dashboard', icon: LayoutDashboard },
    { title: 'Numbers', href: '/numbers', icon: Smartphone },
    { title: 'Contacts', href: '/contacts', icon: Users },
    { title: 'Campaigns', href: '/campaigns', icon: Megaphone },
    { title: 'Live Chat', href: '/live-chat', icon: MessagesSquare },
    { title: 'Automation', href: '/automation', icon: Bot },
    { title: 'Developer', href: '/developer', icon: Code2 },
    { title: 'Billing', href: '/billing', icon: CreditCard },
    { title: 'Settings', href: '/settings', icon: Settings },
];
