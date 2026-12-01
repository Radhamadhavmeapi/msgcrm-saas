import { Head, Link, router, useForm } from '@inertiajs/react';
import { Copy, Download, FileText, Link2, MessageCircle, Pencil, Plus, QrCode, Trash2, X } from 'lucide-react';
import QRCode from 'qrcode';
import type { FormEvent } from 'react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import type { MediaItem } from '@/components/messaging/media-picker';
import { MediaPicker } from '@/components/messaging/media-picker';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { useClipboard } from '@/hooks/use-clipboard';
import { useTrans } from '@/hooks/use-trans';
import { formatPhone } from '@/lib/phone';
import { cn } from '@/lib/utils';

type ChatLinkRow = { id: number; slug: string; name: string; phone: string; message: string | null; clicks: number; is_active: boolean; url: string; wa_url: string };
type Widget = { id: number; key: string; name: string; chat_link_id: number; settings: Record<string, any>; snippet: string };
type Form = { id: number; slug: string; name: string; fields: { key: string; label: string; required: boolean }[]; settings: Record<string, any>; submissions: number; is_active: boolean; url: string };
type Props = {
    tab: 'links' | 'qr' | 'widgets' | 'forms';
    links: ChatLinkRow[];
    analytics: { daily: Record<string, number>; devices: Record<string, number>; countries: Record<string, number>; referrers: Record<string, number>; sources: Record<string, number> };
    widgets: Widget[];
    forms: Form[];
    numbers: { id: number; name: string | null; phone: string }[];
    tags: { id: number; name: string }[];
    fields: { key: string; label: string; type: string }[];
    canManage: boolean;
};

function Bars({ data, label }: { data: Record<string, number>; label: string }) {
    const entries = Object.entries(data);
    const max = Math.max(1, ...entries.map(([, v]) => v));

    return (
        <section className="grid content-start gap-2 rounded-2xl border bg-card/80 p-4 shadow-soft">
            <h3 className="text-sm font-medium">{label}</h3>
            {entries.length === 0 && <p className="text-xs text-muted-foreground">—</p>}
            {entries.map(([k, v]) => (
                <div key={k} className="grid gap-0.5 text-xs">
                    <div className="flex justify-between">
                        <span className="truncate">{k}</span>
                        <span className="tabular text-muted-foreground">{v}</span>
                    </div>
                    <div className="h-1.5 rounded-full bg-muted">
                        <div className="h-full rounded-full bg-brand-gradient" style={{ width: `${(v / max) * 100}%` }} />
                    </div>
                </div>
            ))}
        </section>
    );
}

