import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, BarChart3, Bold, Braces, FileText, ImageIcon, Italic, MapPin, Mic, MessageSquareText, Plus, Shuffle, Strikethrough, Trash2, UserRound, Video, X } from 'lucide-react';
import type { FormEvent } from 'react';
import { useMemo, useRef, useState } from 'react';
import { AiAssistMenu } from '@/components/ai/ai-assist-menu';
import { EmojiPicker } from '@/components/messaging/emoji-picker';
import type { MediaItem } from '@/components/messaging/media-picker';
import { KIND_ICON, MediaPicker } from '@/components/messaging/media-picker';
import { WhatsAppPreview } from '@/components/messaging/whatsapp-preview';
import InputError from '@/components/input-error';
import { PageBody } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/hooks/use-trans';
import { formatBytes, renderTemplate, SAMPLE_VARS } from '@/lib/template';
import { cn } from '@/lib/utils';

type Template = { id: number; name: string; type: string; body: string | null; payload: Record<string, any>; media: MediaItem | null };

type Props = { template: Template | null; type: string; types: string[]; fields: { key: string; label: string }[] };

const TYPE_ICON: Record<string, typeof FileText> = { text: MessageSquareText, image: ImageIcon, video: Video, audio: Mic, document: FileText, location: MapPin, contact: UserRound, poll: BarChart3 };

export default function TemplateEdit({ template, type, types, fields }: Props) {
    const { t } = useTrans();
    const [picking, setPicking] = useState(false);
    const [media, setMedia] = useState<MediaItem | null>(template?.media ?? null);
    const [seed, setSeed] = useState(0);
    const area = useRef<HTMLTextAreaElement>(null);
    const p = template?.payload ?? {};
    const form = useForm({
        name: template?.name ?? '',
        type: template?.type ?? type,
        body: template?.body ?? '',
        media_id: template?.media?.id ?? (null as number | null),
        lat: String(p.lat ?? ''),
        lng: String(p.lng ?? ''),
        loc_name: String(p.name ?? ''),
        address: String(p.address ?? ''),
        contact_name: String(p.name ?? ''),
        contact_phone: String(p.phone ?? ''),
        question: String(p.question ?? ''),
        options: (p.options as string[] | undefined) ?? ['', ''],
        multi: Number(p.selectable ?? 1) !== 1,
    });
    const d = form.data;
    const isMedia = ['image', 'video', 'audio', 'document'].includes(d.type);
    const hasBody = d.type === 'text' || (isMedia && d.type !== 'audio');
    const labels: Record<string, string> = { text: t('Text'), image: t('Image'), video: t('Video'), audio: t('Audio'), document: t('Document'), location: t('Location'), contact: t('Contact card'), poll: t('Poll') };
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
                                {types.map((ty) => {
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
                        </fieldset>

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
                                    <Label htmlFor="tpl-body">{d.type === 'text' ? t('Message') : t('Caption (optional)')}</Label>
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
