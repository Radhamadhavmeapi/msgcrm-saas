import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { CalendarClock, ImageIcon, LayoutTemplate, Paperclip, Search, Send, Smartphone, Users, X, Zap } from 'lucide-react';
import type { FormEvent } from 'react';
import { useEffect, useMemo, useState } from 'react';
import { CampaignProgress, CampaignStatus } from '@/components/campaigns/campaign-status';
import { AiAssistMenu } from '@/components/ai/ai-assist-menu';
import { EmojiPicker } from '@/components/messaging/emoji-picker';
import type { MediaItem } from '@/components/messaging/media-picker';
import { MediaPicker } from '@/components/messaging/media-picker';
import { WhatsAppPreview } from '@/components/messaging/whatsapp-preview';
import InputError from '@/components/input-error';
import { relativeTime } from '@/components/numbers/number-card';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import type { CampaignCard } from '@/hooks/use-campaign-live';
import { useCampaignsLive } from '@/hooks/use-campaign-live';
import { useTrans } from '@/hooks/use-trans';
import { formatPhone } from '@/lib/phone';
import { renderTemplate, SAMPLE_VARS } from '@/lib/template';
import { cn } from '@/lib/utils';
import type { CurrentWorkspace } from '@/types';

type Num = { id: number; name: string | null; phone: string | null; status: string };
type Tpl = { id: number; name: string; type: string; body: string | null; payload: Record<string, any>; media: MediaItem | null };
type Picked = { id: number; name: string | null; phone: string; opted_out?: boolean };

type Props = {
    numbers: Num[];
    templates: Tpl[];
    segments: { id: number; name: string; type: string }[];
    recent: CampaignCard[];
    prefill: { template_id: number | null; contact_id: number | null };
    prefillContact: Picked | null;
    timezone: string;
    max: number;
};

