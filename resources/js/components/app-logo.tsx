import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import { cn } from '@/lib/utils';

type BrandProps = { logo_url?: string | null; logo_dark_url?: string | null; logo_is_wordmark?: boolean; icon_url?: string | null; app_name?: string; stacked_url?: string | null; stacked_dark_url?: string | null };

/** Square mark: the platform icon, a reseller logo, or a neutral chat-bubble mark. */
export function LogoMark({ className = 'size-8' }: { className?: string }) {
    const brand = usePage().props.brand as BrandProps | undefined;

    if (brand?.logo_is_wordmark && brand.icon_url) {
        return <img src={brand.icon_url} alt="" className={cn(className, 'shrink-0 object-contain')} />;
    }
    if (brand?.logo_url) {
        // Reseller logo (one variant) or platform logo uploads.
        return (
            <>
                <img src={brand.logo_url} alt="" className={`${className} shrink-0 rounded-lg object-contain dark:hidden`} />
                <img src={brand.logo_dark_url ?? brand.logo_url} alt="" className={`${className} hidden shrink-0 rounded-lg object-contain dark:block`} />
            </>
        );
    }

    return (
        <div className={`${className} flex shrink-0 items-center justify-center rounded-[10px] bg-brand-gradient text-primary-foreground shadow-[0_6px_20px_-8px_var(--brand-from)]`}>
            <AppLogoIcon className="size-[58%]" />
        </div>
    );
}

/** Horizontal logo with the product name in the artwork (light / dark variants). */
export function Wordmark({ className = 'h-7' }: { className?: string }) {
    const brand = usePage().props.brand as BrandProps | undefined;

    return (
        <>
            <img src={brand?.logo_url ?? ''} alt={brand?.app_name ?? 'MsgCRM'} className={cn(className, 'w-auto max-w-full object-contain object-left dark:hidden')} />
            <img src={brand?.logo_dark_url ?? brand?.logo_url ?? ''} alt={brand?.app_name ?? 'MsgCRM'} className={cn(className, 'hidden w-auto max-w-full object-contain object-left dark:block')} />
        </>
    );
}

/** Icon above the name (login / sign-up). Falls back to the mark + name for resellers. */
export function StackedLogo({ className = 'h-28' }: { className?: string }) {
    const brand = usePage().props.brand as BrandProps | undefined;

    if (!brand?.stacked_url) {
        return (
            <span className="inline-flex items-center gap-2.5 text-lg font-semibold tracking-tight">
                <LogoMark className="size-10" />
                {brand?.app_name}
            </span>
        );
    }

    return (
        <>
            <img src={brand.stacked_url} alt={brand.app_name ?? 'MsgCRM'} className={cn(className, 'w-auto dark:hidden')} />
            <img src={brand.stacked_dark_url ?? brand.stacked_url} alt={brand.app_name ?? 'MsgCRM'} className={cn(className, 'hidden w-auto dark:block')} />
        </>
    );
}

/** Sidebar / header logo: wordmark (platform) or mark + name (resellers); icon only when the sidebar is collapsed. */
export default function AppLogo({ subtitle }: { subtitle?: ReactNode }) {
    const { brand, name } = usePage().props as { brand?: BrandProps; name?: string };

    if (brand?.logo_is_wordmark) {
        return (
            <>
                <LogoMark className="hidden size-8 group-data-[collapsible=icon]:block" />
                <div className="grid min-w-0 flex-1 gap-0.5 text-left text-sm leading-tight group-data-[collapsible=icon]:hidden">
                    <span className="block h-6">
                        <Wordmark className="h-6" />
                    </span>
                    {subtitle && <span className="truncate text-xs text-muted-foreground">{subtitle}</span>}
                </div>
            </>
        );
    }

    return (
        <>
            <LogoMark />
            <div className="ml-1 grid flex-1 text-left text-sm leading-tight">
                <span className="truncate font-semibold tracking-tight">{brand?.app_name ?? name}</span>
                {subtitle && <span className="truncate text-xs text-muted-foreground">{subtitle}</span>}
            </div>
        </>
    );
}
