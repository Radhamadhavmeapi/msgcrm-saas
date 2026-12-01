import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';

export function LogoMark({ className = 'size-8' }: { className?: string }) {
    const { brand } = usePage().props;

    return brand?.logo_url ? (
        <img src={brand.logo_url} alt="" className={`${className} shrink-0 rounded-lg object-contain`} />
    ) : (
        <div className={`${className} flex shrink-0 items-center justify-center rounded-[10px] bg-brand-gradient text-primary-foreground shadow-[0_6px_20px_-8px_var(--brand-from)]`}>
            <AppLogoIcon className="size-[58%]" />
        </div>
    );
}

export default function AppLogo({ subtitle }: { subtitle?: ReactNode }) {
    const { brand, name } = usePage().props;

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
