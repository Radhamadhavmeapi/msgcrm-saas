import { Bold, Braces, Check, Code, Copy, Eye, EyeOff, Italic, RefreshCw, Search, Shuffle, Strikethrough, TriangleAlert } from 'lucide-react';
import type { KeyboardEvent, ReactNode } from 'react';
import { useCallback, useEffect, useId, useMemo, useRef, useState } from 'react';
import { EmojiPicker } from '@/components/messaging/emoji-picker';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/hooks/use-trans';
import { postJson } from '@/lib/http';
import { waFormat } from '@/lib/template';
import { cn } from '@/lib/utils';

/**
 * The one message box used everywhere a WhatsApp message is written: formatting toolbar, emoji,
 * variable chips + searchable "All variables" panel, "{{" autocomplete, spintax helper, unknown
 * variable warning and a live preview rendered by the server (the same renderer that sends).
 */

export type VariableItem = { key: string; label: string; description: string; example: string };
export type VariableGroup = { key: string; label: string; items: VariableItem[] };
type Catalog = { groups: VariableGroup[]; keys: string[] };

let catalogPromise: Promise<Catalog> | null = null;
export function loadVariableCatalog(): Promise<Catalog> {
    catalogPromise ??= fetch('/messaging/variables', { headers: { Accept: 'application/json' } })
        .then((r) => (r.ok ? r.json() : Promise.reject(r)))
        .catch(() => {
            catalogPromise = null;

            return { groups: [], keys: [] };
        });

    return catalogPromise;
}

function useCatalog(): Catalog | null {
    const [c, setC] = useState<Catalog | null>(null);
    useEffect(() => {
        let live = true;
        loadVariableCatalog().then((x) => live && setC(x));

        return () => {
            live = false;
        };
    }, []);

    return c;
}

