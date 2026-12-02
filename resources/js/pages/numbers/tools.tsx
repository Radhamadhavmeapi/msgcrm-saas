import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Ban, CircleDot, Download, Flame, HeartPulse, Image as ImageIcon, Pause, Play, UserCog } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import type { MediaItem } from '@/components/messaging/media-picker';
import { MediaPicker } from '@/components/messaging/media-picker';
import { relativeTime } from '@/components/numbers/number-card';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { ProgressRing } from '@/components/ui/progress-ring';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/hooks/use-trans';
import { formatPhone } from '@/lib/phone';
import type { WaNumberCard } from '@/types';

type Status = { id: number; type: string; text: string | null; status: string; scheduled_at: string | null; sent_at: string | null; audience: number; error: string | null };
type Warm = { id: number; number_ids: number[]; status: string; days: number; day: number; target: number; sent_today: number; sent_total: number; started_on: string };
type Props = {
    number: WaNumberCard;
    profile: { name: string | null; about: string | null } | null;
    blocked: string[];
    health: { score: number; disconnects: number; sent: number; failed: number; received: number };
    statusPosts: Status[];
    tags: { id: number; name: string }[];
    warmups: Warm[];
    otherNumbers: { id: number; name: string | null; phone: string | null; status: string }[];
    timezone: string;
    canManage: boolean;
};

function Card({ icon: Icon, title, children, desc }: { icon: typeof Ban; title: string; desc?: string; children: React.ReactNode }) {
    return (
        <section className="grid content-start gap-3 rounded-2xl border bg-card/80 p-5 shadow-soft">
            <h2 className="flex items-center gap-2 font-medium">
                <Icon className="size-4 text-brand" />
                {title}
            </h2>
            {desc && <p className="-mt-1 text-xs text-muted-foreground">{desc}</p>}
            {children}
        </section>
    );
}

