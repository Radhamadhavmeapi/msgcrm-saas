import {
    Bot,
    Code2,
    CreditCard,
    HardDrive,
    LayoutTemplate,
    Link2,
    LayoutDashboard,
    Megaphone,
    MessagesSquare,
    Plug,
    ChartNoAxesCombined,
    Settings,
    Smartphone,
    Sparkles,
    Users,
    UsersRound,
    Workflow,
    Zap,
} from 'lucide-react';
import type { NavGroup, NavItem } from '@/types';

/** The customer app's sidebar: exactly these sections, grouped. */
export const navGroups: NavGroup[] = [
    {
        label: 'Overview',
        items: [{ title: 'Dashboard', href: '/dashboard', icon: LayoutDashboard }],
    },
    {
        label: 'Messaging',
        items: [
            { title: 'Numbers', href: '/numbers', icon: Smartphone },
            { title: 'Contacts', href: '/contacts', icon: Users },
            { title: 'Templates', href: '/templates', icon: LayoutTemplate },
            { title: 'Media', href: '/media', icon: HardDrive },
            { title: 'Quick Send', href: '/quick-send', icon: Zap },
            { title: 'Campaigns', href: '/campaigns', icon: Megaphone },
            { title: 'Live Chat', href: '/live-chat', icon: MessagesSquare },
            { title: 'Groups', href: '/groups', icon: UsersRound },
            { title: 'Links & QR', href: '/links', icon: Link2 },
        ],
    },
    {
        label: 'AI & automation',
        items: [
            { title: 'Automation', href: '/automation', icon: Bot, tone: 'ai' },
            { title: 'Chatbot flows', href: '/flows', icon: Workflow, tone: 'ai' },
            { title: 'AI assistant', href: '/ai', icon: Sparkles, tone: 'ai' },
        ],
    },
    {
        label: 'Workspace',
        items: [
            { title: 'Reports', href: '/reports', icon: ChartNoAxesCombined },
            { title: 'Integrations', href: '/integrations', icon: Plug },
            { title: 'Developer', href: '/developer', icon: Code2 },
            { title: 'Billing', href: '/billing', icon: CreditCard },
            { title: 'Settings', href: '/settings', icon: Settings },
        ],
    },
];

export const mainNavItems: NavItem[] = navGroups.flatMap((g) => g.items);