function ContactSearch({ onPick, picked }: { onPick: (c: Picked) => void; picked: Picked[] }) {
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

export default function QuickSend({ numbers, templates, segments, recent, prefill, prefillContact, timezone, max }: Props) {
    const { t, locale } = useTrans();
    const workspace = usePage().props.workspace as CurrentWorkspace | undefined;
    const live = useCampaignsLive(workspace?.id, recent, ['recent']);
    const connected = numbers.filter((n) => n.status === 'connected');
    const [picked, setPicked] = useState<Picked[]>(prefillContact ? [prefillContact] : []);
    const [mode, setMode] = useState<'template' | 'text'>(prefill.template_id ? 'template' : 'text');
    const [media, setMedia] = useState<MediaItem | null>(null);
    const [pickMedia, setPickMedia] = useState(false);
    const [later, setLater] = useState(false);
    const form = useForm({
        number_id: connected[0] ? String(connected[0].id) : '',
        phones: '',
        segment_id: '',
        template_id: prefill.template_id ? String(prefill.template_id) : '',
        text: '',
        schedule_at: '',
    });
    const errors = form.errors as Record<string, string | undefined>;
    const tpl = templates.find((x) => String(x.id) === form.data.template_id);
    const pastedCount = form.data.phones.split(/[\r\n,;\t]+/).filter((p) => p.replace(/\D/g, '').length >= 8).length;
    const count = picked.length + pastedCount;

    const preview = useMemo(() => {
        if (mode === 'template' && tpl) {
            return { type: tpl.type, text: renderTemplate(tpl.body, SAMPLE_VARS, () => 0), media: tpl.media, location: tpl.payload, contact: tpl.payload, poll: { question: tpl.payload.question, options: tpl.payload.options, selectable: tpl.payload.selectable } };
        }

        return { type: media ? media.kind : 'text', text: renderTemplate(form.data.text, SAMPLE_VARS, () => 0), media };
    }, [mode, tpl, media, form.data.text]);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({
            number_id: d.number_id,
            contact_ids: picked.map((p) => p.id),
            phones: d.phones,
            segment_id: d.segment_id || null,
            template_id: mode === 'template' ? d.template_id || null : null,
            text: mode === 'text' ? d.text : null,
            media_id: mode === 'text' ? (media?.id ?? null) : null,
            schedule_at: later ? d.schedule_at || null : null,
        }) as unknown as typeof d);
        form.post('/quick-send');
    };

    return (
        <>
            <Head title={t('Quick Send')} />
            <PageBody>
                <PageHeader icon={Zap} tone="emerald" title={t('Quick Send')} description={t('Send a message to a few people right now, or schedule it. For larger audiences use Campaigns.')} />
                {connected.length === 0 && (
                    <div className="rounded-2xl border border-[color-mix(in_oklab,var(--tile-amber)_45%,transparent)] bg-[color-mix(in_oklab,var(--tile-amber)_10%,transparent)] p-4 text-sm">
                        {t('No connected number. Messages will wait until one is connected.')}{' '}
                        <Link href="/numbers" className="font-medium underline">
                            {t('Connect a number')}
                        </Link>
                    </div>
                )}
                <form onSubmit={submit} className="grid gap-8 lg:grid-cols-[1fr_360px]">
                    <div className="grid content-start gap-6">
                        <section className="grid gap-3 rounded-2xl border bg-card/80 p-5 shadow-soft">
                            <h2 className="flex items-center gap-2 font-medium">
                                <Smartphone className="size-4 text-brand" />
                                {t('From')}
                            </h2>
                            <Select value={form.data.number_id} onValueChange={(v) => form.setData('number_id', v)}>
                                <SelectTrigger aria-label={t('Send from number')}>
                                    <SelectValue placeholder={t('Choose a number')} />
                                </SelectTrigger>
                                <SelectContent>
                                    {numbers.map((n) => (
                                        <SelectItem key={n.id} value={String(n.id)}>
                                            {(n.name || t('Number')) + (n.phone ? ` · ${formatPhone(n.phone)}` : '')} {n.status !== 'connected' && `(${t('not connected')})`}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.number_id} />
                        </section>

                        <section className="grid gap-3 rounded-2xl border bg-card/80 p-5 shadow-soft">
                            <h2 className="flex items-center justify-between gap-2 font-medium">
                                <span className="flex items-center gap-2">
                                    <Users className="size-4 text-brand" />
                                    {t('To')}
                                </span>
                                <span className={cn('text-xs tabular', count > max ? 'text-destructive-foreground' : 'text-muted-foreground')}>{t(':count of :max recipients', { count, max })}</span>
                            </h2>
                            <ContactSearch picked={picked} onPick={(c) => setPicked((p) => [...p, c])} />
                            {picked.length > 0 && (
                                <ul className="flex flex-wrap gap-1.5">
                                    {picked.map((c) => (
                                        <li key={c.id} className="inline-flex items-center gap-1 rounded-full border bg-surface/60 py-0.5 pr-1 pl-2.5 text-xs">
                                            {c.name || formatPhone(c.phone)}
                                            <button type="button" onClick={() => setPicked((p) => p.filter((x) => x.id !== c.id))} className="rounded-full p-0.5 hover:bg-accent" aria-label={t('Remove :name', { name: c.name || c.phone })}>
                                                <X className="size-3" />
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                            )}
                            <div className="grid gap-2">
                                <Label htmlFor="phones" className="text-xs text-muted-foreground">
                                    {t('Or paste numbers (one per line or comma separated)')}
                                </Label>
                                <Textarea id="phones" rows={3} value={form.data.phones} onChange={(e) => form.setData('phones', e.target.value)} placeholder={'98765 43210\n+91 91234 56789'} className="font-mono text-sm" />
                            </div>
                            {segments.length > 0 && (
                                <div className="grid gap-2">
                                    <Label className="text-xs text-muted-foreground">{t('Or a whole segment')}</Label>
                                    <Select value={form.data.segment_id || 'none'} onValueChange={(v) => form.setData('segment_id', v === 'none' ? '' : v)}>
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="none">{t('No segment')}</SelectItem>
                                            {segments.map((s) => (
                                                <SelectItem key={s.id} value={String(s.id)}>
                                                    {s.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                            )}
                            <InputError message={errors.recipients} />
                            <p className="text-xs text-muted-foreground">{t('Opted-out contacts are skipped automatically.')}</p>
                        </section>

                        <section className="grid gap-3 rounded-2xl border bg-card/80 p-5 shadow-soft">
                            <div className="flex items-center justify-between gap-2">
                                <h2 className="font-medium">{t('Message')}</h2>
                                <div role="tablist" className="inline-flex rounded-lg border p-0.5 text-sm">
                                    {(['text', 'template'] as const).map((m) => (
                                        <button key={m} type="button" role="tab" aria-selected={mode === m} onClick={() => setMode(m)} className={cn('rounded-md px-3 py-1', mode === m && 'bg-accent font-medium')}>
                                            {m === 'text' ? t('Write') : t('Template')}
                                        </button>
                                    ))}
                                </div>
                            </div>
                            {mode === 'template' ? (
                                templates.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">
                                        {t('No templates yet.')}{' '}
                                        <Link href="/templates/create" className="text-brand underline">
                                            {t('Create one')}
                                        </Link>
                                    </p>
                                ) : (
                                    <Select value={form.data.template_id} onValueChange={(v) => form.setData('template_id', v)}>
                                        <SelectTrigger aria-label={t('Template')}>
                                            <LayoutTemplate className="size-4 text-muted-foreground" />
                                            <SelectValue placeholder={t('Choose a template')} />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {templates.map((x) => (
                                                <SelectItem key={x.id} value={String(x.id)}>
                                                    {x.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                )
                            ) : (
                                <>
                                    <div className="overflow-hidden rounded-xl border focus-within:ring-2 focus-within:ring-ring">
                                        <Textarea
                                            value={form.data.text}
                                            onChange={(e) => form.setData('text', e.target.value)}
                                            rows={5}
                                            className="rounded-none border-0 shadow-none focus-visible:ring-0"
                                            placeholder={t('Hi {{first_name|there}}, …')}
                                            aria-label={t('Message')}
                                        />
                                        <div className="flex items-center gap-1 border-t bg-surface-2/50 px-1.5 py-1">
                                            <EmojiPicker onPick={(e) => form.setData('text', form.data.text + e)} />
                                            <AiAssistMenu text={form.data.text} onResult={(x) => form.setData('text', x)} onError={(m) => form.setError('text', m)} />
                                            <Button type="button" variant="ghost" size="sm" className="h-8" onClick={() => setPickMedia(true)}>
                                                <Paperclip className="size-4" />
                                                {t('Attach')}
                                            </Button>
                                            {media && (
                                                <span className="inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-xs">
                                                    <ImageIcon className="size-3" />
                                                    <span className="max-w-40 truncate">{media.name}</span>
                                                    <button type="button" onClick={() => setMedia(null)} aria-label={t('Remove')}>
                                                        <X className="size-3" />
                                                    </button>
                                                </span>
                                            )}
                                            <span className="ml-auto text-xs text-muted-foreground tabular">{form.data.text.length}/4096</span>
                                        </div>
                                    </div>
                                    <p className="text-xs text-muted-foreground">{t('Variables like {{first_name|there}} and spintax {Hi|Hello} work here too.')}</p>
                                </>
                            )}
                            <InputError message={errors.text ?? errors.template_id} />
                        </section>

                        <section className="grid gap-3 rounded-2xl border bg-card/80 p-5 shadow-soft">
                            <label className="flex items-center justify-between gap-2">
                                <span className="flex items-center gap-2 font-medium">
                                    <CalendarClock className="size-4 text-brand" />
                                    {t('Schedule for later')}
                                </span>
                                <Switch checked={later} onCheckedChange={setLater} />
                            </label>
                            {later && (
                                <div className="grid gap-2">
                                    <Input type="datetime-local" value={form.data.schedule_at} onChange={(e) => form.setData('schedule_at', e.target.value)} aria-label={t('Send at')} required />
                                    <p className="text-xs text-muted-foreground">{t('Time zone: :tz', { tz: timezone })}</p>
                                    <InputError message={errors.schedule_at} />
                                </div>
                            )}
                        </section>

                        <div className="flex items-center justify-end gap-3">
                            <span className="text-xs text-muted-foreground">{t('Sent with a random 5–15 second gap between messages.')}</span>
                            <Button type="submit" variant="gradient" size="lg" disabled={form.processing || count === 0 && !form.data.segment_id || count > max}>
                                {form.processing ? <Spinner /> : <Send />}
                                {later ? t('Schedule') : t('Send now')}
                            </Button>
                        </div>
                    </div>

                    <aside className="grid h-fit gap-6 lg:sticky lg:top-6">
                        <WhatsAppPreview content={preview} />
                        {live.length > 0 && (
                            <section className="grid gap-2">
                                <h2 className="text-sm font-medium">{t('Recent quick sends')}</h2>
                                <ul className="grid gap-2">
                                    {live.map((c) => (
                                        <li key={c.id}>
                                            <Link href={`/campaigns/${c.id}`} className="grid gap-2 rounded-xl border bg-card/80 p-3 text-sm hover:bg-accent/50">
                                                <span className="flex items-center justify-between gap-2">
                                                    <span className="truncate">{relativeTime(c.created_at, locale)}</span>
                                                    <CampaignStatus c={c} />
                                                </span>
                                                <CampaignProgress c={c} />
                                                <span className="text-xs text-muted-foreground tabular">{t(':sent of :total sent · :read read', { sent: c.sent, total: c.total, read: c.read })}</span>
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        )}
                    </aside>
                </form>
            </PageBody>
            <MediaPicker open={pickMedia} onOpenChange={setPickMedia} kinds={['image', 'video', 'audio', 'document']} onPick={setMedia} />
        </>
    );
}

QuickSend.layout = { breadcrumbs: [{ title: 'Quick Send', href: '/quick-send' }] };
