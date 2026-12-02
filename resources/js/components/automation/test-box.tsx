import { FlaskConical, Info, Play } from 'lucide-react';
import type { FormEvent } from 'react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { useTrans } from '@/hooks/use-trans';
import { firstError, postJson } from '@/lib/http';
import { waFormat } from '@/lib/template';
import type { AutomationProps } from './shared';
import { Field, numberLabel, SelectBox, stepTypeLabel } from './shared';

type Result = {
    number: { id: number; name: string };
    flow: { id: number; name: string } | null;
    rules: { id: number; name: string; actions: { type: string; label?: string | null; text?: string | null; skipped?: string }[] }[];
    stopped: boolean;
    fallback: { kind: string; text: string } | null;
    note: string | null;
};

function Bubble({ text }: { text: string }) {
    return <div className="max-w-full rounded-lg rounded-tr-none bg-[#d9fdd3] px-3 py-2 text-sm whitespace-pre-wrap text-[#111b21] dark:bg-[#005c4b] dark:text-[#e9edef]" dangerouslySetInnerHTML={{ __html: waFormat(text) }} />;
}

/** "Test it": shows which rule fires and the rendered reply. Never sends anything. */
export function TestBox({ p }: { p: AutomationProps }) {
    const { t } = useTrans();
    const [message, setMessage] = useState('What is the price?');
    const [event, setEvent] = useState('message');
    const [contactId, setContactId] = useState('');
    const [numberId, setNumberId] = useState(p.numbers[0] ? String(p.numbers[0].id) : '');
    const [contacts, setContacts] = useState<{ id: number; name: string | null; phone: string }[]>([]);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [result, setResult] = useState<Result | null>(null);

    useEffect(() => {
        fetch('/messaging/sample-contacts', { headers: { Accept: 'application/json' } })
            .then((r) => (r.ok ? r.json() : []))
            .then(setContacts)
            .catch(() => setContacts([]));
    }, []);

    const run = async (e: FormEvent) => {
        e.preventDefault();
        setBusy(true);
        setError(null);
        const r = await postJson<Result>('/automation/test', { message, event, contact_id: contactId ? Number(contactId) : null, number_id: numberId ? Number(numberId) : null });
        setBusy(false);
        if (r.ok) setResult(r.data);
        else setError(firstError(r.data, t('Could not run the test.')));
    };

    const fallbackLabel: Record<string, string> = { welcome: t('Welcome message'), away: t('Away message'), holiday: t('Holiday message'), ai: t('AI auto-reply') };

    return (
        <section className="grid content-start gap-3 rounded-2xl border bg-card/80 p-4 shadow-soft lg:sticky lg:top-4">
            <header>
                <h2 className="flex items-center gap-2 font-semibold">
                    <FlaskConical className="size-4 text-brand" />
                    {t('Test it')}
                </h2>
                <p className="text-xs text-muted-foreground">{t('See which rule fires and what it replies. Nothing is sent.')}</p>
            </header>
            <form onSubmit={run} className="grid gap-3">
                <Field label={t('Pretend this happened')}>
                    <SelectBox label={t('Pretend this happened')} value={event} onChange={setEvent} options={[{ value: 'message', label: t('A message arrives') }, { value: 'first_message', label: t('A new contact\'s first message') }, { value: 'resolved', label: t('The chat is resolved') }]} />
                </Field>
                {event !== 'resolved' && (
                    <Field label={t('Sample message')} htmlFor="test-msg">
                        <Input id="test-msg" value={message} onChange={(e) => setMessage(e.target.value)} placeholder={t('e.g. menu')} />
                    </Field>
                )}
                <Field label={t('As contact')}>
                    <SelectBox label={t('As contact')} value={contactId || 'none'} onChange={(v) => setContactId(v === 'none' ? '' : v)} options={[{ value: 'none', label: t('Unknown contact') }, ...contacts.map((c) => ({ value: String(c.id), label: c.name || `+${c.phone}` }))]} />
                </Field>
                {p.numbers.length > 1 && (
                    <Field label={t('On number')}>
                        <SelectBox label={t('On number')} value={numberId} onChange={setNumberId} options={p.numbers.map((n) => ({ value: String(n.id), label: numberLabel(n) }))} />
                    </Field>
                )}
                <Button type="submit" variant="outline" disabled={busy || p.numbers.length === 0}>
                    {busy ? <Spinner /> : <Play className="size-4" />}
                    {t('Run test')}
                </Button>
                {p.numbers.length === 0 && <p className="text-xs text-muted-foreground">{t('Connect a WhatsApp number to test rules.')}</p>}
                {error && <p className="text-sm text-destructive">{error}</p>}
            </form>

            {result && (
                <div className="grid gap-3 border-t pt-3" aria-live="polite">
                    {result.flow && (
                        <p className="rounded-lg bg-muted/60 p-2 text-sm">
                            {t('Flow :name starts.', { name: result.flow.name })}
                        </p>
                    )}
                    {result.rules.map((r, i) => (
                        <div key={r.id} className="grid gap-2">
                            <p className="text-sm font-medium">
                                <span className="mr-1.5 inline-grid size-5 place-items-center rounded-full bg-emerald-500/15 text-xs text-emerald-600 dark:text-emerald-400">{i + 1}</span>
                                {t('Rule “:name” fires', { name: r.name })}
                            </p>
                            <ul className="grid gap-1.5 pl-6">
                                {r.actions.map((a, j) => (
                                    <li key={j} className="grid gap-1 text-xs">
                                        <span className={a.skipped ? 'text-muted-foreground line-through' : 'text-muted-foreground'}>
                                            {stepTypeLabel(a.type, t)}
                                            {a.label ? `: ${a.label}` : ''}
                                        </span>
                                        {a.skipped && <span className="text-amber-600 dark:text-amber-400">{a.skipped}</span>}
                                        {a.text && !a.skipped && <Bubble text={a.text} />}
                                    </li>
                                ))}
                            </ul>
                        </div>
                    ))}
                    {result.stopped && <p className="text-xs text-muted-foreground">{t('The last rule stops the others (and welcome / away).')}</p>}
                    {result.fallback && (
                        <div className="grid gap-1.5">
                            <p className="text-sm font-medium">{fallbackLabel[result.fallback.kind] ?? result.fallback.kind}</p>
                            <Bubble text={result.fallback.text} />
                        </div>
                    )}
                    {result.note && (
                        <p className="flex items-start gap-1.5 text-sm text-muted-foreground">
                            <Info className="mt-0.5 size-4 shrink-0" />
                            {result.note}
                        </p>
                    )}
                </div>
            )}
        </section>
    );
}
