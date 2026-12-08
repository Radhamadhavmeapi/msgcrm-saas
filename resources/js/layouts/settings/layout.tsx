import { Link, usePage } from '@inertiajs/react';
import { Info, Building2, Palette, ShieldAlert, ShieldCheck, Store, UserCog, Users, Bell, MessageCircle } from 'lucide-react';
import type { PropsWithChildren } from 'react';
import { PageBody, PageHeader } from '@/components/page-header';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useTrans } from '@/hooks/use-trans';
import type { NavItem } from '@/types';

export default function SettingsLayout({ children }: PropsWithChildren) {
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const { t } = useTrans();
    const { workspace } = usePage().props;

    const groups: { label: string; items: NavItem[] }[] = [
        ...(workspace
            ? [
                  {
                      label: 'Workspace',
                      items: [
                          { title: 'General', href: '/settings/workspace', icon: Building2 },
                          { title: 'Business details', href: '/settings/business', icon: Store },
                          { title: 'WhatsApp', href: '/settings/whatsapp', icon: MessageCircle },
                          { title: 'Members', href: '/settings/members', icon: Users },
                          { title: 'Safety', href: '/settings/safety', icon: ShieldAlert },
                      ],
                  },
              ]
            : []),
        {
            label: 'Account',
            items: [
                { title: 'Profile', href: '/settings/profile', icon: UserCog },
                { title: 'Security', href: '/settings/security', icon: ShieldCheck },
                { title: 'Notifications', href: '/settings/notifications', icon: Bell },
                { title: 'Appearance', href: '/settings/appearance', icon: Palette },
                { title: 'About', href: '/settings/about', icon: Info },
            ],
        },
    ];

    return (
        <PageBody>
            <PageHeader
                title={t('Settings')}
                description={t('Manage your workspace, team and account.')}
            />

            <div className="flex flex-col gap-6 lg:flex-row lg:gap-10">
                <aside className="lg:w-52 lg:shrink-0">
                    <nav
                        className="flex gap-4 overflow-x-auto pb-1 lg:flex-col lg:gap-5 lg:overflow-visible"
                        aria-label={t('Settings')}
                    >
                        {groups.map((group) => (
                            <div key={group.label} className="flex shrink-0 flex-col gap-1">
                                <p className="px-2 text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                    {t(group.label)}
                                </p>
                                <div className="flex gap-1 lg:flex-col">
                                    {group.items.map((item) => (
                                        <Link
                                            key={item.title}
                                            href={item.href}
                                            prefetch
                                            data-active={isCurrentOrParentUrl(item.href)}
                                            aria-current={isCurrentOrParentUrl(item.href) ? 'page' : undefined}
                                            className="nav-item flex items-center gap-2 rounded-lg px-2.5 py-1.5 text-sm whitespace-nowrap text-muted-foreground"
                                        >
                                            {item.icon && <item.icon className="size-4" />}
                                            {t(item.title)}
                                        </Link>
                                    ))}
                                </div>
                            </div>
                        ))}
                    </nav>
                </aside>

                <div className="min-w-0 flex-1 lg:max-w-2xl">
                    <section className="space-y-10">{children}</section>
                </div>
            </div>
        </PageBody>
    );
}
