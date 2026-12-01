import { usePage } from '@inertiajs/react';
import { Check, Copy, KeyRound } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useClipboard } from '@/hooks/use-clipboard';
import { useTrans } from '@/hooks/use-trans';

/** A generated password, shown exactly once (it is not stored anywhere). */
export function OncePassword() {
    const { once } = usePage().props;
    const [copied, copy] = useClipboard();
    const { t } = useTrans();

    if (!once?.generatedPassword) {
        return null;
    }

    return (
        <div role="status" className="flex flex-wrap items-center gap-3 rounded-2xl border-gradient p-4 glow">
            <KeyRound className="size-5 text-brand" />
            <div className="grid flex-1 gap-0.5">
                <span className="text-sm font-medium">{t('New password (shown once)')}</span>
                <code className="font-mono text-base tracking-wider">{once.generatedPassword}</code>
            </div>
            <Button variant="outline" size="sm" onClick={() => copy(once.generatedPassword!)}>
                {copied ? <Check /> : <Copy />}
                {copied ? t('Copied') : t('Copy')}
            </Button>
        </div>
    );
}