function LinkDialog({ link, open, onOpenChange, numbers }: { link: ChatLinkRow | null; open: boolean; onOpenChange: (o: boolean) => void; numbers: Props['numbers'] }) {
    const { t } = useTrans();
    const form = useForm({ name: link?.name ?? '', phone: link ? '+' + link.phone : numbers[0] ? '+' + numbers[0].phone : '', message: link?.message ?? '', slug: link?.slug ?? '', is_active: link?.is_active ?? true });
    const errors = form.errors as Record<string, string | undefined>;

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="rounded-2xl sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{link ? t('Edit link') : t('New click-to-chat link')}</DialogTitle>
                </DialogHeader>
                <form
                    className="grid gap-4"
                    onSubmit={(e: FormEvent) => {
                        e.preventDefault();
                        form.transform((d) => ({ ...d, slug: d.slug || null }) as typeof d);
                        const done = { preserveScroll: true, onSuccess: () => onOpenChange(false) };
                        link ? form.put(`/chat-links/${link.id}`, done) : form.post('/chat-links', done);
                    }}
                >
                    <div className="grid gap-1.5">
                        <Label htmlFor="l-name">{t('Name')}</Label>
                        <Input id="l-name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} placeholder={t('e.g. Instagram bio')} required />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="l-phone">{t('WhatsApp number')}</Label>
                        <Input id="l-phone" value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} required />
                        {numbers.length > 0 && (
                            <div className="flex flex-wrap gap-1">
                                {numbers.map((n) => (
                                    <button key={n.id} type="button" className="rounded-full border px-2 py-0.5 text-xs hover:bg-accent" onClick={() => form.setData('phone', '+' + n.phone)}>
                                        {n.name || formatPhone(n.phone)}
                                    </button>
                                ))}
                            </div>
                        )}
                        <InputError message={errors.phone} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="l-msg">{t('Prefilled message')}</Label>
                        <Textarea id="l-msg" rows={3} value={form.data.message} onChange={(e) => form.setData('message', e.target.value)} placeholder={t('Hi! I saw your post and want to know more.')} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="l-slug">{t('Short path (optional)')}</Label>
                        <div className="flex items-center gap-1 text-sm">
                            <span className="text-muted-foreground">/c/</span>
                            <Input id="l-slug" value={form.data.slug} onChange={(e) => form.setData('slug', e.target.value.toLowerCase().replace(/[^a-z0-9-]/g, ''))} placeholder="diwali-offer" />
                        </div>
                        <InputError message={errors.slug} />
                    </div>
                    <label className="flex items-center gap-2 text-sm">
                        <Switch checked={form.data.is_active} onCheckedChange={(v) => form.setData('is_active', v)} />
                        {t('Active')}
                    </label>
                    <DialogFooter>
                        <Button type="submit" variant="gradient" disabled={form.processing}>
                            {t('Save link')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function QrDesigner({ links }: { links: ChatLinkRow[] }) {
    const { t } = useTrans();
    const [linkId, setLinkId] = useState(links[0]?.id ?? 0);
    const [fg, setFg] = useState('#0b141a');
    const [bg, setBg] = useState('#ffffff');
    const [logo, setLogo] = useState<MediaItem | null>(null);
    const [picking, setPicking] = useState(false);
    const canvas = useRef<HTMLCanvasElement>(null);
    const link = links.find((l) => l.id === linkId);
    const url = link ? `${link.url}?src=qr` : '';

    useEffect(() => {
        if (!canvas.current || !url) {
            return;
        }

        const c = canvas.current;
        QRCode.toCanvas(c, url, { width: 512, margin: 2, errorCorrectionLevel: logo ? 'H' : 'M', color: { dark: fg, light: bg } }).then(() => {
            if (!logo) {
                return;
            }

            const img = new Image();
            img.crossOrigin = 'anonymous';
            img.onload = () => {
                const ctx = c.getContext('2d')!;
                const size = c.width * 0.22;
                const x = (c.width - size) / 2;
                ctx.fillStyle = bg;
                ctx.fillRect(x - 8, x - 8, size + 16, size + 16);
                ctx.drawImage(img, x, x, size, size);
            };
            img.src = logo.thumb_url ?? logo.url;
        });
    }, [url, fg, bg, logo]);

    const downloadSvg = async () => {
        let svg = await QRCode.toString(url, { type: 'svg', margin: 2, errorCorrectionLevel: logo ? 'H' : 'M', color: { dark: fg, light: bg } });

        if (logo) {
            const data = await fetch(logo.thumb_url ?? logo.url).then((r) => r.blob()).then((b) => new Promise<string>((res) => { const fr = new FileReader(); fr.onload = () => res(String(fr.result)); fr.readAsDataURL(b); }));
            const vb = Number(svg.match(/viewBox="0 0 (\d+)/)?.[1] ?? 33);
            const s = vb * 0.22;
            const o = (vb - s) / 2;
            svg = svg.replace('</svg>', `<rect x="${o - 0.5}" y="${o - 0.5}" width="${s + 1}" height="${s + 1}" fill="${bg}"/><image href="${data}" x="${o}" y="${o}" width="${s}" height="${s}"/></svg>`);
        }

        const a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob([svg], { type: 'image/svg+xml' }));
        a.download = `qr-${link?.slug}.svg`;
        a.click();
    };

    if (!links.length) {
        return <EmptyState icon={QrCode} title={t('Create a link first')} description={t('QR codes point to one of your click-to-chat links, so scans are counted.')} />;
    }

    return (
        <div className="grid gap-6 md:grid-cols-[1fr_auto]">
            <div className="grid content-start gap-4">
                <div className="grid gap-1.5">
                    <Label>{t('Link')}</Label>
                    <Select value={String(linkId)} onValueChange={(v) => setLinkId(Number(v))}>
                        <SelectTrigger aria-label={t('Link')}>
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {links.map((l) => (
                                <SelectItem key={l.id} value={String(l.id)}>
                                    {l.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
                <div className="flex flex-wrap gap-4">
                    <label className="grid gap-1 text-sm">
                        {t('Colour')}
                        <input type="color" value={fg} onChange={(e) => setFg(e.target.value)} className="h-10 w-16 rounded-md border" />
                    </label>
                    <label className="grid gap-1 text-sm">
                        {t('Background')}
                        <input type="color" value={bg} onChange={(e) => setBg(e.target.value)} className="h-10 w-16 rounded-md border" />
                    </label>
                    <div className="grid gap-1 text-sm">
                        {t('Logo')}
                        <div className="flex gap-1">
                            <Button type="button" variant="outline" size="sm" className="h-10" onClick={() => setPicking(true)}>
                                {logo ? logo.name.slice(0, 16) : t('Choose')}
                            </Button>
                            {logo && (
                                <Button type="button" variant="ghost" size="icon" className="size-10" onClick={() => setLogo(null)} aria-label={t('Remove')}>
                                    <X className="size-4" />
                                </Button>
                            )}
                        </div>
                    </div>
                </div>
                <p className="text-xs text-muted-foreground">{t('Dark code on a light background scans best. With a logo, error correction is raised automatically.')}</p>
                <div className="flex gap-2">
                    <Button variant="gradient" onClick={() => { const a = document.createElement('a'); a.href = canvas.current!.toDataURL('image/png'); a.download = `qr-${link?.slug}.png`; a.click(); }}>
                        <Download className="size-4" />
                        PNG
                    </Button>
                    <Button variant="outline" onClick={downloadSvg}>
                        <Download className="size-4" />
                        SVG
                    </Button>
                </div>
            </div>
            <canvas ref={canvas} className="size-64 rounded-2xl border bg-white shadow-soft" aria-label={t('QR code preview')} />
            <MediaPicker open={picking} onOpenChange={setPicking} kinds={['image']} onPick={setLogo} />
        </div>
    );
}

function WidgetDialog({ widget, open, onOpenChange, links }: { widget: Widget | null; open: boolean; onOpenChange: (o: boolean) => void; links: ChatLinkRow[] }) {
    const { t } = useTrans();
    const form = useForm({ name: widget?.name ?? t('Website chat button'), chat_link_id: String(widget?.chat_link_id ?? links[0]?.id ?? ''), settings: widget?.settings ?? { color: '#25D366', position: 'right', greeting: t('Hi! 👋 How can we help you?'), button_text: t('Chat with us'), agent_name: '', show_mobile: true, delay: 3 } });
    const s = form.data.settings;
    const set = (k: string, v: unknown) => form.setData('settings', { ...s, [k]: v });

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="rounded-2xl sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{widget ? t('Edit widget') : t('New website widget')}</DialogTitle>
                </DialogHeader>
                <div className="grid gap-6 sm:grid-cols-[1fr_220px]">
                    <form
                        id="widget-form"
                        className="grid gap-3"
                        onSubmit={(e: FormEvent) => {
                            e.preventDefault();
                            const done = { preserveScroll: true, onSuccess: () => onOpenChange(false) };
                            widget ? form.put(`/chat-widgets/${widget.id}`, done) : form.post('/chat-widgets', done);
                        }}
                    >
                        <Input value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} aria-label={t('Name')} required />
                        <Select value={form.data.chat_link_id} onValueChange={(v) => form.setData('chat_link_id', v)}>
                            <SelectTrigger aria-label={t('Link')}>
                                <SelectValue placeholder={t('Choose a link')} />
                            </SelectTrigger>
                            <SelectContent>
                                {links.map((l) => (
                                    <SelectItem key={l.id} value={String(l.id)}>
                                        {l.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <div className="grid grid-cols-2 gap-2">
                            <Input value={s.button_text} onChange={(e) => set('button_text', e.target.value)} placeholder={t('Button text')} aria-label={t('Button text')} />
                            <Input value={s.agent_name} onChange={(e) => set('agent_name', e.target.value)} placeholder={t('Agent name (optional)')} aria-label={t('Agent name (optional)')} />
                        </div>
                        <Textarea rows={2} value={s.greeting} onChange={(e) => set('greeting', e.target.value)} placeholder={t('Greeting bubble')} aria-label={t('Greeting bubble')} />
                        <div className="flex flex-wrap items-center gap-3 text-sm">
                            <input type="color" value={s.color} onChange={(e) => set('color', e.target.value)} className="h-9 w-14 rounded-md border" aria-label={t('Colour')} />
                            <Select value={s.position} onValueChange={(v) => set('position', v)}>
                                <SelectTrigger className="w-32" aria-label={t('Position')}>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="right">{t('Bottom right')}</SelectItem>
                                    <SelectItem value="left">{t('Bottom left')}</SelectItem>
                                </SelectContent>
                            </Select>
                            <label className="flex items-center gap-2">
                                <Checkbox checked={!!s.show_mobile} onCheckedChange={(v) => set('show_mobile', v === true)} />
                                {t('Show on phones')}
                            </label>
                            <label className="flex items-center gap-2">
                                {t('Greeting after')}
                                <Input type="number" min={0} max={60} value={s.delay} onChange={(e) => set('delay', Number(e.target.value))} className="h-9 w-16" />
                                {t('sec')}
                            </label>
                        </div>
                    </form>
                    <div className="relative h-64 overflow-hidden rounded-2xl border bg-[repeating-linear-gradient(45deg,var(--surface-2),var(--surface-2)_10px,var(--surface)_10px,var(--surface)_20px)]" aria-label={t('Preview')}>
                        <div className={cn('absolute bottom-3 flex flex-col gap-2', s.position === 'left' ? 'left-3 items-start' : 'right-3 items-end')}>
                            {s.greeting && (
                                <div className="max-w-44 rounded-xl bg-white px-3 py-2 text-xs text-[#111b21] shadow-lg">
                                    {s.agent_name && <div className="mb-0.5 font-semibold text-[#555]">{s.agent_name}</div>}
                                    {s.greeting}
                                </div>
                            )}
                            <span className="inline-flex items-center gap-1.5 rounded-full px-3 py-2 text-xs font-semibold text-white shadow-lg" style={{ background: s.color }}>
                                <MessageCircle className="size-4" />
                                {s.button_text}
                            </span>
                        </div>
                    </div>
                </div>
                <DialogFooter>
                    <Button type="submit" form="widget-form" variant="gradient" disabled={form.processing || !form.data.chat_link_id}>
                        {t('Save widget')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function FormDialog({ chatForm, open, onOpenChange, p }: { chatForm: Form | null; open: boolean; onOpenChange: (o: boolean) => void; p: Props }) {
    const { t } = useTrans();
    const available = useMemo(() => [{ key: 'name', label: t('Name') }, { key: 'email', label: t('Email') }, { key: 'company', label: t('Company') }, { key: 'message', label: t('Message') }, ...p.fields.map((f) => ({ key: `custom.${f.key}`, label: f.label }))], [p.fields, t]);
    const form = useForm({
        name: chatForm?.name ?? '',
        slug: chatForm?.slug ?? '',
        fields: chatForm?.fields ?? [{ key: 'name', label: t('Your name'), required: true }, { key: 'message', label: t('How can we help?'), required: false }],
        settings: chatForm?.settings ?? { title: t('Chat with us on WhatsApp'), description: '', button: t('Continue on WhatsApp'), phone: p.numbers[0] ? '+' + p.numbers[0].phone : '', message: 'Hi! I am {{name}}. {{message}}', tag_id: null, consent_text: '' },
        is_active: chatForm?.is_active ?? true,
    });
    const d = form.data;
    const errors = form.errors as Record<string, string | undefined>;
    const setS = (k: string, v: unknown) => form.setData('settings', { ...d.settings, [k]: v });

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto rounded-2xl sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>{chatForm ? t('Edit form') : t('New chat form')}</DialogTitle>
                </DialogHeader>
                <form
                    className="grid gap-4"
                    onSubmit={(e: FormEvent) => {
                        e.preventDefault();
                        form.transform((x) => ({ ...x, slug: x.slug || null }) as typeof x);
                        const done = { preserveScroll: true, onSuccess: () => onOpenChange(false) };
                        chatForm ? form.put(`/chat-forms/${chatForm.id}`, done) : form.post('/chat-forms', done);
                    }}
                >
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Input value={d.name} onChange={(e) => form.setData('name', e.target.value)} placeholder={t('Internal name')} aria-label={t('Name')} required />
                        <Input value={d.settings.title} onChange={(e) => setS('title', e.target.value)} placeholder={t('Title shown to visitors')} aria-label={t('Title')} required />
                    </div>
                    <Textarea rows={2} value={d.settings.description ?? ''} onChange={(e) => setS('description', e.target.value)} placeholder={t('Short description (optional)')} aria-label={t('Description')} />
                    <fieldset className="grid gap-2">
                        <legend className="mb-1 text-sm font-medium">{t('Fields (phone is always asked)')}</legend>
                        {d.fields.map((f, i) => (
                            <div key={i} className="flex items-center gap-2">
                                <Select value={f.key} onValueChange={(v) => form.setData('fields', d.fields.map((x, j) => (j === i ? { ...x, key: v } : x)))}>
                                    <SelectTrigger className="w-40" aria-label={t('Field')}>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {available.map((a) => (
                                            <SelectItem key={a.key} value={a.key}>
                                                {a.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <Input value={f.label} onChange={(e) => form.setData('fields', d.fields.map((x, j) => (j === i ? { ...x, label: e.target.value } : x)))} aria-label={t('Label')} className="flex-1" />
                                <label className="flex items-center gap-1 text-xs">
                                    <Checkbox checked={f.required} onCheckedChange={(v) => form.setData('fields', d.fields.map((x, j) => (j === i ? { ...x, required: v === true } : x)))} />
                                    {t('Required')}
                                </label>
                                <Button type="button" variant="ghost" size="icon" className="size-8" onClick={() => form.setData('fields', d.fields.filter((_, j) => j !== i))} aria-label={t('Remove')}>
                                    <X className="size-4" />
                                </Button>
                            </div>
                        ))}
                        {d.fields.length < 12 && (
                            <Button type="button" variant="outline" size="sm" className="w-fit" onClick={() => form.setData('fields', [...d.fields, { key: available.find((a) => !d.fields.some((f) => f.key === a.key))?.key ?? 'company', label: '', required: false }])}>
                                <Plus className="size-3.5" />
                                {t('Add field')}
                            </Button>
                        )}
                        <InputError message={errors.fields ?? Object.entries(errors).find(([k]) => k.startsWith('fields.'))?.[1]} />
                    </fieldset>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="grid gap-1">
                            <Label className="text-xs">{t('Open WhatsApp chat with')}</Label>
                            <Input value={d.settings.phone} onChange={(e) => setS('phone', e.target.value)} />
                            <InputError message={errors['settings.phone']} />
                        </div>
                        <div className="grid gap-1">
                            <Label className="text-xs">{t('Tag new contacts')}</Label>
                            <Select value={d.settings.tag_id ? String(d.settings.tag_id) : 'none'} onValueChange={(v) => setS('tag_id', v === 'none' ? null : Number(v))}>
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">{t('No tag')}</SelectItem>
                                    {p.tags.map((x) => (
                                        <SelectItem key={x.id} value={String(x.id)}>
                                            {x.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                    <div className="grid gap-1">
                        <Label className="text-xs">{t('Prefilled WhatsApp message')}</Label>
                        <Textarea rows={2} value={d.settings.message} onChange={(e) => setS('message', e.target.value)} />
                        <p className="text-[11px] text-muted-foreground">{t('Use {{name}}, {{email}}, {{message}} or {{custom.city}} from the form.')}</p>
                    </div>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Input value={d.settings.button ?? ''} onChange={(e) => setS('button', e.target.value)} placeholder={t('Button text')} aria-label={t('Button text')} />
                        <Input value={d.slug} onChange={(e) => form.setData('slug', e.target.value.toLowerCase().replace(/[^a-z0-9-]/g, ''))} placeholder={t('Short path (optional)')} aria-label={t('Short path (optional)')} />
                    </div>
                    <Input value={d.settings.consent_text ?? ''} onChange={(e) => setS('consent_text', e.target.value)} placeholder={t('Consent text (optional)')} aria-label={t('Consent text')} />
                    <DialogFooter>
                        <Button type="submit" variant="gradient" disabled={form.processing}>
                            {t('Save form')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function Links(p: Props) {
    const { t } = useTrans();
    const [, copy] = useClipboard();
    const [editLink, setEditLink] = useState<ChatLinkRow | null | undefined>(undefined);
    const [editWidget, setEditWidget] = useState<Widget | null | undefined>(undefined);
    const [editForm, setEditForm] = useState<Form | null | undefined>(undefined);
    const total = Object.values(p.analytics.daily).reduce((a, b) => a + b, 0);
    const tabs = [
        { id: 'links', label: t('Links'), icon: Link2 },
        { id: 'qr', label: t('QR codes'), icon: QrCode },
        { id: 'widgets', label: t('Website widget'), icon: MessageCircle },
        { id: 'forms', label: t('Chat forms'), icon: FileText },
    ];

    return (
        <>
            <Head title={t('Links & QR')} />
            <PageBody>
                <PageHeader
                    icon={Link2}
                    tone="sky"
                    title={t('Links & QR')}
                    description={t('Click-to-chat links, QR codes, a WhatsApp button for your website and simple chat forms — all tracked.')}
                    stats={[
                        { label: t('Clicks (30 days)'), value: total },
                        { label: t('Links'), value: p.links.length },
                        { label: t('Widgets'), value: p.widgets.length },
                        { label: t('Form submissions'), value: p.forms.reduce((a, f) => a + f.submissions, 0) },
                    ]}
                />
                <nav role="tablist" className="-mx-1 flex gap-1 overflow-x-auto px-1">
                    {tabs.map((x) => (
                        <Link key={x.id} href={`/links/${x.id}`} role="tab" aria-selected={p.tab === x.id} preserveScroll className={cn('inline-flex h-9 shrink-0 items-center gap-2 rounded-xl px-3 text-sm', p.tab === x.id ? 'bg-[color-mix(in_oklab,var(--primary)_12%,transparent)] font-medium text-brand' : 'text-muted-foreground hover:bg-accent')}>
                            <x.icon className="size-4" />
                            {x.label}
                        </Link>
                    ))}
                </nav>

                {p.tab === 'links' && (
                    <>
                        <div className="flex justify-end">
                            {p.canManage && (
                                <Button variant="gradient" onClick={() => setEditLink(null)}>
                                    <Plus />
                                    {t('New link')}
                                </Button>
                            )}
                        </div>
                        {p.links.length === 0 ? (
                            <EmptyState icon={Link2} title={t('No links yet')} description={t('Put a click-to-chat link in your Instagram bio, ads or emails. Every click is counted.')} />
                        ) : (
                            <ul className="grid gap-2">
                                {p.links.map((l) => (
                                    <li key={l.id} className="flex flex-wrap items-center gap-3 rounded-2xl border bg-card/80 p-4 shadow-soft">
                                        <div className="min-w-0 flex-1">
                                            <p className="flex items-center gap-2 font-medium">
                                                {l.name}
                                                {!l.is_active && <Badge variant="outline">{t('Off')}</Badge>}
                                            </p>
                                            <p className="truncate text-sm text-brand">{l.url}</p>
                                            <p className="truncate text-xs text-muted-foreground">
                                                {formatPhone(l.phone)}
                                                {l.message && ` · “${l.message}”`}
                                            </p>
                                        </div>
                                        <span className="text-center">
                                            <span className="block text-xl font-semibold tabular">{l.clicks}</span>
                                            <span className="text-[11px] text-muted-foreground">{t('clicks')}</span>
                                        </span>
                                        <Button variant="outline" size="icon" className="size-9" onClick={() => copy(l.url)} aria-label={t('Copy')}>
                                            <Copy className="size-4" />
                                        </Button>
                                        {p.canManage && (
                                            <>
                                                <Button variant="ghost" size="icon" className="size-9" onClick={() => setEditLink(l)} aria-label={t('Edit :name', { name: l.name })}>
                                                    <Pencil className="size-4" />
                                                </Button>
                                                <Button variant="ghost" size="icon" className="size-9" onClick={() => confirm(t('Delete the link ":name"? It will stop working.', { name: l.name })) && router.delete(`/chat-links/${l.id}`, { preserveScroll: true })} aria-label={t('Delete :name', { name: l.name })}>
                                                    <Trash2 className="size-4" />
                                                </Button>
                                            </>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                        {total > 0 && (
                            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                <Bars label={t('Devices')} data={p.analytics.devices} />
                                <Bars label={t('Countries')} data={p.analytics.countries} />
                                <Bars label={t('Referrers')} data={p.analytics.referrers} />
                                <Bars label={t('Sources')} data={p.analytics.sources} />
                            </div>
                        )}
                    </>
                )}

                {p.tab === 'qr' && <QrDesigner links={p.links} />}

                {p.tab === 'widgets' && (
                    <>
                        <div className="flex justify-end">
                            {p.canManage && (
                                <Button variant="gradient" disabled={!p.links.length} onClick={() => setEditWidget(null)}>
                                    <Plus />
                                    {t('New widget')}
                                </Button>
                            )}
                        </div>
                        {p.widgets.length === 0 ? (
                            <EmptyState icon={MessageCircle} title={t('No widgets yet')} description={p.links.length ? t('Add a floating WhatsApp button to your website with one line of code.') : t('Create a link first; the widget opens it.')} />
                        ) : (
                            p.widgets.map((w) => (
                                <section key={w.id} className="grid gap-2 rounded-2xl border bg-card/80 p-4 shadow-soft">
                                    <div className="flex items-center gap-2">
                                        <span className="size-3 rounded-full" style={{ background: w.settings.color }} />
                                        <span className="flex-1 font-medium">{w.name}</span>
                                        {p.canManage && (
                                            <>
                                                <Button variant="ghost" size="icon" className="size-8" onClick={() => setEditWidget(w)} aria-label={t('Edit :name', { name: w.name })}>
                                                    <Pencil className="size-4" />
                                                </Button>
                                                <Button variant="ghost" size="icon" className="size-8" onClick={() => confirm(t('Delete this widget?')) && router.delete(`/chat-widgets/${w.id}`, { preserveScroll: true })} aria-label={t('Delete :name', { name: w.name })}>
                                                    <Trash2 className="size-4" />
                                                </Button>
                                            </>
                                        )}
                                    </div>
                                    <p className="text-xs text-muted-foreground">{t('Paste this before </body> on your website:')}</p>
                                    <div className="flex gap-2">
                                        <code className="flex-1 overflow-x-auto rounded-lg bg-muted px-3 py-2 text-xs whitespace-nowrap">{w.snippet}</code>
                                        <Button variant="outline" size="icon" className="size-9 shrink-0" onClick={() => copy(w.snippet)} aria-label={t('Copy')}>
                                            <Copy className="size-4" />
                                        </Button>
                                    </div>
                                </section>
                            ))
                        )}
                    </>
                )}

                {p.tab === 'forms' && (
                    <>
                        <div className="flex justify-end">
                            {p.canManage && (
                                <Button variant="gradient" onClick={() => setEditForm(null)}>
                                    <Plus />
                                    {t('New form')}
                                </Button>
                            )}
                        </div>
                        {p.forms.length === 0 ? (
                            <EmptyState icon={FileText} title={t('No forms yet')} description={t('A tiny page that collects name and number, saves the contact with consent, then opens WhatsApp with a ready message.')} />
                        ) : (
                            <ul className="grid gap-2">
                                {p.forms.map((f) => (
                                    <li key={f.id} className="flex flex-wrap items-center gap-3 rounded-2xl border bg-card/80 p-4 shadow-soft">
                                        <div className="min-w-0 flex-1">
                                            <p className="font-medium">{f.name}</p>
                                            <a href={f.url} target="_blank" rel="noreferrer" className="truncate text-sm text-brand hover:underline">
                                                {f.url}
                                            </a>
                                        </div>
                                        <span className="text-center">
                                            <span className="block text-xl font-semibold tabular">{f.submissions}</span>
                                            <span className="text-[11px] text-muted-foreground">{t('submissions')}</span>
                                        </span>
                                        <Button variant="outline" size="icon" className="size-9" onClick={() => copy(f.url)} aria-label={t('Copy')}>
                                            <Copy className="size-4" />
                                        </Button>
                                        {p.canManage && (
                                            <>
                                                <Button variant="ghost" size="icon" className="size-9" onClick={() => setEditForm(f)} aria-label={t('Edit :name', { name: f.name })}>
                                                    <Pencil className="size-4" />
                                                </Button>
                                                <Button variant="ghost" size="icon" className="size-9" onClick={() => confirm(t('Delete this form?')) && router.delete(`/chat-forms/${f.id}`, { preserveScroll: true })} aria-label={t('Delete :name', { name: f.name })}>
                                                    <Trash2 className="size-4" />
                                                </Button>
                                            </>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </>
                )}
            </PageBody>
            {editLink !== undefined && <LinkDialog key={editLink?.id ?? 'new'} link={editLink} open onOpenChange={(o) => !o && setEditLink(undefined)} numbers={p.numbers} />}
            {editWidget !== undefined && <WidgetDialog key={editWidget?.id ?? 'new'} widget={editWidget} open onOpenChange={(o) => !o && setEditWidget(undefined)} links={p.links} />}
            {editForm !== undefined && <FormDialog key={editForm?.id ?? 'new'} chatForm={editForm} open onOpenChange={(o) => !o && setEditForm(undefined)} p={p} />}
        </>
    );
}

Links.layout = { breadcrumbs: [{ title: 'Links & QR', href: '/links' }] };
