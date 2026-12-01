import { usePage } from '@inertiajs/react';
import { Loader2, Sparkles } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { useTrans } from '@/hooks/use-trans';
import { firstError, postJson } from '@/lib/http';
import type { CurrentWorkspace } from '@/types';

/** AI writing assistant: rewrites the given text and hands the result back (hidden when AI is unavailable). */
export function AiAssistMenu({ text, onResult, onError }: { text: string; onResult: (t: string) => void; onError?: (m: string) => void }) {
    const { t } = useTrans();
    const ws = usePage().props.workspace as CurrentWorkspace | undefined;
    const [busy, setBusy] = useState(false);

    if (!ws?.ai) {
        return null;
    }

    const run = async (action: string, language?: string) => {
        if (!text.trim()) {
            onError?.(t('Write something first.'));

            return;
        }

        setBusy(true);
        const res = await postJson<{ text: string }>('/ai/assist', { action, text, language });
        setBusy(false);
        res.ok ? onResult(res.data.text) : onError?.(firstError(res.data, t('The AI could not help right now.')));
    };

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button type="button" variant="ghost" size="sm" className="h-8 text-ai" disabled={busy} aria-label={t('AI writing assistant')}>
                    {busy ? <Loader2 className="size-4 animate-spin" /> : <Sparkles className="size-4" />}
                    <span className="hidden sm:inline">{t('AI')}</span>
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start">
                <DropdownMenuLabel className="text-xs text-muted-foreground">{t('AI writing assistant')}</DropdownMenuLabel>
                <DropdownMenuItem onSelect={() => run('improve')}>{t('Improve')}</DropdownMenuItem>
                <DropdownMenuItem onSelect={() => run('shorten')}>{t('Make shorter')}</DropdownMenuItem>
                <DropdownMenuItem onSelect={() => run('friendly')}>{t('Friendlier')}</DropdownMenuItem>
                <DropdownMenuItem onSelect={() => run('formal')}>{t('More professional')}</DropdownMenuItem>
                <DropdownMenuItem onSelect={() => run('fix')}>{t('Fix spelling & grammar')}</DropdownMenuItem>
                <DropdownMenuSeparator />
                <DropdownMenuItem onSelect={() => run('hinglish')}>{t('Hinglish')}</DropdownMenuItem>
                <DropdownMenuItem onSelect={() => run('translate', 'Hindi')}>{t('Translate to Hindi')}</DropdownMenuItem>
                <DropdownMenuItem onSelect={() => run('translate', 'English')}>{t('Translate to English')}</DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
