import { Link, router, usePage } from '@inertiajs/react';
import {
    Check,
    FileDown,
    MessageCircleQuestion,
    Languages,
    LogOut,
    Monitor,
    Moon,
    Settings,
    ShieldCheck,
    Smartphone,
    Store,
    Sun,
    UserCog,
    LifeBuoy,
} from 'lucide-react';
import {
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuSub,
    DropdownMenuSubContent,
    DropdownMenuSubTrigger,
} from '@/components/ui/dropdown-menu';
import { PanelItem, usePanels } from '@/components/panel-switcher';
import { UserInfo } from '@/components/user-info';
import { useAppearance } from '@/hooks/use-appearance';
import type { Appearance } from '@/hooks/use-appearance';
import { useMobileNavigation } from '@/hooks/use-mobile-navigation';
import { useTrans } from '@/hooks/use-trans';
import type { User } from '@/types';

type Props = {
    user: User;
};

export function UserMenuContent({ user }: Props) {
    const cleanup = useMobileNavigation();
    const { access, locales, locale } = usePage().props;
    const { appearance, updateAppearance } = useAppearance();
    const { panels, current } = usePanels();
    const { t } = useTrans();

    const handleLogout = () => {
        cleanup();
        router.flushAll();
    };

    const themes: { value: Appearance; label: string; icon: typeof Sun }[] = [
        { value: 'light', label: 'Light', icon: Sun },
        { value: 'dark', label: 'Dark', icon: Moon },
        { value: 'system', label: 'System', icon: Monitor },
    ];

    return (
        <>
            <DropdownMenuLabel className="p-0 font-normal">
                <div className="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
                    <UserInfo user={user} showEmail={true} />
                </div>
            </DropdownMenuLabel>
            <DropdownMenuSeparator />
            {panels.length > 0 && (
                <>
                    <DropdownMenuGroup data-test="profile-panels">
                        <DropdownMenuLabel className="py-1 text-[11px] font-medium text-muted-foreground">{t('Switch panel')}</DropdownMenuLabel>
                        {panels.map((p) => (
                            <PanelItem key={p.key} panel={p} active={p.key === current} onSelect={cleanup} />
                        ))}
                    </DropdownMenuGroup>
                    <DropdownMenuSeparator />
                </>
            )}
            <DropdownMenuGroup>
                <DropdownMenuItem asChild>
                    <Link className="block w-full cursor-pointer" href="/settings/profile" prefetch onClick={cleanup}>
                        <UserCog className="mr-2" />
                        {t('Profile')}
                    </Link>
                </DropdownMenuItem>
                <DropdownMenuItem asChild>
                    <Link className="block w-full cursor-pointer" href="/settings" prefetch onClick={cleanup}>
                        <Settings className="mr-2" />
                        {t('Settings')}
                    </Link>
                </DropdownMenuItem>
                <DropdownMenuItem asChild>
                    <Link className="block w-full cursor-pointer" href="/exports" onClick={cleanup}>
                        <FileDown className="mr-2" />
                        {t('My exports')}
                    </Link>
                </DropdownMenuItem>
                {current === 'workspace' && (
                    <DropdownMenuItem asChild>
                        <Link className="block w-full cursor-pointer" href="/support" onClick={cleanup}>
                            <MessageCircleQuestion className="mr-2" />
                            {t('Contact support')}
                        </Link>
                    </DropdownMenuItem>
                )}
                <DropdownMenuItem asChild>
                    <a className="block w-full cursor-pointer" href="/app" onClick={cleanup} data-test="menu-get-app">
                        <Smartphone className="mr-2" />
                        {t('Get the app')}
                    </a>
                </DropdownMenuItem>
                <DropdownMenuItem asChild>
                    <Link className="block w-full cursor-pointer" href="/help" onClick={cleanup}>
                        <LifeBuoy className="mr-2" />
                        {t('Help centre')}
                    </Link>
                </DropdownMenuItem>
                {/* Single-panel staff (e.g. a reseller with no workspace) still reach their panel here. */}
                {panels.length === 0 && access?.reseller && current !== 'reseller' && (
                    <DropdownMenuItem asChild>
                        <Link className="block w-full cursor-pointer" href="/reseller" onClick={cleanup}>
                            <Store className="mr-2" />
                            {t('Reseller panel')}
                        </Link>
                    </DropdownMenuItem>
                )}
                {panels.length === 0 && access?.admin && current !== 'admin' && (
                    <DropdownMenuItem asChild>
                        <Link className="block w-full cursor-pointer" href="/admin" onClick={cleanup}>
                            <ShieldCheck className="mr-2" />
                            {t('Admin panel')}
                        </Link>
                    </DropdownMenuItem>
                )}
            </DropdownMenuGroup>
            <DropdownMenuSeparator />
            <DropdownMenuSub>
                <DropdownMenuSubTrigger>
                    <Moon className="mr-2 size-4 text-muted-foreground" />
                    {t('Theme')}
                </DropdownMenuSubTrigger>
                <DropdownMenuSubContent>
                    {themes.map(({ value, label, icon: Icon }) => (
                        <DropdownMenuItem key={value} onSelect={() => updateAppearance(value)}>
                            <Icon className="mr-2" />
                            {t(label)}
                            {appearance === value && <Check className="ml-auto" />}
                        </DropdownMenuItem>
                    ))}
                </DropdownMenuSubContent>
            </DropdownMenuSub>
            <DropdownMenuSub>
                <DropdownMenuSubTrigger>
                    <Languages className="mr-2 size-4 text-muted-foreground" />
                    {t('Language')}
                </DropdownMenuSubTrigger>
                <DropdownMenuSubContent>
                    {Object.entries(locales ?? {}).map(([code, label]) => (
                        <DropdownMenuItem
                            key={code}
                            onSelect={() => router.post('/locale', { locale: code }, { preserveScroll: true })}
                        >
                            {label}
                            {locale === code && <Check className="ml-auto" />}
                        </DropdownMenuItem>
                    ))}
                </DropdownMenuSubContent>
            </DropdownMenuSub>
            <DropdownMenuSeparator />
            <DropdownMenuItem asChild>
                <Link
                    className="block w-full cursor-pointer"
                    href="/logout"
                    method="post"
                    as="button"
                    onClick={handleLogout}
                    data-test="logout-button"
                >
                    <LogOut className="mr-2" />
                    {t('Log out')}
                </Link>
            </DropdownMenuItem>
        </>
    );
}
