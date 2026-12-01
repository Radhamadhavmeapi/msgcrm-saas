import { Search } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/hooks/use-trans';
import { formatPhone } from '@/lib/phone';

export type Picked = { id: number; name: string | null; phone: string; opted_out?: boolean };

/** Type-ahead contact picker (opted-out contacts are shown but cannot be picked). */
export function ContactSearch({ onPick, picked }: { onPick: (c: Picked) => void; picked: Picked[] }) {
    const { t } = useTrans();
    const [q, setQ] = useState('');
    const [results, setResults] = useState<Picked[]>([]);
    const [open, setOpen] = useState(false);

    useEffect(() => {
        if (!open) {
            return;
        }

        const ctrl = new AbortController();
        const id = setTimeout(() => {
            fetch(`/quick-send/contacts?q=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json' }, signal: ctrl.signal })
                .then((r) => r.json())
                .then((j) => setResults(j.data))
                .catch(() => undefined);
        }, 200);

        return () => {
            clearTimeout(id);
            ctrl.abort();
        };
    }, [q, open]);

    return (
        <div className="relative">
            <Search className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
            <Input
                value={q}
                onChange={(e) => setQ(e.target.value)}
                onFocus={() => setOpen(true)}
                onBlur={() => setTimeout(() => setOpen(false), 150)}
                placeholder={t('Search contacts by name or number')}
                className="pl-8"
                aria-label={t('Search contacts')}
                role="combobox"
                aria-expanded={open}
            />
            {open && results.length > 0 && (
                <ul role="listbox" className="absolute z-20 mt-1 max-h-64 w-full overflow-y-auto rounded-xl border bg-popover p-1 shadow-lg">
                    {results.map((c) => {
                        const already = picked.some((p) => p.id === c.id);

                        return (
                            <li key={c.id} role="option" aria-selected={already}>
                                <button
                                    type="button"
                                    disabled={already || c.opted_out}
                                    onMouseDown={(e) => e.preventDefault()}
                                    onClick={() => onPick(c)}
                                    className="flex w-full items-center justify-between gap-2 rounded-lg px-2.5 py-2 text-left text-sm hover:bg-accent disabled:opacity-50"
                                >
                                    <span className="truncate">{c.name || t('Unnamed')}</span>
                                    <span className="flex items-center gap-1.5 text-xs text-muted-foreground tabular">
                                        {c.opted_out && <Badge variant="destructive">{t('Opted out')}</Badge>}
                                        {formatPhone(c.phone)}
                                    </span>
                                </button>
                            </li>
                        );
                    })}
                </ul>
            )}
        </div>
    );
}