export default function NumberTools(p: Props) {
    const { t, locale } = useTrans();
    const connected = p.number.status === 'connected';
    const [photo, setPhoto] = useState<MediaItem | null>(null);
    const [statusMedia, setStatusMedia] = useState<MediaItem | null>(null);
    const [picking, setPicking] = useState<'photo' | 'status' | null>(null);
    const profile = useForm({ name: p.profile?.name ?? '', about: p.profile?.about ?? '' });
    const status = useForm({ type: 'text', text: '', background: '#128C7E', tag_id: '', schedule_at: '' });
    const block = useForm({ phone: '', action: 'block' });
    const warm = useForm({ number_ids: [p.number.id] as number[], days: 14, start_volume: 6, max_volume: 40 });
    const exp = useForm({ phone: '', from: '', to: '' });
    const errors = { ...profile.errors, ...status.errors, ...block.errors, ...warm.errors } as Record<string, string | undefined>;
    const failRate = p.health.sent ? Math.round((p.health.failed / p.health.sent) * 100) : 0;
    const replyRate = p.health.sent ? Math.min(100, Math.round((p.health.received / p.health.sent) * 100)) : 0;
    const statusLabel: Record<string, string> = { scheduled: t('Scheduled'), sent: t('Sent'), failed: t('Failed'), cancelled: t('Cancelled'), active: t('Active'), paused: t('Paused'), completed: t('Completed') };

    return (
        <>
            <Head title={t('Profile & tools')} />
            <PageBody>
                <Link href={`/numbers/${p.number.id}`} className="inline-flex w-fit items-center gap-1 text-sm text-muted-foreground hover:text-foreground">
                    <ArrowLeft className="size-4" />
                    {p.number.name || t('Number')}
                </Link>
                <PageHeader icon={UserCog} tone="emerald" title={t('Profile & tools')} description={`${p.number.name ?? ''} ${p.number.phone ? '· ' + formatPhone(p.number.phone) : ''}`} />
                {!connected && <p className="rounded-xl bg-[color-mix(in_oklab,var(--tile-amber)_12%,transparent)] px-4 py-3 text-sm">{t('This number is not connected. Profile, Status and block list need a connection.')}</p>}
                {errors.number && <InputError message={errors.number} />}

                <div className="grid gap-6 lg:grid-cols-2">
                    <Card icon={HeartPulse} title={t('Health')} desc={t('Last 7 days. Disconnects and failed sends lower the score; replies raise it.')}>
                        <div className="flex items-center gap-5">
                            <ProgressRing value={p.health.score / 100} size={84} stroke={7} label={String(p.health.score)} />
                            <dl className="grid flex-1 grid-cols-2 gap-2 text-sm">
                                <div><dt className="text-xs text-muted-foreground">{t('Disconnects')}</dt><dd className="font-semibold tabular">{p.health.disconnects}</dd></div>
                                <div><dt className="text-xs text-muted-foreground">{t('Sent')}</dt><dd className="font-semibold tabular">{p.health.sent}</dd></div>
                                <div><dt className="text-xs text-muted-foreground">{t('Failure rate')}</dt><dd className="font-semibold tabular">{failRate}%</dd></div>
                                <div><dt className="text-xs text-muted-foreground">{t('Reply rate')}</dt><dd className="font-semibold tabular">{replyRate}%</dd></div>
                            </dl>
                        </div>
                    </Card>

                    <Card icon={UserCog} title={t('WhatsApp profile')} desc={t('What customers see on this number.')}>
                        <form
                            className="grid gap-3"
                            onSubmit={(e: FormEvent) => {
                                e.preventDefault();
                                profile.transform((d) => ({ ...d, photo_id: photo?.id ?? null }) as typeof d);
                                profile.post(`/numbers/${p.number.id}/profile`, { preserveScroll: true });
                            }}
                        >
                            <div className="grid gap-1.5">
                                <Label htmlFor="pn">{t('Name')}</Label>
                                <Input id="pn" value={profile.data.name} onChange={(e) => profile.setData('name', e.target.value)} maxLength={25} disabled={!connected || !p.canManage} />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="pa">{t('About')}</Label>
                                <Input id="pa" value={profile.data.about} onChange={(e) => profile.setData('about', e.target.value)} maxLength={139} disabled={!connected || !p.canManage} />
                            </div>
                            {p.canManage && (
                                <div className="flex flex-wrap items-center gap-2">
                                    <Button type="button" variant="outline" size="sm" disabled={!connected} onClick={() => setPicking('photo')}>
                                        <ImageIcon className="size-3.5" />
                                        {photo ? t('Change photo') : t('New profile photo')}
                                    </Button>
                                    {photo && <span className="truncate text-xs text-muted-foreground">{photo.name}</span>}
                                    <Button type="submit" size="sm" variant="gradient" className="ml-auto" disabled={!connected || profile.processing}>
                                        {t('Save profile')}
                                    </Button>
                                </div>
                            )}
                        </form>
                    </Card>

                    <Card icon={CircleDot} title={t('Status updates')} desc={t('Post or schedule a WhatsApp Status for your subscribed contacts.')}>
                        {p.canManage && (
                            <form
                                className="grid gap-3"
                                onSubmit={(e: FormEvent) => {
                                    e.preventDefault();
                                    status.transform((d) => ({ ...d, media_id: d.type === 'text' ? null : (statusMedia?.id ?? null), tag_id: d.tag_id || null, schedule_at: d.schedule_at || null }) as typeof d);
                                    status.post(`/numbers/${p.number.id}/status-posts`, { preserveScroll: true, onSuccess: () => { status.reset(); setStatusMedia(null); } });
                                }}
                            >
                                <div className="flex flex-wrap gap-2">
                                    <Select value={status.data.type} onValueChange={(v) => status.setData('type', v)}>
                                        <SelectTrigger className="w-32" aria-label={t('Type')}>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="text">{t('Text')}</SelectItem>
                                            <SelectItem value="image">{t('Image')}</SelectItem>
                                            <SelectItem value="video">{t('Video')}</SelectItem>
                                        </SelectContent>
                                    </Select>
                                    <Select value={status.data.tag_id || 'all'} onValueChange={(v) => status.setData('tag_id', v === 'all' ? '' : v)}>
                                        <SelectTrigger className="flex-1" aria-label={t('Who sees it')}>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="all">{t('All subscribed contacts')}</SelectItem>
                                            {p.tags.map((x) => (
                                                <SelectItem key={x.id} value={String(x.id)}>
                                                    {t('Contacts tagged :tag', { tag: x.name })}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    {status.data.type === 'text' && <input type="color" value={status.data.background} onChange={(e) => status.setData('background', e.target.value)} className="h-9 w-12 rounded-md border" aria-label={t('Background colour')} />}
                                </div>
                                {status.data.type !== 'text' && (
                                    <Button type="button" variant="outline" size="sm" className="w-fit" onClick={() => setPicking('status')}>
                                        {statusMedia ? statusMedia.name : t('Choose from media library')}
                                    </Button>
                                )}
                                <Textarea rows={3} value={status.data.text} onChange={(e) => status.setData('text', e.target.value)} placeholder={status.data.type === 'text' ? t('Your Status text') : t('Caption (optional)')} aria-label={t('Text')} />
                                <InputError message={errors.text ?? errors.media_id} />
                                <div className="flex items-end gap-2">
                                    <div className="grid flex-1 gap-1">
                                        <Label htmlFor="st-at" className="text-xs">{t('When (empty = now)')}</Label>
                                        <Input id="st-at" type="datetime-local" value={status.data.schedule_at} onChange={(e) => status.setData('schedule_at', e.target.value)} />
                                    </div>
                                    <Button type="submit" variant="gradient" disabled={status.processing}>
                                        {status.data.schedule_at ? t('Schedule') : t('Post now')}
                                    </Button>
                                </div>
                            </form>
                        )}
                        {p.statusPosts.length > 0 && (
                            <ul className="grid gap-1.5 border-t pt-3 text-sm">
                                {p.statusPosts.map((s) => (
                                    <li key={s.id} className="flex items-center gap-2">
                                        <span className="min-w-0 flex-1 truncate">{s.text || `[${s.type}]`}</span>
                                        <span className="text-xs text-muted-foreground">{s.status === 'sent' ? t(':n viewers', { n: s.audience }) : s.error ?? relativeTime(s.scheduled_at, locale)}</span>
                                        <Badge variant={s.status === 'sent' ? 'brand' : s.status === 'failed' ? 'destructive' : 'outline'}>{statusLabel[s.status]}</Badge>
                                        {s.status === 'scheduled' && p.canManage && (
                                            <Button size="sm" variant="ghost" onClick={() => router.post(`/numbers/${p.number.id}/status-posts/${s.id}/cancel`, {}, { preserveScroll: true })}>
                                                {t('Cancel')}
                                            </Button>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>

                    <Card icon={Ban} title={t('Block list')} desc={t('Blocked people cannot message this number. Blocking also opts the contact out.')}>
                        {p.canManage && (
                            <form
                                className="flex gap-2"
                                onSubmit={(e: FormEvent) => {
                                    e.preventDefault();
                                    block.post(`/numbers/${p.number.id}/block`, { preserveScroll: true, onSuccess: () => block.reset('phone') });
                                }}
                            >
                                <Input value={block.data.phone} onChange={(e) => block.setData('phone', e.target.value)} placeholder="+91 98765 43210" disabled={!connected} aria-label={t('Phone number')} />
                                <Button type="submit" variant="outline" disabled={!connected || block.processing}>
                                    {t('Block')}
                                </Button>
                            </form>
                        )}
                        <InputError message={errors.phone} />
                        {p.blocked.length === 0 ? (
                            <p className="text-sm text-muted-foreground">{connected ? t('Nobody is blocked.') : '—'}</p>
                        ) : (
                            <ul className="grid gap-1 text-sm">
                                {p.blocked.map((ph) => (
                                    <li key={ph} className="flex items-center justify-between gap-2">
                                        <span className="tabular">{formatPhone(ph)}</span>
                                        {p.canManage && (
                                            <Button size="sm" variant="ghost" onClick={() => router.post(`/numbers/${p.number.id}/block`, { phone: ph, action: 'unblock' }, { preserveScroll: true })}>
                                                {t('Unblock')}
                                            </Button>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>

                    {p.canManage && (
                        <Card icon={Download} title={t('Export chats')} desc={t('Download messages of this number as CSV (Excel-friendly).')}>
                            <div className="grid gap-2 sm:grid-cols-3">
                                <Input value={exp.data.phone} onChange={(e) => exp.setData('phone', e.target.value)} placeholder={t('One contact (optional)')} aria-label={t('Phone number')} />
                                <Input type="date" value={exp.data.from} onChange={(e) => exp.setData('from', e.target.value)} aria-label={t('From')} />
                                <Input type="date" value={exp.data.to} onChange={(e) => exp.setData('to', e.target.value)} aria-label={t('To')} />
                            </div>
                            <Button variant="outline" className="w-fit" asChild>
                                <a href={`/numbers/${p.number.id}/export?${new URLSearchParams(Object.entries(exp.data).filter(([, v]) => v) as [string, string][]).toString()}`}>
                                    <Download className="size-4" />
                                    {t('Download CSV')}
                                </a>
                            </Button>
                        </Card>
                    )}

                    <Card icon={Flame} title={t('Number warm-up')} desc={t('New numbers get blocked less when they build up activity slowly. Your own numbers chat with each other a little more every day (9 am–9 pm). Nobody else is messaged.')}>
                        {p.warmups.map((w) => (
                            <div key={w.id} className="flex items-center gap-3 rounded-xl border p-3 text-sm">
                                <span className="min-w-0 flex-1">
                                    <span className="block font-medium">{t('Day :d of :n', { d: Math.min(w.day, w.days), n: w.days })}</span>
                                    <span className="text-xs text-muted-foreground">{t(':today of :target today per number · :total total', { today: w.sent_today, target: w.target, total: w.sent_total })}</span>
                                </span>
                                <Badge variant={w.status === 'active' ? 'brand' : 'outline'}>{statusLabel[w.status]}</Badge>
                                {p.canManage && w.status !== 'completed' && (
                                    <Button size="icon" variant="ghost" className="size-8" onClick={() => router.post(`/warmups/${w.id}/toggle`, {}, { preserveScroll: true })} aria-label={w.status === 'active' ? t('Pause') : t('Resume')}>
                                        {w.status === 'active' ? <Pause className="size-4" /> : <Play className="size-4" />}
                                    </Button>
                                )}
                            </div>
                        ))}
                        {p.canManage &&
                            (p.otherNumbers.length === 0 ? (
                                <p className="text-sm text-muted-foreground">{t('Warm-up needs at least two of your own numbers. Connect another number first.')}</p>
                            ) : (
                                <form
                                    className="grid gap-3"
                                    onSubmit={(e: FormEvent) => {
                                        e.preventDefault();
                                        warm.post('/warmups', { preserveScroll: true });
                                    }}
                                >
                                    <div className="flex flex-wrap gap-3">
                                        {p.otherNumbers.map((n) => (
                                            <label key={n.id} className="flex items-center gap-2 text-sm">
                                                <Checkbox checked={warm.data.number_ids.includes(n.id)} onCheckedChange={(v) => warm.setData('number_ids', v ? [...warm.data.number_ids, n.id] : warm.data.number_ids.filter((x) => x !== n.id))} />
                                                {n.name || (n.phone ? formatPhone(n.phone) : '#' + n.id)}
                                            </label>
                                        ))}
                                    </div>
                                    <div className="grid grid-cols-3 gap-2">
                                        <div className="grid gap-1">
                                            <Label className="text-xs">{t('Days')}</Label>
                                            <Input type="number" min={3} max={30} value={warm.data.days} onChange={(e) => warm.setData('days', Number(e.target.value))} />
                                        </div>
                                        <div className="grid gap-1">
                                            <Label className="text-xs">{t('Day 1 messages')}</Label>
                                            <Input type="number" min={2} max={20} value={warm.data.start_volume} onChange={(e) => warm.setData('start_volume', Number(e.target.value))} />
                                        </div>
                                        <div className="grid gap-1">
                                            <Label className="text-xs">{t('Max per day')}</Label>
                                            <Input type="number" min={5} max={100} value={warm.data.max_volume} onChange={(e) => warm.setData('max_volume', Number(e.target.value))} />
                                        </div>
                                    </div>
                                    <InputError message={errors.number_ids} />
                                    <Button type="submit" variant="gradient" className="w-fit" disabled={warm.processing || warm.data.number_ids.length < 2}>
                                        <Flame className="size-4" />
                                        {t('Start warm-up')}
                                    </Button>
                                </form>
                            ))}
                    </Card>
                </div>
            </PageBody>
            <MediaPicker open={picking !== null} onOpenChange={(o) => !o && setPicking(null)} kinds={picking === 'photo' ? ['image'] : [status.data.type]} onPick={(m) => (picking === 'photo' ? setPhoto(m) : setStatusMedia(m))} />
        </>
    );
}

const numberLabel = (n: { name?: string | null; phone?: string | null }) => n.name || (n.phone ? `+${n.phone}` : 'Number');

NumberTools.layout = ({ number }: Props) => ({
    breadcrumbs: [
        { title: 'Numbers', href: '/numbers' },
        { title: numberLabel(number), href: `/numbers/${number.id}`, raw: true },
        { title: 'Profile & tools', href: `/numbers/${number.id}/tools` },
    ],
});
