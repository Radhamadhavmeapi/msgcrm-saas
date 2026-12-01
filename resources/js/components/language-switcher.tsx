import { router, usePage } from '@inertiajs/react';
import { Check, Languages } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { useTrans } from '@/hooks/use-trans';

export function LanguageSwitcher({ compact = true }: { compact?: boolean }) {
    const { locales, locale } = usePage().props;
    const { t } = useTrans();

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button variant="ghost" size={compact ? 'icon' : 'sm'} className="rounded-full" aria-label={t('Language')} data-test="language-switcher">
                    <Languages className="size-[18px]" />
                    {!compact && <span>{locales?.[locale]}</span>}
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="min-w-36">
                {Object.entries(locales ?? {}).map(([code, label]) => (
                    <DropdownMenuItem key={code} lang={code} onSelect={() => router.post('/locale', { locale: code }, { preserveScroll: true })}>
                        {label}
                        {locale === code && <Check className="ml-auto text-brand" />}
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
