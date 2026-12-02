import { Head, router, useForm } from '@inertiajs/react';
import { BadgeCheck, Heart, Info, Link2, Loader2, Megaphone, Pencil, Plus, RadioTower, RefreshCw, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useEffect, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import type { MediaItem } from '@/components/messaging/media-picker';
import { MediaPicker } from '@/components/messaging/media-picker';
import { relativeTime } from '@/components/numbers/number-card';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Sparkline } from '@/components/ui/sparkline';
import { MessageEditor } from '@/components/messaging/message-editor';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/hooks/use-trans';
import { formatPhone } from '@/lib/phone';

type Num = { id: number; name: string | null; phone: string | null; status: string };
type Channel = {
    id: number; wa_number_id: number; jid: string; name: string; description: string | null; invite: string | null; followers: number | null; role: string | null;
    verified: boolean; followers_history: Record<string, number> | null; synced_at: string | null; can_post: boolean; number: Num | null;
};
type Post = { id: number; wa_channel_id: number; type: string; text: string | null; repeat: string; status: string; error: string | null; runs: number; channel: string | null; media: string | null; scheduled_at: string | null; sent_at: string | null };
type Props = { numbers: Num[]; channels: Channel[]; posts: Post[]; timezone: string; canManage: boolean };

const opts = { preserveScroll: true };

