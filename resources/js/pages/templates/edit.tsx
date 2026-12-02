import { Head, Link, useForm } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, BarChart3, Bold, Braces, ExternalLink, FileText, ImageIcon, Italic, List, MapPin, Mic, MessageSquareText, Plus, Reply, Shuffle, Strikethrough, Trash2, UserRound, Video, X } from 'lucide-react';
import type { FormEvent } from 'react';
import { useMemo, useRef, useState } from 'react';
import { AiAssistMenu } from '@/components/ai/ai-assist-menu';
import { EmojiPicker } from '@/components/messaging/emoji-picker';
import type { MediaItem } from '@/components/messaging/media-picker';
import { KIND_ICON, MediaPicker } from '@/components/messaging/media-picker';
import { WhatsAppPreview } from '@/components/messaging/whatsapp-preview';
import InputError from '@/components/input-error';
import { PageBody } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/hooks/use-trans';
import { formatBytes, INTERACTIVE_TYPES, renderTemplate, SAMPLE_VARS } from '@/lib/template';
import type { InteractivePayload } from '@/lib/template';
import { cn } from '@/lib/utils';

type Template = { id: number; name: string; type: string; body: string | null; payload: Record<string, any>; media: MediaItem | null };

type Prefill = { name: string; type: string; body: string | null; payload: Record<string, unknown>; media: null; media_type: string | null };
type Props = { template: Template | null; type: string; types: string[]; fields: { key: string; label: string }[]; prefill?: Prefill | null };

const TYPE_ICON: Record<string, typeof FileText> = { text: MessageSquareText, image: ImageIcon, video: Video, audio: Mic, document: FileText, location: MapPin, contact: UserRound, poll: BarChart3, buttons: Reply, cta: ExternalLink, list: List };
type CtaButton = { type: 'url' | 'call'; title: string; url: string; phone: string };
type Section = { title: string; rows: { title: string; description: string }[] };

