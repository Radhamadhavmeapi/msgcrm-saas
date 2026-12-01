import { usePage } from '@inertiajs/react';
import AppLogoIcon from '@/components/app-logo-icon';

export default function AppLogo({ subtitle }: { subtitle?: string }) {
    const { brand, name } = usePage().props;
    const appName = brand?.app_name ?? name;

    return (
        <>
            {brand?.logo_url ? (
                <img
                    src={brand.logo_url}
                    alt=""
                    className="size-8 shrink-0 rounded-md object-contain"
                />
            ) : (
                <div className="flex aspect-square size-8 shrink-0 items-center justify-center rounded-lg bg-sidebar-primary text-sidebar-primary-foreground shadow-sm">
                    <AppLogoIcon className="size-[18px]" />
                </div>
            )}
            <div className="ml-1 grid flex-1 text-left text-sm leading-tight">
                <span className="truncate font-semibold">{appName}</span>
                {subtitle && (
                    <span className="truncate text-xs text-muted-foreground">
                        {subtitle}
                    </span>
                )}
            </div>
        </>
    );
}
