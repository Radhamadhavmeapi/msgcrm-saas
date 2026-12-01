import { Moon, Sun } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useAppearance } from '@/hooks/use-appearance';
import { useTrans } from '@/hooks/use-trans';

export function ThemeToggle() {
    const { resolvedAppearance, updateAppearance } = useAppearance();
    const { t } = useTrans();
    const dark = resolvedAppearance === 'dark';

    return (
        <Button
            variant="ghost"
            size="icon"
            className="rounded-full"
            onClick={() => updateAppearance(dark ? 'light' : 'dark')}
            aria-label={dark ? t('Switch to light mode') : t('Switch to dark mode')}
        >
            {dark ? <Sun className="size-[18px]" /> : <Moon className="size-[18px]" />}
        </Button>
    );
}