export default function TemplateEdit({ template, type, types, fields, prefill = null }: Props) {
    // A gallery template with a media placeholder opens here prefilled; saving creates the copy.
    const src = (template ?? prefill) as Template | null;
    const { t } = useTrans();
    const [picking, setPicking] = useState(false);
    const [media, setMedia] = useState<MediaItem | null>(src?.media ?? null);
    const [seed, setSeed] = useState(0);
    const area = useRef<HTMLTextAreaElement>(null);
    const p = src?.payload ?? {};
    const form = useForm({
        name: src?.name ?? '',
        type: src?.type ?? type,
        body: src?.body ?? '',
        media_id: src?.media?.id ?? (null as number | null),
        lat: String(p.lat ?? ''),
        lng: String(p.lng ?? ''),
        loc_name: String(p.name ?? ''),
        address: String(p.address ?? ''),
        contact_name: String(p.name ?? ''),
        contact_phone: String(p.phone ?? ''),
        question: String(p.question ?? ''),
        options: (p.options as string[] | undefined) ?? ['', ''],
        multi: Number(p.selectable ?? 1) !== 1,
        ia_header: String(p.header ?? ''),
        ia_footer: String(p.footer ?? ''),
        reply_buttons: src?.type === 'buttons' ? ((p.buttons as { title: string }[]) ?? []).map((b) => b.title) : ['', ''],
        cta_buttons: src?.type === 'cta' ? ((p.buttons as CtaButton[]) ?? []).map((b) => ({ type: b.type, title: b.title, url: b.url ?? '', phone: b.phone ? `+${b.phone}` : '' })) : ([{ type: 'url', title: '', url: '', phone: '' }] as CtaButton[]),
        list_button: String(p.button_text ?? ''),
        sections: src?.type === 'list' ? ((p.sections as Section[]) ?? []).map((x) => ({ title: x.title ?? '', rows: x.rows.map((r) => ({ title: r.title, description: r.description ?? '' })) })) : ([{ title: '', rows: [{ title: '', description: '' }, { title: '', description: '' }] }] as Section[]),
    });
    const d = form.data;
    const isMedia = ['image', 'video', 'audio', 'document'].includes(d.type);
    const isInteractive = (INTERACTIVE_TYPES as readonly string[]).includes(d.type);
    const hasBody = d.type === 'text' || isInteractive || (isMedia && d.type !== 'audio');
    const labels: Record<string, string> = { text: t('Text'), image: t('Image'), video: t('Video'), audio: t('Audio'), document: t('Document'), location: t('Location'), contact: t('Contact card'), poll: t('Poll'), buttons: t('Reply buttons'), cta: t('Link / call buttons'), list: t('List') };
    const interactivePayload = (x: typeof d): InteractivePayload => ({
        header: x.ia_header.trim() || undefined,
        footer: x.ia_footer.trim() || undefined,
        ...(x.type === 'buttons' ? { buttons: x.reply_buttons.map((b) => ({ title: b.trim() })).filter((b) => b.title) } : {}),
        ...(x.type === 'cta' ? { buttons: x.cta_buttons.filter((b) => b.title.trim()).map((b) => (b.type === 'url' ? { type: 'url' as const, title: b.title.trim(), url: b.url.trim() } : { type: 'call' as const, title: b.title.trim(), phone: b.phone.trim() })) } : {}),
        ...(x.type === 'list' ? { button_text: x.list_button.trim(), sections: x.sections.map((sec) => ({ title: sec.title.trim(), rows: sec.rows.filter((r) => r.title.trim()).map((r) => ({ title: r.title.trim(), description: r.description.trim() })) })).filter((sec) => sec.rows.length) } : {}),
    });
    const vars = useMemo(() => ({ ...SAMPLE_VARS, ...Object.fromEntries(fields.map((f) => [`custom.${f.key}`, f.label])) }), [fields]);

    const insert = (before: string, after = '') => {
        const el = area.current;
        const start = el?.selectionStart ?? d.body.length;
        const end = el?.selectionEnd ?? d.body.length;
        const next = d.body.slice(0, start) + before + d.body.slice(start, end) + after + d.body.slice(end);
        form.setData('body', next);
        requestAnimationFrame(() => {
            el?.focus();
            el?.setSelectionRange(start + before.length, end + before.length);
        });
    };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((x) => {
            const payload =
                x.type === 'location'
                    ? { lat: x.lat, lng: x.lng, name: x.loc_name || null, address: x.address || null }
                    : x.type === 'contact'
                      ? { name: x.contact_name, phone: x.contact_phone }
                      : x.type === 'poll'
                        ? { question: x.question, options: x.options.map((o) => o.trim()).filter(Boolean), selectable: x.multi ? 0 : 1 }
                        : (INTERACTIVE_TYPES as readonly string[]).includes(x.type)
                          ? interactivePayload(x)
                          : null;

            return { name: x.name, type: x.type, body: hasBody ? x.body : null, media_id: isMedia ? x.media_id : null, payload } as unknown as typeof x;
        });
        template ? form.patch(`/templates/${template.id}`) : form.post('/templates');
    };

    // eslint-disable-next-line react-hooks/exhaustive-deps
    const preview = useMemo(() => {
        let n = seed;
        const rnd = (max: number) => (seed === 0 ? 0 : (n = (n * 9301 + 49297) % 233280) % (max + 1));

        return {
            type: d.type,
            text: renderTemplate(d.body, vars, rnd),
            media,
            location: { lat: d.lat, lng: d.lng, name: d.loc_name, address: d.address },
            contact: { name: d.contact_name, phone: d.contact_phone },
            poll: { question: renderTemplate(d.question, vars, rnd), options: d.options, selectable: d.multi ? 0 : 1 },
            interactive: interactivePayload(d),
        };
    }, [d, media, vars, seed]);
    const errors = form.errors as Record<string, string | undefined>;

    return (
        <>
            <Head title={template ? t('Edit template') : t('New template')} />
            <PageBody>
                <Link href="/templates" className="inline-flex w-fit items-center gap-1 text-sm text-muted-foreground hover:text-foreground">
                    <ArrowLeft className="size-4" />
                    {t('Templates')}
                </Link>
                {prefill && (
                    <div className="flex items-start gap-3 rounded-xl border border-[color-mix(in_oklab,var(--primary)_35%,transparent)] bg-[color-mix(in_oklab,var(--primary)_8%,transparent)] p-3 text-sm" data-test="gallery-prefill">
                        <ImageIcon className="mt-0.5 size-4 shrink-0 text-brand" />
                        <span>{t('From the gallery: choose your :media below, check the text, then save to add it to your templates.', { media: t(prefill.media_type ?? 'image') })}</span>
                    </div>
                )}
                <form onSubmit={submit} className="grid gap-8 lg:grid-cols-[1fr_380px]">
                    <div className="grid content-start gap-6">
                        <div className="flex flex-wrap items-end gap-3">
                            <div className="grid flex-1 gap-2">
                                <Label htmlFor="tpl-name">{t('Template name')}</Label>
                                <Input id="tpl-name" value={d.name} onChange={(e) => form.setData('name', e.target.value)} placeholder={t('e.g. Diwali offer')} required className="h-11 text-base" />
                                <InputError message={errors.name} />
                            </div>
                        </div>

                        <fieldset>
                            <legend className="mb-2 text-sm font-medium">{t('Message type')}</legend>
                            <div role="radiogroup" className="grid grid-cols-4 gap-2 sm:grid-cols-8">
                                {types.filter((ty) => !(INTERACTIVE_TYPES as readonly string[]).includes(ty)).map((ty) => {
                                    const Icon = TYPE_ICON[ty];
                                    const on = d.type === ty;

                                    return (
                                        <button
                                            key={ty}
                                            type="button"
                                            role="radio"
                                            aria-checked={on}
                                            onClick={() => {
                                                form.setData('type', ty);

                                                if (media && media.kind !== ty) {
                                                    setMedia(null);
                                                    form.setData((x) => ({ ...x, type: ty, media_id: null }));
                                                }
                                            }}
                                            className={cn(
                                                'flex flex-col items-center gap-1.5 rounded-xl border px-2 py-3 text-xs transition-colors',
                                                on ? 'border-[color-mix(in_oklab,var(--primary)_55%,transparent)] bg-[color-mix(in_oklab,var(--primary)_10%,transparent)] font-medium text-brand' : 'text-muted-foreground hover:bg-accent',
                                            )}
                                        >
                                            <Icon className="size-5" />
                                            {labels[ty]}
                                        </button>
                                    );
                                })}
                            </div>
                            <p className="mt-4 mb-2 flex items-center gap-2 text-sm font-medium">
                                {t('Interactive')}
                                <Badge variant="warning">{t('Beta')}</Badge>
                            </p>
                            <div role="radiogroup" aria-label={t('Interactive (beta)')} className="grid grid-cols-3 gap-2 sm:grid-cols-6">
                                {types.filter((ty) => (INTERACTIVE_TYPES as readonly string[]).includes(ty)).map((ty) => {
                                    const Icon = TYPE_ICON[ty];
                                    const on = d.type === ty;

                                    return (
                                        <button
                                            key={ty}
                                            type="button"
                                            role="radio"
                                            aria-checked={on}
                                            onClick={() => form.setData((x) => ({ ...x, type: ty, media_id: null }))}
                                            className={cn(
                                                'flex flex-col items-center gap-1.5 rounded-xl border border-dashed px-2 py-3 text-xs transition-colors',
                                                on ? 'border-[color-mix(in_oklab,var(--tile-amber)_60%,transparent)] bg-[color-mix(in_oklab,var(--tile-amber)_12%,transparent)] font-medium' : 'text-muted-foreground hover:bg-accent',
                                            )}
                                        >
                                            <Icon className="size-5" />
                                            {labels[ty]}
                                        </button>
                                    );
                                })}
                            </div>
                        </fieldset>

                        {isInteractive && (
                            <div role="note" className="grid gap-2 rounded-xl border border-[color-mix(in_oklab,var(--tile-amber)_45%,transparent)] bg-[color-mix(in_oklab,var(--tile-amber)_10%,transparent)] p-4 text-sm">
                                <p className="flex items-center gap-2 font-medium">
                                    <AlertTriangle className="size-4 text-warning" />
                                    {t('Interactive messages may not display on all devices')}
                                </p>
                                <p className="text-muted-foreground">
                                    {t('Your numbers are linked devices, and WhatsApp does not show buttons and lists from linked devices on every phone. So we always send a plain-text version too (numbered options, links and phone numbers in the text): everyone sees the content, some people see it twice.')}
                                </p>
                                <p className="flex flex-wrap items-center gap-2">
                                    <span>{t('For choices, WhatsApp Polls are the reliable option (recommended).')}</span>
                                    <Button type="button" size="sm" variant="outline" onClick={() => form.setData((x) => ({ ...x, type: 'poll', question: x.question || x.body, options: x.type === 'buttons' && x.reply_buttons.some(Boolean) ? [...x.reply_buttons.filter(Boolean), ...(x.reply_buttons.filter(Boolean).length < 2 ? [''] : [])] : x.options }))}>
                                        <BarChart3 className="size-3.5" />
                                        {t('Use a poll instead')}
                                    </Button>
                                </p>
                            </div>
                        )}

                        {isMedia && (
                            <div className="grid gap-2">
                                <Label>{labels[d.type]}</Label>
                                {media ? (
                                    <div className="flex items-center gap-3 rounded-xl border bg-card/80 p-3">
                                        <span className="flex size-14 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-surface-2">
                                            {media.thumb_url ? <img src={media.thumb_url} alt="" className="size-full object-cover" /> : (() => { const I = KIND_ICON[media.kind]; return <I className="size-6 text-muted-foreground" />; })()}
                                        </span>
                                        <span className="min-w-0 flex-1">
                                            <span className="block truncate text-sm font-medium">{media.name}</span>
                                            <span className="text-xs text-muted-foreground">{formatBytes(media.size)}</span>
                                        </span>
                                        <Button type="button" variant="outline" size="sm" onClick={() => setPicking(true)}>
                                            {t('Change')}
                                        </Button>
                                        <Button type="button" variant="ghost" size="icon" className="size-8" aria-label={t('Remove')} onClick={() => { setMedia(null); form.setData('media_id', null); }}>
                                            <X className="size-4" />
                                        </Button>
                                    </div>
                                ) : (
                                    <button type="button" onClick={() => setPicking(true)} className="flex items-center justify-center gap-2 rounded-xl border-2 border-dashed px-4 py-8 text-sm text-muted-foreground hover:bg-accent/50">
                                        <Plus className="size-4" />
                                        {t('Choose from media library')}
                                    </button>
                                )}
                                <InputError message={errors.media_id} />
                            </div>
                        )}

                        {hasBody && (
                            <div className="grid gap-2">
                                <div className="flex items-end justify-between gap-2">
                                    <Label htmlFor="tpl-body">{d.type === 'text' || isInteractive ? t('Message') : t('Caption (optional)')}</Label>
                                    <span className={cn('text-xs tabular', d.body.length > (d.type === 'text' ? 4096 : 1024) ? 'text-destructive-foreground' : 'text-muted-foreground')}>
                                        {d.body.length}/{d.type === 'text' ? 4096 : 1024}
                                    </span>
                                </div>
                                <div className="overflow-hidden rounded-xl border bg-card/80 focus-within:ring-2 focus-within:ring-ring">
                                    <div className="flex flex-wrap items-center gap-0.5 border-b bg-surface-2/60 px-1.5 py-1">
                                        <Button type="button" variant="ghost" size="icon" className="size-8" aria-label={t('Bold')} onClick={() => insert('*', '*')}>
                                            <Bold className="size-4" />
                                        </Button>
                                        <Button type="button" variant="ghost" size="icon" className="size-8" aria-label={t('Italic')} onClick={() => insert('_', '_')}>
                                            <Italic className="size-4" />
                                        </Button>
                                        <Button type="button" variant="ghost" size="icon" className="size-8" aria-label={t('Strikethrough')} onClick={() => insert('~', '~')}>
                                            <Strikethrough className="size-4" />
                                        </Button>
                                        <EmojiPicker onPick={(e) => insert(e)} />
                                        <AiAssistMenu text={d.body} onResult={(x) => form.setData('body', x)} onError={(m) => form.setError('body', m)} />
                                        <DropdownMenu>
                                            <DropdownMenuTrigger asChild>
                                                <Button type="button" variant="ghost" size="sm" className="h-8">
                                                    <Braces className="size-4" />
                                                    {t('Variable')}
                                                </Button>
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent align="start">
                                                {[
                                                    ['name', t('Full name')],
                                                    ['first_name', t('First name')],
                                                    ['phone', t('Phone')],
                                                    ['email', t('Email')],
                                                    ['company', t('Company')],
                                                    ['date', t("Today's date")],
                                                ].map(([k, l]) => (
                                                    <DropdownMenuItem key={k} onSelect={() => insert(`{{${k}|${k === 'first_name' || k === 'name' ? t('there') : ''}}}`.replace('|}}', '}}'))}>
                                                        {l}
                                                        <code className="ml-auto pl-3 text-[11px] text-muted-foreground">{`{{${k}}}`}</code>
                                                    </DropdownMenuItem>
                                                ))}
                                                {fields.length > 0 && (
                                                    <>
                                                        <DropdownMenuSeparator />
                                                        <DropdownMenuLabel className="text-xs text-muted-foreground">{t('Custom fields')}</DropdownMenuLabel>
                                                        {fields.map((f) => (
                                                            <DropdownMenuItem key={f.key} onSelect={() => insert(`{{custom.${f.key}}}`)}>
                                                                {f.label}
                                                            </DropdownMenuItem>
                                                        ))}
                                                    </>
                                                )}
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                        <Button type="button" variant="ghost" size="sm" className="h-8" onClick={() => insert('{Hi|Hello|Namaste}')} title={t('Spintax: one option is picked at random for each recipient')}>
                                            <Shuffle className="size-4" />
                                            {t('Spintax')}
                                        </Button>
                                    </div>
                                    <Textarea
                                        ref={area}
                                        id="tpl-body"
                                        value={d.body}
                                        onChange={(e) => form.setData('body', e.target.value)}
                                        rows={8}
                                        className="resize-y rounded-none border-0 bg-transparent shadow-none focus-visible:ring-0"
                                        placeholder={t('{Hi|Hello} {{first_name|there}}, our Diwali offer is live! 🎉')}
                                    />
                                </div>
                                <p className="text-xs text-muted-foreground">
                                    {t('Use {{name|fallback}} for personal details and {option one|option two} so each message reads a little differently.')}
                                </p>
                                <InputError message={errors.body} />
                            </div>
                        )}

                        {d.type === 'location' && (
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="lat">{t('Latitude')}</Label>
                                    <Input id="lat" inputMode="decimal" value={d.lat} onChange={(e) => form.setData('lat', e.target.value)} placeholder="19.0760" />
                                    <InputError message={errors['payload.lat']} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="lng">{t('Longitude')}</Label>
                                    <Input id="lng" inputMode="decimal" value={d.lng} onChange={(e) => form.setData('lng', e.target.value)} placeholder="72.8777" />
                                    <InputError message={errors['payload.lng']} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="locname">{t('Place name')}</Label>
                                    <Input id="locname" value={d.loc_name} onChange={(e) => form.setData('loc_name', e.target.value)} placeholder={t('e.g. Patel Sweets, Andheri')} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="addr">{t('Address')}</Label>
                                    <Input id="addr" value={d.address} onChange={(e) => form.setData('address', e.target.value)} />
                                </div>
                                <p className="text-xs text-muted-foreground sm:col-span-2">{t('Tip: in Google Maps, right-click a place to copy its latitude and longitude.')}</p>
                            </div>
                        )}

                        {d.type === 'contact' && (
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="cname">{t('Contact name')}</Label>
                                    <Input id="cname" value={d.contact_name} onChange={(e) => form.setData('contact_name', e.target.value)} />
                                    <InputError message={errors['payload.name']} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="cphone">{t('Phone number')}</Label>
                                    <Input id="cphone" inputMode="tel" value={d.contact_phone} onChange={(e) => form.setData('contact_phone', e.target.value)} placeholder="+91 98765 43210" />
                                    <InputError message={errors['payload.phone']} />
                                </div>
                            </div>
                        )}

                        {d.type === 'poll' && (
                            <div className="grid gap-4">
                                <div className="grid gap-2">
                                    <Label htmlFor="q">{t('Question')}</Label>
                                    <Input id="q" value={d.question} onChange={(e) => form.setData('question', e.target.value)} placeholder={t('Which sweet should we make for Diwali?')} />
                                    <InputError message={errors['payload.question']} />
                                </div>
                                <div className="grid gap-2">
                                    <Label>{t('Options')}</Label>
                                    {d.options.map((o, i) => (
                                        <div key={i} className="flex gap-2">
                                            <Input value={o} onChange={(e) => form.setData('options', d.options.map((x, j) => (j === i ? e.target.value : x)))} aria-label={t('Option :n', { n: i + 1 })} />
                                            <Button type="button" variant="ghost" size="icon" disabled={d.options.length <= 2} onClick={() => form.setData('options', d.options.filter((_, j) => j !== i))} aria-label={t('Remove')}>
                                                <Trash2 className="size-4" />
                                            </Button>
                                        </div>
                                    ))}
                                    {d.options.length < 12 && (
                                        <Button type="button" variant="outline" size="sm" className="w-fit" onClick={() => form.setData('options', [...d.options, ''])}>
                                            <Plus className="size-3.5" />
                                            {t('Add option')}
                                        </Button>
                                    )}
                                    <InputError message={errors['payload.options'] ?? Object.entries(errors).find(([k]) => k.startsWith('payload.options.'))?.[1]} />
                                </div>
                                <label className="flex items-center gap-2 text-sm">
                                    <Switch checked={d.multi} onCheckedChange={(v) => form.setData('multi', v)} />
                                    {t('Allow more than one answer')}
                                </label>
                            </div>
                        )}

                        {isInteractive && (
                            <div className="grid gap-4">
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="grid gap-2">
                                        <Label htmlFor="ia-header">{t('Header (optional)')}</Label>
                                        <Input id="ia-header" maxLength={60} value={d.ia_header} onChange={(e) => form.setData('ia_header', e.target.value)} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="ia-footer">{t('Footer (optional)')}</Label>
                                        <Input id="ia-footer" maxLength={60} value={d.ia_footer} onChange={(e) => form.setData('ia_footer', e.target.value)} placeholder={t('e.g. Patel Sweets, Andheri')} />
                                    </div>
                                </div>
                                {d.type === 'buttons' && (
                                    <div className="grid gap-2">
                                        <Label>{t('Buttons (up to 3)')}</Label>
                                        {d.reply_buttons.map((b, i) => (
                                            <div key={i} className="flex gap-2">
                                                <Input maxLength={25} value={b} onChange={(e) => form.setData('reply_buttons', d.reply_buttons.map((x, j) => (j === i ? e.target.value : x)))} aria-label={t('Button :n', { n: i + 1 })} placeholder={i === 0 ? t('e.g. Yes, book it') : ''} />
                                                <Button type="button" variant="ghost" size="icon" disabled={d.reply_buttons.length <= 1} onClick={() => form.setData('reply_buttons', d.reply_buttons.filter((_, j) => j !== i))} aria-label={t('Remove')}>
                                                    <Trash2 className="size-4" />
                                                </Button>
                                            </div>
                                        ))}
                                        {d.reply_buttons.length < 3 && (
                                            <Button type="button" variant="outline" size="sm" className="w-fit" onClick={() => form.setData('reply_buttons', [...d.reply_buttons, ''])}>
                                                <Plus className="size-3.5" />
                                                {t('Add button')}
                                            </Button>
                                        )}
                                        <p className="text-xs text-muted-foreground">{t('Replies arrive as normal messages (the button text, or the number from the text version) and work with keyword rules and chatbot menus.')}</p>
                                    </div>
                                )}
                                {d.type === 'cta' && (
                                    <div className="grid gap-3">
                                        <Label>{t('Buttons (up to 2)')}</Label>
                                        {d.cta_buttons.map((b, i) => {
                                            const set = (patch: Partial<CtaButton>) => form.setData('cta_buttons', d.cta_buttons.map((x, j) => (j === i ? { ...x, ...patch } : x)));

                                            return (
                                                <div key={i} className="grid gap-2 rounded-xl border p-3 sm:grid-cols-[8rem_1fr_1fr_auto]">
                                                    <Select value={b.type} onValueChange={(v) => set({ type: v as CtaButton['type'] })}>
                                                        <SelectTrigger aria-label={t('Button type')}>
                                                            <SelectValue />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            <SelectItem value="url">{t('Open link')}</SelectItem>
                                                            <SelectItem value="call">{t('Call')}</SelectItem>
                                                        </SelectContent>
                                                    </Select>
                                                    <Input maxLength={25} value={b.title} onChange={(e) => set({ title: e.target.value })} placeholder={b.type === 'url' ? t('e.g. Order online') : t('e.g. Call the shop')} aria-label={t('Button text')} />
                                                    {b.type === 'url' ? (
                                                        <Input type="url" value={b.url} onChange={(e) => set({ url: e.target.value })} placeholder="https://" aria-label={t('Link')} />
                                                    ) : (
                                                        <Input type="tel" value={b.phone} onChange={(e) => set({ phone: e.target.value })} placeholder="+91 98765 43210" aria-label={t('Phone number')} />
                                                    )}
                                                    <Button type="button" variant="ghost" size="icon" disabled={d.cta_buttons.length <= 1} onClick={() => form.setData('cta_buttons', d.cta_buttons.filter((_, j) => j !== i))} aria-label={t('Remove')}>
                                                        <Trash2 className="size-4" />
                                                    </Button>
                                                </div>
                                            );
                                        })}
                                        {d.cta_buttons.length < 2 && (
                                            <Button type="button" variant="outline" size="sm" className="w-fit" onClick={() => form.setData('cta_buttons', [...d.cta_buttons, { type: 'call', title: '', url: '', phone: '' }])}>
                                                <Plus className="size-3.5" />
                                                {t('Add button')}
                                            </Button>
                                        )}
                                    </div>
                                )}
                                {d.type === 'list' && (
                                    <div className="grid gap-3">
                                        <div className="grid gap-2 sm:max-w-xs">
                                            <Label htmlFor="list-btn">{t('Menu button text')}</Label>
                                            <Input id="list-btn" maxLength={20} value={d.list_button} onChange={(e) => form.setData('list_button', e.target.value)} placeholder={t('e.g. View menu')} />
                                        </div>
                                        {d.sections.map((sec, si) => {
                                            const setSec = (patch: Partial<Section>) => form.setData('sections', d.sections.map((x, j) => (j === si ? { ...x, ...patch } : x)));

                                            return (
                                                <div key={si} className="grid gap-2 rounded-xl border p-3">
                                                    <div className="flex gap-2">
                                                        <Input maxLength={24} value={sec.title} onChange={(e) => setSec({ title: e.target.value })} placeholder={t('Section title (optional)')} aria-label={t('Section title')} />
                                                        <Button type="button" variant="ghost" size="icon" disabled={d.sections.length <= 1} onClick={() => form.setData('sections', d.sections.filter((_, j) => j !== si))} aria-label={t('Remove section')}>
                                                            <Trash2 className="size-4" />
                                                        </Button>
                                                    </div>
                                                    {sec.rows.map((r, ri) => (
                                                        <div key={ri} className="grid gap-2 sm:grid-cols-[1fr_1.4fr_auto]">
                                                            <Input maxLength={24} value={r.title} onChange={(e) => setSec({ rows: sec.rows.map((x, j) => (j === ri ? { ...x, title: e.target.value } : x)) })} placeholder={t('Option')} aria-label={t('Option :n', { n: ri + 1 })} />
                                                            <Input maxLength={72} value={r.description} onChange={(e) => setSec({ rows: sec.rows.map((x, j) => (j === ri ? { ...x, description: e.target.value } : x)) })} placeholder={t('Description (optional)')} aria-label={t('Description')} />
                                                            <Button type="button" variant="ghost" size="icon" disabled={sec.rows.length <= 1} onClick={() => setSec({ rows: sec.rows.filter((_, j) => j !== ri) })} aria-label={t('Remove')}>
                                                                <Trash2 className="size-4" />
                                                            </Button>
                                                        </div>
                                                    ))}
                                                    <Button type="button" variant="outline" size="sm" className="w-fit" disabled={d.sections.reduce((n, x) => n + x.rows.length, 0) >= 10} onClick={() => setSec({ rows: [...sec.rows, { title: '', description: '' }] })}>
                                                        <Plus className="size-3.5" />
                                                        {t('Add option')}
                                                    </Button>
                                                </div>
                                            );
                                        })}
                                        <Button type="button" variant="ghost" size="sm" className="w-fit" disabled={d.sections.reduce((n, x) => n + x.rows.length, 0) >= 10} onClick={() => form.setData('sections', [...d.sections, { title: '', rows: [{ title: '', description: '' }] }])}>
                                            <Plus className="size-3.5" />
                                            {t('Add section')}
                                        </Button>
                                        <p className="text-xs text-muted-foreground">{t('Up to 10 options in total.')}</p>
                                    </div>
                                )}
                                <InputError message={Object.entries(errors).find(([k]) => k.startsWith('payload.'))?.[1]} />
                            </div>
                        )}

                        <div className="flex gap-2 border-t pt-6">
                            <Button type="submit" variant="gradient" disabled={form.processing}>
                                {form.processing && <Spinner />}
                                {t('Save template')}
                            </Button>
                            <Button type="button" variant="ghost" asChild>
                                <Link href="/templates">{t('Cancel')}</Link>
                            </Button>
                        </div>
                    </div>

                    <aside className="grid h-fit gap-3 lg:sticky lg:top-6">
                        <div className="flex items-center justify-between">
                            <h2 className="text-sm font-medium">{t('Live preview')}</h2>
                            {/\{[^{}]*\|[^{}]*\}/.test(d.body.replace(/\{\{[^}]*\}\}/g, '')) && (
                                <Button type="button" variant="ghost" size="sm" onClick={() => setSeed((s) => s + 1)}>
                                    <Shuffle className="size-3.5" />
                                    {t('Another variation')}
                                </Button>
                            )}
                        </div>
                        <WhatsAppPreview content={preview} />
                        <p className="text-center text-xs text-muted-foreground">{t('Preview uses a sample contact (Asha Sharma).')}</p>
                    </aside>
                </form>
            </PageBody>
            <MediaPicker
                open={picking}
                onOpenChange={setPicking}
                kinds={[d.type]}
                onPick={(m) => {
                    setMedia(m);
                    form.setData('media_id', m.id);
                }}
            />
        </>
    );
}

TemplateEdit.layout = ({ template }: Props) => ({
    breadcrumbs: [
        { title: 'Templates', href: '/templates' },
        template ? { title: template.name, href: `/templates/${template.id}/edit`, raw: true } : { title: 'New template', href: '/templates/create' },
    ],
});
