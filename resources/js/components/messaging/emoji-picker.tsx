import { Smile } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

const SETS: Record<string, string[]> = {
    smileys: ['😀', '😃', '😄', '😁', '😆', '😅', '😂', '🤣', '😊', '😇', '🙂', '😉', '😍', '🥰', '😘', '😋', '😎', '🤩', '🥳', '🤗', '🤔', '😮', '😢', '😭', '😡', '🙏', '👍', '👎', '👏', '🙌', '👋', '🤝', '💪', '✌️', '👌', '🤞'],
    hearts: ['❤️', '🧡', '💛', '💚', '💙', '💜', '🖤', '🤍', '💖', '💯', '✨', '⭐', '🌟', '🔥', '🎉', '🎊', '🎁', '🎈', '🪔', '🌸', '🌺', '🌹', '🌼', '🍀'],
    business: ['✅', '☑️', '❌', '⚠️', '📢', '📣', '💬', '📞', '📱', '💻', '📧', '📅', '⏰', '⏳', '📍', '🏠', '🏪', '🛒', '🛍️', '💰', '💳', '🧾', '📦', '🚚', '🏷️', '💸', '📈', '📊', '🔔', '🔗', '👉', '👇', '➡️', '🆕', '🆓', '🔝'],
    food: ['🍬', '🍭', '🍫', '🍰', '🎂', '🧁', '🍩', '🍪', '☕', '🍵', '🥤', '🍕', '🍔', '🍟', '🌮', '🍛', '🍚', '🥗', '🍎', '🍊', '🥭', '🍌', '🍇', '🥥'],
};

/** Small built-in emoji picker (no external data), inserts at the caret via onPick. */
export function EmojiPicker({ onPick }: { onPick: (emoji: string) => void }) {
    const { t } = useTrans();
    const [tab, setTab] = useState('smileys');
    const labels: Record<string, string> = { smileys: '😀', hearts: '❤️', business: '📢', food: '🍬' };

    return (
        <Popover>
            <PopoverTrigger asChild>
                <Button type="button" variant="ghost" size="icon" className="size-8" aria-label={t('Insert emoji')}>
                    <Smile className="size-4" />
                </Button>
            </PopoverTrigger>
            <PopoverContent className="w-72 p-2" align="start">
                <div role="tablist" className="mb-2 flex gap-1 border-b pb-2">
                    {Object.keys(SETS).map((k) => (
                        <button key={k} type="button" role="tab" aria-selected={tab === k} onClick={() => setTab(k)} className={cn('rounded-md px-2 py-1 text-base', tab === k && 'bg-accent')}>
                            {labels[k]}
                        </button>
                    ))}
                </div>
                <div className="grid grid-cols-8 gap-0.5">
                    {SETS[tab].map((e) => (
                        <button key={e} type="button" onClick={() => onPick(e)} className="rounded-md p-1 text-xl leading-none hover:bg-accent" aria-label={e}>
                            {e}
                        </button>
                    ))}
                </div>
            </PopoverContent>
        </Popover>
    );
}