export function usedVariables(text: string): string[] {
    return [...new Set([...text.matchAll(/\{\{\s*([a-z0-9_.]+)/gi)].map((m) => m[1]))];
}

/** Variables in the text that nothing fills ([] while the catalog loads). */
export function unknownVariables(text: string, keys: string[] | null, extra: string[] = [], prefixes: string[] = []): string[] {
    if (!keys || keys.length === 0) return [];
    const known = new Set([...keys, ...extra]);

    return usedVariables(text).filter((k) => !known.has(k) && !k.startsWith('flow.') && !prefixes.some((p) => k.startsWith(p)));
}

/**
 * Server-rendered text for a page's own preview (phone mock), using the first sample contact, so
 * previews everywhere come from the one renderer that sends.
 */
export function useServerPreview(text: string, body: Record<string, unknown> = {}): string {
    const [contactId, setContactId] = useState<number | null>(null);
    const [out, setOut] = useState('');
    const bodyKey = JSON.stringify(body);
    useEffect(() => {
        fetch('/messaging/sample-contacts', { headers: { Accept: 'application/json' } })
            .then((r) => (r.ok ? r.json() : []))
            .then((rows: { id: number }[]) => setContactId(rows[0]?.id ?? null))
            .catch(() => undefined);
    }, []);
    useEffect(() => {
        if (!text.trim()) {
            setOut('');

            return;
        }
        const h = setTimeout(() => {
            postJson<{ text: string }>('/messaging/preview', { ...JSON.parse(bodyKey), text, contact_id: contactId }).then((r) => r.ok && setOut(r.data.text));
        }, 350);

        return () => clearTimeout(h);
    }, [text, contactId, bodyKey]);

    return out;
}

const DEFAULT_CHIPS = ['first_name', 'name', 'greeting', 'business_name', 'phone', 'today'];
const USAGE_KEY = 'msgcrm.var-usage';

function readUsage(): Record<string, number> {
    try {
        return JSON.parse(localStorage.getItem(USAGE_KEY) ?? '{}') as Record<string, number>;
    } catch {
        return {};
    }
}

function bumpUsage(key: string) {
    try {
        const u = readUsage();
        u[key] = (u[key] ?? 0) + 1;
        localStorage.setItem(USAGE_KEY, JSON.stringify(u));
    } catch {
        // private mode: chips just stay at the defaults
    }
}

function token(key: string): string {
    return key === 'first_name' || key === 'name' ? `{{${key}|there}}` : `{{${key}}}`;
}

function CopyButton({ text, label }: { text: string; label: string }) {
    const [done, setDone] = useState(false);

    return (
        <button
            type="button"
            aria-label={label}
            title={label}
            className="rounded p-1 text-muted-foreground hover:bg-accent hover:text-foreground"
            onClick={(e) => {
                e.stopPropagation();
                navigator.clipboard?.writeText(text).then(() => {
                    setDone(true);
                    setTimeout(() => setDone(false), 1200);
                });
            }}
        >
            {done ? <Check className="size-3.5 text-emerald-500" /> : <Copy className="size-3.5" />}
        </button>
    );
}

function VariablesPanel({ groups, onInsert }: { groups: VariableGroup[]; onInsert: (key: string) => void }) {
    const { t } = useTrans();
    const [q, setQ] = useState('');
    const needle = q.trim().toLowerCase();
    const shown = groups
        .map((g) => ({ ...g, items: g.items.filter((i) => !needle || `${i.key} ${i.label} ${i.description}`.toLowerCase().includes(needle)) }))
        .filter((g) => g.items.length > 0);

    return (
        <div className="flex max-h-[28rem] flex-col">
            <div className="border-b p-2">
                <div className="relative">
                    <Search className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input autoFocus value={q} onChange={(e) => setQ(e.target.value)} placeholder={t('Search variables')} className="h-8 pl-8" aria-label={t('Search variables')} />
                </div>
                <p className="mt-2 rounded-md bg-muted/60 px-2 py-1.5 text-xs text-muted-foreground">
                    {t('Fallback: write')} <code className="font-mono text-foreground">{'{{first_name|there}}'}</code> {t('to send "there" when the contact has no name.')}{' '}
                    {t('Spintax: ')}<code className="font-mono text-foreground">{'{Hi|Hello|Namaste}'}</code> {t('picks one option at random for each message.')}
                </p>
            </div>
            <div className="overflow-y-auto p-1">
                {shown.length === 0 && <p className="p-4 text-center text-sm text-muted-foreground">{t('No variables match.')}</p>}
                {shown.map((g) => (
                    <div key={g.key} className="py-1">
                        <p className="px-2 pt-1 pb-1 text-[11px] font-semibold tracking-wide text-muted-foreground uppercase">{g.label}</p>
                        {g.items.map((i) => (
                            <div
                                key={i.key}
                                role="button"
                                tabIndex={0}
                                onClick={() => onInsert(i.key)}
                                onKeyDown={(e) => (e.key === 'Enter' || e.key === ' ') && (e.preventDefault(), onInsert(i.key))}
                                className="group flex cursor-pointer items-start gap-2 rounded-md px-2 py-1.5 hover:bg-accent focus-visible:bg-accent focus-visible:outline-none"
                            >
                                <div className="min-w-0 flex-1">
                                    <div className="flex flex-wrap items-baseline gap-x-2">
                                        <span className="text-sm font-medium">{i.label}</span>
                                        <code className="font-mono text-[11px] text-primary">{`{{${i.key}}}`}</code>
                                    </div>
                                    <p className="text-xs text-muted-foreground">{i.description}</p>
                                    <p className="truncate text-xs text-muted-foreground/80">
                                        {t('e.g.')} <span className="text-foreground/80">{i.example}</span>
                                    </p>
                                </div>
                                <CopyButton text={`{{${i.key}}}`} label={t('Copy')} />
                            </div>
                        ))}
                    </div>
                ))}
            </div>
        </div>
    );
}

function SpinHelper({ onInsert, text, previewBody }: { onInsert: (s: string) => void; text: string; previewBody: Record<string, unknown> }) {
    const { t } = useTrans();
    const [opts, setOpts] = useState('Hi, Hello, Namaste');
    const [variants, setVariants] = useState<string[] | null>(null);
    const [count, setCount] = useState(0);
    const hasSpin = /\{[^{}]*\|[^{}]*\}/.test(text.replace(/\{\{[^{}]*\}\}/g, ''));

    const load = () => {
        postJson<{ variants: string[]; spin_count: number }>('/messaging/preview', { ...previewBody, text }).then((r) => {
            if (r.ok) {
                setVariants(r.data.variants);
                setCount(r.data.spin_count);
            }
        });
    };

    return (
        <div className="grid gap-3 p-3">
            <div className="grid gap-1.5">
                <p className="text-sm font-medium">{t('Add a spin')}</p>
                <p className="text-xs text-muted-foreground">{t('Each message picks one option at random, so bulk messages don\'t all look the same.')}</p>
                <Input value={opts} onChange={(e) => setOpts(e.target.value)} aria-label={t('Options, separated by commas')} placeholder={t('Options, separated by commas')} />
                <Button
                    type="button"
                    size="sm"
                    onClick={() => {
                        const parts = opts.split(',').map((s) => s.trim()).filter(Boolean);
                        if (parts.length > 1) onInsert(`{${parts.join('|')}}`);
                    }}
                >
                    {t('Insert')}
                </Button>
            </div>
            <div className="grid gap-1.5 border-t pt-3">
                <div className="flex items-center justify-between">
                    <p className="text-sm font-medium">{t('Preview variants')}</p>
                    <Button type="button" variant="ghost" size="sm" className="h-7" onClick={load} disabled={!hasSpin}>
                        <RefreshCw className="size-3.5" />
                        {variants ? t('Spin again') : t('Show')}
                    </Button>
                </div>
                {!hasSpin && <p className="text-xs text-muted-foreground">{t('This message has no spin yet.')}</p>}
                {hasSpin && variants && (
                    <>
                        <p className="text-xs text-muted-foreground">{t('Up to :n different messages', { n: count.toLocaleString() })}</p>
                        <ul className="grid max-h-56 gap-1.5 overflow-y-auto">
                            {variants.map((v, i) => (
                                <li key={i} className="rounded-md bg-muted/60 px-2 py-1.5 text-xs whitespace-pre-wrap">
                                    {v}
                                </li>
                            ))}
                        </ul>
                    </>
                )}
            </div>
        </div>
    );
}

type SampleContact = { id: number; name: string | null; phone: string };

function PreviewPane({ text, body, empty }: { text: string; body: Record<string, unknown>; empty: string }) {
    const { t } = useTrans();
    const [contacts, setContacts] = useState<SampleContact[]>([]);
    const [contactId, setContactId] = useState<string>('');
    const [out, setOut] = useState<string>('');
    const [seed, setSeed] = useState(0);
    const bodyKey = JSON.stringify(body);

    useEffect(() => {
        fetch('/messaging/sample-contacts', { headers: { Accept: 'application/json' } })
            .then((r) => (r.ok ? r.json() : []))
            .then((rows: SampleContact[]) => {
                setContacts(rows);
                if (rows[0]) setContactId(String(rows[0].id));
            })
            .catch(() => setContacts([]));
    }, []);

    useEffect(() => {
        if (!text.trim()) {
            setOut('');

            return;
        }
        const h = setTimeout(() => {
            postJson<{ text: string }>('/messaging/preview', { ...JSON.parse(bodyKey), text, contact_id: contactId ? Number(contactId) : null }).then((r) => r.ok && setOut(r.data.text));
        }, 350);

        return () => clearTimeout(h);
    }, [text, contactId, bodyKey, seed]);

    return (
        <div className="grid gap-2 rounded-lg border bg-[#efeae2] p-3 dark:bg-[#0b141a]">
            <div className="flex items-center gap-2">
                <Select value={contactId || 'none'} onValueChange={(v) => setContactId(v === 'none' ? '' : v)}>
                    <SelectTrigger className="h-8 flex-1 bg-background/80 text-xs" aria-label={t('Preview as contact')}>
                        <SelectValue placeholder={t('Preview as…')} />
                    </SelectTrigger>
                    <SelectContent className="max-h-64">
                        <SelectItem value="none">{t('No contact (fallbacks)')}</SelectItem>
                        {contacts.map((c) => (
                            <SelectItem key={c.id} value={String(c.id)}>
                                {c.name || `+${c.phone}`}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <Button type="button" variant="ghost" size="icon" className="size-8" onClick={() => setSeed((s) => s + 1)} aria-label={t('Spin again')} title={t('Spin again')}>
                    <Shuffle className="size-4" />
                </Button>
            </div>
            <div className="ml-auto max-w-[92%] rounded-lg rounded-tr-none bg-[#d9fdd3] px-3 py-2 text-sm whitespace-pre-wrap text-[#111b21] shadow-sm dark:bg-[#005c4b] dark:text-[#e9edef]">
                {out ? <span dangerouslySetInnerHTML={{ __html: waFormat(out) }} /> : <span className="opacity-60">{empty}</span>}
            </div>
        </div>
    );
}

export type MessageEditorProps = {
    value?: string;
    defaultValue?: string;
    onChange?: (value: string) => void;
    name?: string;
    id?: string;
    rows?: number;
    maxLength?: number;
    required?: boolean;
    disabled?: boolean;
    'aria-label'?: string;
    /** Example shown under the box (stays visible while typing). */
    hint?: ReactNode;
    /** Show the live preview (default: closed, toggled from the toolbar). */
    preview?: boolean;
    /** Preview context. */
    numberId?: number | null;
    campaign?: { coupon_code?: string; offer_end_date?: string } | null;
    /** Extra variables this box fills (e.g. group welcome, flow answers). */
    extraVariables?: VariableItem[];
    extraGroupLabel?: string;
    /** Variable name prefixes this box fills at run time (e.g. "var." for flow answers). */
    knownPrefixes?: string[];
    /** Hide chips/toolbar extras for tight spaces (flow nodes). */
    compact?: boolean;
    className?: string;
    invalid?: boolean;
};

export function MessageEditor(props: MessageEditorProps) {
    const { t } = useTrans();
    const catalog = useCatalog();
    const autoId = useId();
    const id = props.id ?? `msg-${autoId}`;
    const [inner, setInner] = useState(props.defaultValue ?? '');
    const value = props.value ?? inner;
    const setValue = useCallback(
        (v: string) => {
            if (props.value === undefined) setInner(v);
            props.onChange?.(v);
        },
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [props.value, props.onChange],
    );
    const ref = useRef<HTMLTextAreaElement>(null);
    const [showPreview, setShowPreview] = useState(!!props.preview);
    const [varsOpen, setVarsOpen] = useState(false);
    const [spinOpen, setSpinOpen] = useState(false);
    const [ac, setAc] = useState<{ query: string; start: number; index: number } | null>(null);
    const [usage, setUsage] = useState<Record<string, number>>({});

    useEffect(() => setUsage(readUsage()), []);

    const groups = useMemo<VariableGroup[]>(() => {
        const base = catalog?.groups ?? [];

        return props.extraVariables?.length ? [{ key: 'extra', label: props.extraGroupLabel ?? t('This message'), items: props.extraVariables }, ...base] : base;
    }, [catalog, props.extraVariables, props.extraGroupLabel, t]);
    const allItems = useMemo(() => groups.flatMap((g) => g.items), [groups]);
    const extraKeys = useMemo(() => (props.extraVariables ?? []).map((v) => v.key), [props.extraVariables]);
    const unknown = unknownVariables(value, catalog?.keys ?? null, extraKeys, props.knownPrefixes);

    const chips = useMemo(() => {
        const keys = new Set(allItems.map((i) => i.key));
        const ranked = Object.entries(usage)
            .filter(([k]) => keys.has(k))
            .sort((a, b) => b[1] - a[1])
            .map(([k]) => k);
        const list = [...new Set([...extraKeys.slice(0, 2), ...ranked, ...DEFAULT_CHIPS])].filter((k) => keys.has(k)).slice(0, props.compact ? 4 : 6);

        return list.map((k) => allItems.find((i) => i.key === k)!).filter(Boolean);
    }, [allItems, usage, extraKeys, props.compact]);

    const replaceRange = (start: number, end: number, insert: string, caretOffset = insert.length) => {
        const next = value.slice(0, start) + insert + value.slice(end);
        setValue(next);
        requestAnimationFrame(() => {
            const el = ref.current;
            if (!el) return;
            el.focus();
            el.setSelectionRange(start + caretOffset, start + caretOffset);
        });
    };

    const insert = (text: string) => {
        const el = ref.current;
        const s = el?.selectionStart ?? value.length;
        const e = el?.selectionEnd ?? value.length;
        replaceRange(s, e, text);
    };

    const wrap = (mark: string) => {
        const el = ref.current;
        const s = el?.selectionStart ?? value.length;
        const e = el?.selectionEnd ?? value.length;
        const sel = value.slice(s, e);
        replaceRange(s, e, `${mark}${sel}${mark}`, sel ? sel.length + mark.length * 2 : mark.length);
    };

    const insertVariable = (key: string) => {
        bumpUsage(key);
        setUsage(readUsage());
        insert(token(key));
        setVarsOpen(false);
    };

    // "{{" autocomplete
    const matches = ac
        ? (() => {
              const q = ac.query.toLowerCase();
              const rank = (i: VariableItem) => (i.key.toLowerCase().startsWith(q) ? 0 : i.label.toLowerCase().startsWith(q) ? 1 : 2);

              return allItems
                  .filter((i) => `${i.key} ${i.label}`.toLowerCase().includes(q))
                  .sort((x, y) => rank(x) - rank(y))
                  .slice(0, 8);
          })()
        : [];
    const onTextChange = (v: string, caret: number) => {
        setValue(v);
        const m = /\{\{\s*([a-z0-9_.]*)$/i.exec(v.slice(0, caret));
        setAc(m ? { query: m[1], start: caret - m[0].length, index: 0 } : null);
    };
    const pick = (key: string) => {
        if (!ac) return;
        const el = ref.current;
        const caret = el?.selectionStart ?? value.length;
        // Also swallow "}}" already typed after the caret.
        const end = value.slice(caret, caret + 2) === '}}' ? caret + 2 : caret;
        bumpUsage(key);
        replaceRange(ac.start, end, `{{${key}}}`);
        setAc(null);
    };
    const onKeyDown = (e: KeyboardEvent<HTMLTextAreaElement>) => {
        if (!ac || matches.length === 0) return;
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            setAc({ ...ac, index: (ac.index + 1) % matches.length });
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            setAc({ ...ac, index: (ac.index - 1 + matches.length) % matches.length });
        } else if (e.key === 'Enter' || e.key === 'Tab') {
            e.preventDefault();
            pick(matches[ac.index].key);
        } else if (e.key === 'Escape') {
            e.preventDefault();
            setAc(null);
        }
    };

    const previewBody = { number_id: props.numberId ?? null, campaign: props.campaign ?? null, extra_keys: extraKeys };
    const tb = 'size-8';

    return (
        <div className={cn('grid gap-1.5', props.className)}>
            <div className={cn('overflow-visible rounded-md border bg-transparent shadow-xs focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/50 dark:bg-input/30', (props.invalid || unknown.length > 0) && 'border-amber-500/70')}>
                <div className="flex flex-wrap items-center gap-0.5 border-b px-1 py-0.5" role="toolbar" aria-label={t('Formatting')}>
                    <Button type="button" variant="ghost" size="icon" className={tb} aria-label={t('Bold')} title={t('Bold')} onClick={() => wrap('*')} disabled={props.disabled}>
                        <Bold className="size-4" />
                    </Button>
                    <Button type="button" variant="ghost" size="icon" className={tb} aria-label={t('Italic')} title={t('Italic')} onClick={() => wrap('_')} disabled={props.disabled}>
                        <Italic className="size-4" />
                    </Button>
                    <Button type="button" variant="ghost" size="icon" className={tb} aria-label={t('Strikethrough')} title={t('Strikethrough')} onClick={() => wrap('~')} disabled={props.disabled}>
                        <Strikethrough className="size-4" />
                    </Button>
                    <Button type="button" variant="ghost" size="icon" className={tb} aria-label={t('Monospace')} title={t('Monospace')} onClick={() => wrap('```')} disabled={props.disabled}>
                        <Code className="size-4" />
                    </Button>
                    <EmojiPicker onPick={insert} />
                    <span className="mx-0.5 h-5 w-px bg-border" />
                    <Popover open={varsOpen} onOpenChange={setVarsOpen}>
                        <PopoverTrigger asChild>
                            <Button type="button" variant="ghost" size="sm" className="h-8 gap-1 px-2" disabled={props.disabled}>
                                <Braces className="size-4" />
                                <span className="text-xs">{t('All variables')}</span>
                            </Button>
                        </PopoverTrigger>
                        <PopoverContent className="w-[min(24rem,calc(100vw-2rem))] p-0" align="start">
                            <VariablesPanel groups={groups} onInsert={insertVariable} />
                        </PopoverContent>
                    </Popover>
                    <Popover open={spinOpen} onOpenChange={setSpinOpen}>
                        <PopoverTrigger asChild>
                            <Button type="button" variant="ghost" size="sm" className="h-8 gap-1 px-2" disabled={props.disabled} title={t('Spintax: one option is picked at random for each recipient')}>
                                <Shuffle className="size-4" />
                                <span className="text-xs">{t('Spin')}</span>
                            </Button>
                        </PopoverTrigger>
                        <PopoverContent className="w-80 p-0" align="start">
                            <SpinHelper
                                text={value}
                                previewBody={previewBody}
                                onInsert={(s) => {
                                    insert(s);
                                    setSpinOpen(false);
                                }}
                            />
                        </PopoverContent>
                    </Popover>
                    <Button type="button" variant="ghost" size="sm" className="ml-auto h-8 gap-1 px-2" onClick={() => setShowPreview((s) => !s)} aria-pressed={showPreview}>
                        {showPreview ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
                        <span className="text-xs">{t('Preview')}</span>
                    </Button>
                </div>
                <div className="relative">
                    <Textarea
                        ref={ref}
                        id={id}
                        name={props.name}
                        rows={props.rows ?? 4}
                        maxLength={props.maxLength}
                        required={props.required}
                        disabled={props.disabled}
                        aria-label={props['aria-label']}
                        aria-invalid={props.invalid || unknown.length > 0 || undefined}
                        aria-autocomplete="list"
                        aria-expanded={!!ac && matches.length > 0}
                        aria-controls={`${id}-ac`}
                        value={value}
                        onChange={(e) => onTextChange(e.target.value, e.target.selectionStart)}
                        onKeyDown={onKeyDown}
                        onBlur={() => setTimeout(() => setAc(null), 150)}
                        className="rounded-none border-0 shadow-none focus-visible:ring-0 dark:bg-transparent"
                    />
                    {ac && matches.length > 0 && (
                        <ul id={`${id}-ac`} role="listbox" className="absolute inset-x-2 top-full z-50 mt-1 max-h-60 overflow-y-auto rounded-md border bg-popover p-1 text-popover-foreground shadow-lg">
                            {matches.map((m, i) => (
                                <li
                                    key={m.key}
                                    role="option"
                                    aria-selected={i === ac.index}
                                    onMouseDown={(e) => {
                                        e.preventDefault();
                                        pick(m.key);
                                    }}
                                    className={cn('flex cursor-pointer items-baseline gap-2 rounded px-2 py-1 text-sm', i === ac.index && 'bg-accent')}
                                >
                                    <code className="font-mono text-xs text-primary">{`{{${m.key}}}`}</code>
                                    <span className="truncate text-xs text-muted-foreground">
                                        {m.label} · {m.example}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
                {chips.length > 0 && (
                    <div className="flex flex-wrap items-center gap-1 border-t px-2 py-1.5">
                        {chips.map((c) => (
                            <span key={c.key} className="inline-flex items-center rounded-full border bg-muted/40 text-xs">
                                <button type="button" className="rounded-l-full py-0.5 pr-1 pl-2 hover:bg-accent" onClick={() => insertVariable(c.key)} title={`${c.description} ${t('e.g.')} ${c.example}`} disabled={props.disabled}>
                                    {c.label}
                                </button>
                                <CopyButton text={`{{${c.key}}}`} label={t('Copy :v', { v: `{{${c.key}}}` })} />
                            </span>
                        ))}
                    </div>
                )}
            </div>
            {props.hint && <p className="text-xs text-muted-foreground">{props.hint}</p>}
            {unknown.length > 0 && (
                <p className="flex items-start gap-1.5 text-xs text-amber-600 dark:text-amber-400" role="alert">
                    <TriangleAlert className="mt-0.5 size-3.5 shrink-0" />
                    <span>
                        {t('Unknown variable:')} {unknown.map((u) => `{{${u}}}`).join(', ')}. {t('It would be sent empty. Pick one from All variables or fix the spelling.')}
                    </span>
                </p>
            )}
            {showPreview && <PreviewPane text={value} body={previewBody} empty={t('Type a message to see the preview.')} />}
        </div>
    );
}
