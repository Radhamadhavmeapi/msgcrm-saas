import {
    LifeBuoy,
    Bot,
    KanbanSquare,
    ListTodo,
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
    RadioTower,
    UsersRound,
    Workflow,
    Zap,
} from 'lucide-react';
import type { NavGroup, NavItem } from '@/types';

/** The customer app's sidebar: exactly these sections, grouped. */
export const navGroups: NavGroup[] = [
    {
        label: 'Overview',
        items: [
            { title: 'Dashboard', href: '/dashboard', icon: LayoutDashboard },
            { title: 'My tasks', href: '/tasks', icon: ListTodo, module: 'contacts' },
        ],
    },
    {
        label: 'Messaging',
        items: [
            { title: 'Numbers', href: '/numbers', icon: Smartphone, module: 'numbers' },
            { title: 'Contacts', href: '/contacts', icon: Users, module: 'contacts' },
            { title: 'Pipeline', href: '/pipeline', icon: KanbanSquare, module: 'pipeline' },
            { title: 'Templates', href: '/templates', icon: LayoutTemplate, module: 'templates' },
            { title: 'Media', href: '/media', icon: HardDrive, module: 'templates' },
            { title: 'Quick Send', href: '/quick-send', icon: Zap, module: 'quick_send' },
            { title: 'Campaigns', href: '/campaigns', icon: Megaphone, module: 'campaigns' },
            { title: 'Live Chat', href: '/live-chat', icon: MessagesSquare, module: 'inbox' },
            { title: 'Groups', href: '/groups', icon: UsersRound, module: 'groups' },
            { title: 'Channels', href: '/channels', icon: RadioTower, module: 'groups' },
            { title: 'Links & QR', href: '/links', icon: Link2, module: 'links' },
        ],
    },
    {
        label: 'AI & automation',
        items: [
            { title: 'Automation', href: '/automation', icon: Bot, module: 'automation', tone: 'ai' },
            { title: 'Chatbot flows', href: '/flows', icon: Workflow, module: 'flows', tone: 'ai' },
            { title: 'AI assistant', href: '/ai', icon: Sparkles, module: 'ai', tone: 'ai' },
        ],
    },
    {
        label: 'Workspace',
        items: [
            { title: 'Reports', href: '/reports', icon: ChartNoAxesCombined, module: 'reports' },
            { title: 'Integrations', href: '/integrations', icon: Plug, module: 'integrations' },
            { title: 'Developer', href: '/developer', icon: Code2, module: 'developer' },
            { title: 'Billing', href: '/billing', icon: CreditCard, module: 'billing' },
            { title: 'Settings', href: '/settings', icon: Settings },
            { title: 'Help & Support', href: '/support', icon: LifeBuoy },
        ],
    },
];

export const mainNavItems: NavItem[] = navGroups.flatMap((g) => g.items);