function NumberSelect({ numbers, value, onChange }: { numbers: Num[]; value: string; onChange: (v: string) => void }) {
    const { t } = useTrans();

    return (
        <Select value={value} onValueChange={onChange}>
            <SelectTrigger aria-label={t('Number')}><SelectValue placeholder={t('Choose a number')} /></SelectTrigger>
            <SelectContent>
                {numbers.map((n) => (
                    <SelectItem key={n.id} value={String(n.id)} disabled={n.status !== 'connected'}>
                        {n.name || (n.phone ? formatPhone(n.phone) : `#${n.id}`)}{n.status !== 'connected' && ` (${t('not connected')})`}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

function AddDialog({ open, onOpenChange, numbers }: { open: boolean; onOpenChange: (o: boolean) => void; numbers: Num[] }) {
    const { t } = useTrans();
    const [mode, setMode] = useState<'create' | 'link'>('create');
    const first = String(numbers.find((n) => n.status === 'connected')?.id ?? '');
    const form = useForm({ number_id: first, name: '', description: '', invite: '' });
    const err = form.errors as Record<string, string | undefined>;
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(mode === 'create' ? '/channels' : '/channels/link', { ...opts, onSuccess: () => { form.reset(); onOpenChange(false); } });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="rounded-2xl sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{t('Add a channel')}</DialogTitle>
                    <DialogDescription>{t('Create a new WhatsApp Channel, or add one your number already owns or administers.')}</DialogDescription>
                </DialogHeader>
                <div className="flex gap-1.5" role="tablist">
                    {(['create', 'link'] as const).map((m) => (
                        <Button key={m} type="button" size="sm" variant={mode === m ? 'default' : 'outline'} onClick={() => setMode(m)} role="tab" aria-selected={mode === m}>
                            {m === 'create' ? t('Create new') : t('Add existing')}
                        </Button>
                    ))}
                </div>
                <form className="grid gap-4" onSubmit={submit}>
                    <div className="grid gap-2">
                        <Label>{t('Number')}</Label>
                        <NumberSelect numbers={numbers} value={form.data.number_id} onChange={(v) => form.setData('number_id', v)} />
                        <InputError message={err.number_id} />
                    </div>
                    {mode === 'create' ? (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="ch-name">{t('Channel name')}</Label>
                                <Input id="ch-name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} maxLength={100} required />
                                <InputError message={form.errors.name} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="ch-desc">{t('Description')}</Label>
                                <Textarea id="ch-desc" rows={3} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
                            </div>
                        </>
                    ) : (
                        <div className="grid gap-2">
                            <Label htmlFor="ch-invite">{t('Channel link')}</Label>
                            <Input id="ch-invite" value={form.data.invite} onChange={(e) => form.setData('invite', e.target.value)} placeholder="https://whatsapp.com/channel/0029Va…" required />
                            <InputError message={err.invite} />
                        </div>
                    )}
                    <DialogFooter>
                        <Button type="submit" variant="gradient" disabled={form.processing || !form.data.number_id}>
                            {form.processing && <Loader2 className="animate-spin" />}
                            {mode === 'create' ? t('Create channel') : t('Add channel')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function PostDialog({ open, onOpenChange, channels, timezone, preset }: { open: boolean; onOpenChange: (o: boolean) => void; channels: Channel[]; timezone: string; preset: number | null }) {
    const { t } = useTrans();
    const postable = channels.filter((c) => c.can_post);
    const [media, setMedia] = useState<MediaItem | null>(null);
    const [picking, setPicking] = useState(false);
    const form = useForm({ channel_id: String(preset ?? postable[0]?.id ?? ''), type: 'text', text: '', repeat: 'none', schedule_at: '' });
    const d = form.data;
    const err = form.errors as Record<string, string | undefined>;

    useEffect(() => {
        if (preset) form.setData('channel_id', String(preset));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [preset]);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto rounded-2xl sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>{t('Post an update')}</DialogTitle>
                    <DialogDescription>{t('Text, image, video or a link. Post now, schedule it, or repeat it every day or week.')}</DialogDescription>
                </DialogHeader>
                <form
                    className="grid gap-4"
                    onSubmit={(e: FormEvent) => {
                        e.preventDefault();
                        form.transform((x) => ({ ...x, media_id: ['image', 'video'].includes(x.type) ? (media?.id ?? null) : null, schedule_at: x.schedule_at || null }) as typeof x);
                        form.post('/channel-posts', { ...opts, onSuccess: () => { form.reset('text', 'schedule_at'); setMedia(null); onOpenChange(false); } });
                    }}
                >
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label>{t('Channel')}</Label>
                            <Select value={d.channel_id} onValueChange={(v) => form.setData('channel_id', v)}>
                                <SelectTrigger aria-label={t('Channel')}><SelectValue /></SelectTrigger>
                                <SelectContent>{postable.map((c) => <SelectItem key={c.id} value={String(c.id)}>{c.name}</SelectItem>)}</SelectContent>
                            </Select>
                            <InputError message={err.channel_id} />
                        </div>
                        <div className="grid gap-2">
                            <Label>{t('Type')}</Label>
                            <Select value={d.type} onValueChange={(v) => form.setData('type', v)}>
                                <SelectTrigger aria-label={t('Type')}><SelectValue /></SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="text">{t('Text')}</SelectItem>
                                    <SelectItem value="image">{t('Image')}</SelectItem>
                                    <SelectItem value="video">{t('Video')}</SelectItem>
                                    <SelectItem value="link">{t('Link')}</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                    {['image', 'video'].includes(d.type) && (
                        <div className="flex items-center gap-2 text-sm">
                            <Button type="button" size="sm" variant="outline" onClick={() => setPicking(true)}>{media ? t('Change file') : t('Choose from media')}</Button>
                            {media && <span className="truncate text-xs text-muted-foreground">{media.name}</span>}
                            <InputError message={err.media_id} />
                        </div>
                    )}
                    <div className="grid gap-2">
                        <Label htmlFor="cp-text">{['image', 'video'].includes(d.type) ? t('Caption') : t('Text')}</Label>
                        <MessageEditor id="cp-text" rows={4} value={d.text} onChange={(v) => form.setData('text', v)} hint={d.type === 'link' ? t('e.g. New arrivals are live 👉 {{business_website}}') : t('e.g. {{greeting}} everyone! What\'s new at {{business_name}} today…')} />
                        <InputError message={err.text} />
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="cp-at">{t('When (empty = now)')}</Label>
                            <Input id="cp-at" type="datetime-local" value={d.schedule_at} onChange={(e) => form.setData('schedule_at', e.target.value)} />
                            <p className="text-xs text-muted-foreground">{t('Time zone: :tz', { tz: timezone })}</p>
                        </div>
                        <div className="grid gap-2">
                            <Label>{t('Repeat')}</Label>
                            <Select value={d.repeat} onValueChange={(v) => form.setData('repeat', v)}>
                                <SelectTrigger aria-label={t('Repeat')}><SelectValue /></SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">{t('Once')}</SelectItem>
                                    <SelectItem value="daily">{t('Every day')}</SelectItem>
                                    <SelectItem value="weekly">{t('Every week')}</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                    <DialogFooter>
                        <Button type="submit" variant="gradient" disabled={form.processing || !d.channel_id}>{d.schedule_at ? t('Schedule') : t('Post now')}</Button>
                    </DialogFooter>
                </form>
                <MediaPicker open={picking} onOpenChange={setPicking} kinds={d.type === 'video' ? ['video'] : ['image']} onPick={setMedia} />
            </DialogContent>
        </Dialog>
    );
}

function ChannelSheet({ channel, onClose, canManage, onPost }: { channel: Channel; onClose: () => void; canManage: boolean; onPost: () => void }) {
    const { t, locale } = useTrans();
    const [reactions, setReactions] = useState<{ server_id: string; reactions: { code: string; count: number }[]; views: number | null }[] | null>(null);
    const [rxError, setRxError] = useState<string | null>(null);
    const [photo, setPhoto] = useState<MediaItem | null>(null);
    const [picking, setPicking] = useState(false);
    const form = useForm({ name: channel.name, description: channel.description ?? '' });
    const history = Object.entries(channel.followers_history ?? {}).sort(([a], [b]) => a.localeCompare(b)).map(([, v]) => v);

    useEffect(() => {
        void fetch(`/channels/${channel.id}/reactions`, { headers: { Accept: 'application/json' } })
            .then(async (r) => (r.ok ? setReactions(((await r.json()) as { posts: NonNullable<typeof reactions> }).posts) : setRxError(t('Reactions are not available right now.'))))
            .catch(() => setRxError(t('Reactions are not available right now.')));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [channel.id]);

    return (
        <Sheet open onOpenChange={(o) => !o && onClose()}>
            <SheetContent className="w-full overflow-y-auto sm:max-w-lg">
                <SheetHeader>
                    <SheetTitle className="flex items-center gap-2">{channel.name}{channel.verified && <BadgeCheck className="size-4 text-brand" />}</SheetTitle>
                    <SheetDescription>{channel.role ? t('Your role: :role', { role: t(channel.role.charAt(0) + channel.role.slice(1).toLowerCase()) }) : ''}</SheetDescription>
                </SheetHeader>
                <div className="grid gap-5 px-4 pb-6">
                    <section className="flex items-end justify-between gap-3 rounded-xl border p-4">
                        <div>
                            <div className="text-xs text-muted-foreground">{t('Followers')}</div>
                            <div className="text-2xl font-semibold tabular">{channel.followers?.toLocaleString() ?? '—'}</div>
                            {channel.synced_at && <div className="text-xs text-muted-foreground">{t('updated :when', { when: relativeTime(channel.synced_at, locale) ?? '' })}</div>}
                        </div>
                        {history.length > 1 && <Sparkline data={history} className="h-10 w-32" />}
                        <Button size="sm" variant="outline" onClick={() => router.post(`/channels/${channel.id}/refresh`, {}, opts)}><RefreshCw className="size-3.5" />{t('Refresh')}</Button>
                    </section>
                    <p className="flex gap-2 rounded-xl bg-muted/60 p-3 text-xs text-muted-foreground" data-test="no-follower-list">
                        <Info className="mt-0.5 size-4 shrink-0" />
                        {t('WhatsApp shows channel owners only the number of followers, not who they are. Follower lists cannot be viewed or exported.')}
                    </p>
                    {channel.invite && (
                        <div className="grid gap-1 text-sm">
                            <span className="font-medium">{t('Channel link')}</span>
                            <Input readOnly value={`https://whatsapp.com/channel/${channel.invite}`} className="h-9 font-mono text-xs" aria-label={t('Channel link')} />
                        </div>
                    )}
                    {canManage && channel.can_post && (
                        <Button variant="gradient" className="w-fit" onClick={onPost}><Megaphone />{t('Post an update')}</Button>
                    )}
                    <section className="grid gap-2">
                        <h3 className="flex items-center gap-1.5 text-sm font-medium"><Heart className="size-4" />{t('Reactions on recent posts')}</h3>
                        {rxError && <p className="text-xs text-muted-foreground">{rxError}</p>}
                        {!reactions && !rxError && <Loader2 className="mx-auto animate-spin text-muted-foreground" />}
                        {reactions && reactions.length === 0 && <p className="text-xs text-muted-foreground">{t('No posts yet.')}</p>}
                        {reactions && reactions.length > 0 && (
                            <ul className="divide-y rounded-xl border text-sm" data-test="channel-reactions">
                                {reactions.map((p) => (
                                    <li key={p.server_id} className="flex flex-wrap items-center gap-2 px-3 py-2">
                                        <span className="text-xs text-muted-foreground">#{p.server_id}</span>
                                        <span className="flex flex-1 flex-wrap gap-1.5">{p.reactions.length ? p.reactions.map((r) => <span key={r.code} className="rounded-full bg-muted px-2 py-0.5 text-xs">{r.code} {r.count}</span>) : <span className="text-xs text-muted-foreground">{t('No reactions')}</span>}</span>
                                        {p.views !== null && <span className="text-xs text-muted-foreground">{t(':n views', { n: p.views })}</span>}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                    {canManage && channel.can_post && (
                        <form className="grid gap-2" onSubmit={(e: FormEvent) => { e.preventDefault(); form.transform((x) => ({ ...x, photo_id: photo?.id ?? null }) as typeof x); form.patch(`/channels/${channel.id}`, opts); }}>
                            <span className="flex items-center gap-2 text-sm font-medium"><Pencil className="size-4" />{t('Name, description and photo')}</span>
                            <Input value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} maxLength={100} aria-label={t('Channel name')} />
                            <Textarea rows={3} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} aria-label={t('Description')} />
                            <div className="flex items-center gap-2 text-sm">
                                <Button type="button" size="sm" variant="outline" onClick={() => setPicking(true)}>{photo ? t('Change photo') : t('Choose photo')}</Button>
                                {photo && <span className="truncate text-xs text-muted-foreground">{photo.name}</span>}
                            </div>
                            <Button type="submit" size="sm" variant="gradient" className="w-fit" disabled={form.processing}>{t('Save')}</Button>
                            <MediaPicker open={picking} onOpenChange={setPicking} kinds={['image']} onPick={setPhoto} />
                        </form>
                    )}
                    {canManage && (
                        <Button variant="ghost" className="w-fit text-destructive-foreground" onClick={() => confirm(t('Stop managing this channel here? It stays on WhatsApp.')) && router.delete(`/channels/${channel.id}`, { ...opts, onSuccess: onClose })}>
                            <Trash2 />{t('Remove from workspace')}
                        </Button>
                    )}
                </div>
            </SheetContent>
        </Sheet>
    );
}

export default function Channels(p: Props) {
    const { t, locale } = useTrans();
    const [adding, setAdding] = useState(false);
    const [posting, setPosting] = useState<number | null | false>(false);
    const [open, setOpen] = useState<Channel | null>(null);
    const status: Record<string, string> = { scheduled: t('Scheduled'), sending: t('Sending'), sent: t('Sent'), failed: t('Failed'), cancelled: t('Cancelled') };
    const total = p.channels.reduce((a, c) => a + (c.followers ?? 0), 0);

    return (
        <>
            <Head title={t('Channels')} />
            <PageBody>
                <PageHeader
                    icon={RadioTower}
                    tone="teal"
                    title={t('Channels')}
                    description={t('Broadcast updates to your WhatsApp Channel followers: post now, schedule, or repeat.')}
                    stats={[
                        { label: t('Channels'), value: p.channels.length },
                        { label: t('Followers (total)'), value: total.toLocaleString() },
                        { label: t('Scheduled posts'), value: p.posts.filter((x) => x.status === 'scheduled').length },
                    ]}
                    actions={
                        p.canManage && (
                            <>
                                <Button variant="outline" onClick={() => setAdding(true)} disabled={!p.numbers.some((n) => n.status === 'connected')}><Plus />{t('Add channel')}</Button>
                                <Button variant="gradient" onClick={() => setPosting(null)} disabled={!p.channels.some((c) => c.can_post)}><Megaphone />{t('Post an update')}</Button>
                            </>
                        )
                    }
                />
                {p.channels.length === 0 ? (
                    <EmptyState icon={RadioTower} title={t('No channels yet')} description={t('Create a WhatsApp Channel or add one your number administers, then post updates to every follower at once.')} />
                ) : (
                    <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3" data-test="channel-list">
                        {p.channels.map((c) => (
                            <li key={c.id}>
                                <button type="button" onClick={() => setOpen(c)} className="flex w-full items-start gap-3 rounded-2xl border bg-card/80 p-4 text-left shadow-soft hover-lift">
                                    <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-[color-mix(in_oklab,var(--tile-teal)_18%,transparent)]"><RadioTower className="size-5" /></span>
                                    <span className="min-w-0 flex-1">
                                        <span className="flex items-center gap-1 truncate font-medium">{c.name}{c.verified && <BadgeCheck className="size-3.5 text-brand" />}</span>
                                        <span className="text-xs text-muted-foreground">{t(':n followers', { n: (c.followers ?? 0).toLocaleString() })} · {c.number?.name || (c.number?.phone ? formatPhone(c.number.phone) : '')}</span>
                                    </span>
                                    {c.can_post ? <Badge variant="brand">{t(c.role === 'OWNER' ? 'Owner' : 'Admin')}</Badge> : <Badge variant="muted">{t('Follower')}</Badge>}
                                </button>
                            </li>
                        ))}
                    </ul>
                )}
                <p className="flex items-center gap-2 text-xs text-muted-foreground"><Link2 className="size-3.5" />{t('WhatsApp does not provide follower lists for channels, so followers cannot be exported. You see the follower count and reactions.')}</p>
                {p.posts.length > 0 && (
                    <section className="grid gap-2">
                        <h2 className="text-sm font-medium">{t('Channel posts')}</h2>
                        <ul className="grid gap-2">
                            {p.posts.map((x) => (
                                <li key={x.id} className="flex flex-wrap items-center gap-3 rounded-xl border bg-card/80 px-4 py-3 text-sm">
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate font-medium">{x.text || x.media || t(x.type)}</span>
                                        <span className="text-xs text-muted-foreground">
                                            {x.channel} · {t(x.type)}
                                            {x.repeat !== 'none' && ` · ${x.repeat === 'daily' ? t('Every day') : t('Every week')}`}
                                            {x.status === 'scheduled' && x.scheduled_at && ` · ${t('next :when', { when: relativeTime(x.scheduled_at, locale) ?? '' })}`}
                                            {x.error && ` · ${x.error}`}
                                        </span>
                                    </span>
                                    <Badge variant={x.status === 'sent' ? 'secondary' : x.status === 'failed' ? 'danger' : x.status === 'cancelled' ? 'outline' : 'brand'}>{status[x.status] ?? x.status}</Badge>
                                    {p.canManage && ['scheduled', 'sending'].includes(x.status) && (
                                        <Button size="sm" variant="ghost" onClick={() => router.post(`/channel-posts/${x.id}/cancel`, {}, opts)}>{t('Cancel')}</Button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </PageBody>
            <AddDialog open={adding} onOpenChange={setAdding} numbers={p.numbers} />
            <PostDialog open={posting !== false} onOpenChange={(o) => !o && setPosting(false)} channels={p.channels} timezone={p.timezone} preset={posting || null} />
            {open && <ChannelSheet channel={open} onClose={() => setOpen(null)} canManage={p.canManage} onPost={() => { setPosting(open.id); setOpen(null); }} />}
        </>
    );
}

Channels.layout = { breadcrumbs: [{ title: 'Channels', href: '/channels' }] };
