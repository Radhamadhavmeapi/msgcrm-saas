import { Head, router, useForm } from '@inertiajs/react';
import { Bot, Loader2, Megaphone, Plus, RefreshCw, ShieldCheck, UsersRound } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import type { Picked } from '@/components/contacts/contact-search';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import type { MediaItem } from '@/components/messaging/media-picker';
import { MediaPicker } from '@/components/messaging/media-picker';
import { relativeTime } from '@/components/numbers/number-card';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { ExportMenu } from '@/components/export-menu';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { MessageEditor } from '@/components/messaging/message-editor';
import { useTrans } from '@/hooks/use-trans';
import { formatPhone } from '@/lib/phone';

import type { Group } from '@/components/groups/group-sheet';
import { GroupSheet, PeoplePicker } from '@/components/groups/group-sheet';
type Post = { id: number; name: string; group_jids: string[]; status: string; repeat: string; scheduled_at: string | null; results: Record<string, string> | null; runs: number };
type Props = {
    numbers: { id: number; name: string | null; phone: string | null; status: string }[];
    numberId: number | null;
    groups: Group[];
    overview: { members: number; joins_7d: number; leaves_7d: number; moderated_7d: number; group_daily_cap: number | null } | null;
    posts: Post[];
    templates: { id: number; name: string }[];
    tags: { id: number; name: string }[];
    timezone: string;
    canManage: boolean;
};

function PostDialog({ open, onOpenChange, p }: { open: boolean; onOpenChange: (o: boolean) => void; p: Props }) {
    const { t } = useTrans();
    const [media, setMedia] = useState<MediaItem | null>(null);
    const [picking, setPicking] = useState(false);
    const form = useForm({ name: '', group_ids: [] as number[], template_id: '', text: '', repeat: 'none', schedule_at: '', delay_min: 15, delay_max: 45 });
    const d = form.data;
    const errors = form.errors as Record<string, string | undefined>;

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto rounded-2xl sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>{t('Post to groups')}</DialogTitle>
                    <DialogDescription>{t('Groups get the post one by one with a random pause in between. Spintax is varied for every group.')}</DialogDescription>
                </DialogHeader>
                <form
                    className="grid gap-4"
                    onSubmit={(e: FormEvent) => {
                        e.preventDefault();
                        form.transform((x) => ({ ...x, number_id: p.numberId, template_id: x.template_id || null, media_id: x.template_id ? null : (media?.id ?? null), schedule_at: x.schedule_at || null }) as typeof x);
                        form.post('/group-posts', { preserveScroll: true, onSuccess: () => { form.reset(); setMedia(null); onOpenChange(false); } });
                    }}
                >
                    <div className="grid gap-2">
                        <Label htmlFor="gp-name">{t('Name')}</Label>
                        <Input id="gp-name" value={d.name} onChange={(e) => form.setData('name', e.target.value)} required placeholder={t('e.g. Daily deal')} />
                    </div>
                    <fieldset className="grid gap-1.5">
                        <legend className="mb-1 text-sm font-medium">{t('Groups')}</legend>
                        <div className="max-h-44 overflow-y-auto rounded-xl border p-2">
                            {p.groups.map((g) => (
                                <label key={g.id} className="flex items-center gap-2 rounded-md px-1.5 py-1 text-sm hover:bg-accent">
                                    <Checkbox checked={d.group_ids.includes(g.id)} onCheckedChange={(v) => form.setData('group_ids', v ? [...d.group_ids, g.id] : d.group_ids.filter((x) => x !== g.id))} />
                                    <span className="flex-1 truncate">{g.subject || g.jid}</span>
                                    {g.announce && !g.is_admin && <span className="text-[10px] text-muted-foreground">{t('admins only')}</span>}
                                </label>
                            ))}
                        </div>
                        <InputError message={errors.group_ids} />
                    </fieldset>
                    <div className="grid gap-2">
                        <Label>{t('Message')}</Label>
                        <Select value={d.template_id || 'text'} onValueChange={(v) => form.setData('template_id', v === 'text' ? '' : v)}>
                            <SelectTrigger aria-label={t('Template')}>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="text">{t('Write a message')}</SelectItem>
                                {p.templates.map((x) => (
                                    <SelectItem key={x.id} value={String(x.id)}>
                                        {t('Template: :name', { name: x.name })}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        {!d.template_id && (
                            <>
                                <MessageEditor rows={4} value={d.text} onChange={(v) => form.setData('text', v)} aria-label={t('Message')} hint={t('e.g. {Good morning|Hello} everyone! Today\'s offer… Group posts have no contact, so use business and date variables.')} />
                                <div className="flex items-center gap-2 text-xs">
                                    <Button type="button" size="sm" variant="outline" onClick={() => setPicking(true)}>
                                        {media ? t('Change attachment') : t('Attach')}
                                    </Button>
                                    {media && <span className="truncate text-muted-foreground">{media.name}</span>}
                                </div>
                            </>
                        )}
                        <InputError message={errors.text} />
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="gp-at">{t('When (empty = now)')}</Label>
                            <Input id="gp-at" type="datetime-local" value={d.schedule_at} onChange={(e) => form.setData('schedule_at', e.target.value)} />
                            <p className="text-xs text-muted-foreground">{t('Time zone: :tz', { tz: p.timezone })}</p>
                        </div>
                        <div className="grid gap-2">
                            <Label>{t('Repeat')}</Label>
                            <Select value={d.repeat} onValueChange={(v) => form.setData('repeat', v)}>
                                <SelectTrigger aria-label={t('Repeat')}>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">{t('Once')}</SelectItem>
                                    <SelectItem value="daily">{t('Every day')}</SelectItem>
                                    <SelectItem value="weekly">{t('Every week')}</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                    <div className="grid gap-2">
                        <Label>{t('Pause between groups (seconds)')}</Label>
                        <div className="flex items-center gap-2 text-sm">
                            <Input type="number" min={5} max={3600} value={d.delay_min} onChange={(e) => form.setData('delay_min', Number(e.target.value))} className="w-24" aria-label={t('Minimum pause')} />
                            –
                            <Input type="number" min={5} max={3600} value={d.delay_max} onChange={(e) => form.setData('delay_max', Number(e.target.value))} className="w-24" aria-label={t('Maximum pause')} />
                            <span className="text-xs text-muted-foreground">{t('random in this range')}</span>
                        </div>
                        <InputError message={errors.delay_max ?? errors.delay_min} />
                        {p.overview?.group_daily_cap && <p className="text-xs text-muted-foreground">{t('Daily limit: :n group posts for this number; the rest continue tomorrow.', { n: p.overview.group_daily_cap })}</p>}
                    </div>
                    <DialogFooter>
                        <Button type="submit" variant="gradient" disabled={form.processing || !d.group_ids.length}>
                            {d.schedule_at ? t('Schedule') : t('Post now')}
                        </Button>
                    </DialogFooter>
                </form>
                <MediaPicker open={picking} onOpenChange={setPicking} kinds={['image', 'video', 'audio', 'document']} onPick={setMedia} />
            </DialogContent>
        </Dialog>
    );
}

function CapControl({ numberId, cap }: { numberId: number; cap: number | null }) {
    const { t } = useTrans();
    const [v, setV] = useState(cap ? String(cap) : '');

    return (
        <form className="flex items-center gap-2 text-sm" onSubmit={(e: FormEvent) => { e.preventDefault(); router.patch(`/groups/limits/${numberId}`, { group_daily_cap: v ? Number(v) : null }, { preserveScroll: true }); }}>
            <Label htmlFor="g-cap" className="text-muted-foreground">{t('Group posts per day')}</Label>
            <Input id="g-cap" type="number" min={1} max={1000} value={v} onChange={(e) => setV(e.target.value)} placeholder={t('No limit')} className="h-9 w-28" />
            <Button type="submit" size="sm" variant="outline">{t('Save')}</Button>
        </form>
    );
}

function CreateDialog({ open, onOpenChange, numberId }: { open: boolean; onOpenChange: (o: boolean) => void; numberId: number }) {
    const { t } = useTrans();
    const [picked, setPicked] = useState<Picked[]>([]);
    const form = useForm({ subject: '' });

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="rounded-2xl sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{t('Create a group')}</DialogTitle>
                    <DialogDescription>{t('Start with a few of your contacts. Add more later or share the invite link.')}</DialogDescription>
                </DialogHeader>
                <form
                    className="grid gap-4"
                    onSubmit={(e: FormEvent) => {
                        e.preventDefault();
                        form.transform((d) => ({ ...d, number_id: numberId, contact_ids: picked.map((p) => p.id) }) as typeof d);
                        form.post('/groups', { preserveScroll: true, onSuccess: () => { form.reset(); setPicked([]); onOpenChange(false); } });
                    }}
                >
                    <div className="grid gap-2">
                        <Label htmlFor="g-subject">{t('Group name')}</Label>
                        <Input id="g-subject" value={form.data.subject} onChange={(e) => form.setData('subject', e.target.value)} maxLength={100} required />
                        <InputError message={form.errors.subject ?? (form.errors as Record<string, string>).number} />
                    </div>
                    <PeoplePicker picked={picked} setPicked={setPicked} max={20} />
                    <InputError message={(form.errors as Record<string, string>).contact_ids} />
                    <DialogFooter>
                        <Button type="submit" variant="gradient" disabled={form.processing || !picked.length}>
                            {t('Create group')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function Groups(p: Props) {
    const { t, locale } = useTrans();
    const [open, setOpen] = useState<Group | null>(null);
    const [posting, setPosting] = useState(false);
    const [creating, setCreating] = useState(false);
    const [syncing, setSyncing] = useState(false);
    const number = p.numbers.find((n) => n.id === p.numberId);
    const status: Record<string, string> = { scheduled: t('Scheduled'), sending: t('Sending'), done: t('Done'), cancelled: t('Cancelled') };

    return (
        <>
            <Head title={t('Groups')} />
            <PageBody>
                <PageHeader
                    icon={UsersRound}
                    tone="teal"
                    title={t('Groups')}
                    description={t('Your numbers\' WhatsApp groups: members, invite links, scheduled posts and more.')}
                    stats={[
                        { label: t('Groups'), value: p.groups.length, hint: t(':n as admin', { n: p.groups.filter((g) => g.is_admin).length }) },
                        { label: t('Members (total)'), value: p.groups.reduce((a, g) => a + g.size, 0).toLocaleString() },
                        { label: t('Joined · left (7 days)'), value: `+${p.overview?.joins_7d ?? 0} · −${p.overview?.leaves_7d ?? 0}` },
                        { label: t('Moderated (7 days)'), value: p.overview?.moderated_7d ?? 0, hint: t(':n scheduled posts', { n: p.posts.filter((x) => x.status === 'scheduled').length }) },
                    ]}
                    actions={
                        number && (
                            <>
                                <Button variant="outline" disabled={number.status !== 'connected' || syncing} onClick={() => router.post(`/groups/sync/${number.id}`, {}, { preserveScroll: true, onStart: () => setSyncing(true), onFinish: () => setSyncing(false) })}>
                                    {syncing ? <Loader2 className="animate-spin" /> : <RefreshCw />}
                                    {t('Refresh groups')}
                                </Button>
                                {p.canManage && p.groups.length > 0 && <ExportMenu href="/groups/export-all" label="Export all members" testId="groups-export-all" />}
                                {p.canManage && (
                                    <>
                                        <Button variant="outline" disabled={number.status !== 'connected'} onClick={() => setCreating(true)}>
                                            <Plus />
                                            {t('New group')}
                                        </Button>
                                        <Button variant="gradient" disabled={!p.groups.length} onClick={() => setPosting(true)}>
                                            <Megaphone />
                                            {t('Post to groups')}
                                        </Button>
                                    </>
                                )}
                            </>
                        )
                    }
                />
                <div className="flex flex-wrap items-center gap-3">
                {p.numbers.length > 1 && (
                    <div className="w-72">
                        <Select value={String(p.numberId ?? '')} onValueChange={(v) => router.get('/groups', { number: v }, { preserveState: false })}>
                            <SelectTrigger aria-label={t('Number')}>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {p.numbers.map((n) => (
                                    <SelectItem key={n.id} value={String(n.id)}>
                                        {n.name || (n.phone ? formatPhone(n.phone) : '#' + n.id)}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                )}
                {number && p.canManage && <CapControl numberId={number.id} cap={p.overview?.group_daily_cap ?? null} />}
                </div>
                {!number ? (
                    <EmptyState icon={UsersRound} title={t('Connect a number first')} />
                ) : p.groups.length === 0 ? (
                    <EmptyState icon={UsersRound} title={t('No groups loaded')} description={number.status === 'connected' ? t('Press "Refresh groups" to load the groups this number is in.') : t('Connect this number to load its groups.')} />
                ) : (
                    <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        {p.groups.map((g) => (
                            <li key={g.id}>
                                <button type="button" onClick={() => setOpen(g)} className="flex w-full items-start gap-3 rounded-2xl border bg-card/80 p-4 text-left shadow-soft hover-lift">
                                    <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-[color-mix(in_oklab,var(--tile-teal)_18%,transparent)] text-sm font-semibold">{(g.subject || '#').slice(0, 2).toUpperCase()}</span>
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate font-medium">{g.subject || t('Unnamed group')}</span>
                                        <span className="text-xs text-muted-foreground">{t(':n members', { n: g.size })}</span>
                                    </span>
                                    <span className="flex flex-col items-end gap-1">
                                        {g.is_admin && <Badge variant="brand">{t('Admin')}</Badge>}
                                        <span className="flex gap-1">
                                            {g.welcome_enabled && <Badge variant="muted" title={t('Welcome message on')}>👋</Badge>}
                                            {g.is_admin && g.moderation?.enabled && <Badge variant="muted" title={t('Moderation on')}><ShieldCheck className="size-3" /></Badge>}
                                            {g.auto_reply && <Badge variant="muted" title={t('Keyword auto-replies on')}><Bot className="size-3" /></Badge>}
                                        </span>
                                    </span>
                                </button>
                            </li>
                        ))}
                    </ul>
                )}
                {p.posts.length > 0 && (
                    <section className="grid gap-2">
                        <h2 className="text-sm font-medium">{t('Group posts')}</h2>
                        <ul className="grid gap-2">
                            {p.posts.map((x) => {
                                const sent = Object.values(x.results ?? {}).filter((r) => r === 'sent').length;

                                return (
                                    <li key={x.id} className="flex flex-wrap items-center gap-3 rounded-xl border bg-card/80 px-4 py-3 text-sm">
                                        <span className="min-w-0 flex-1">
                                            <span className="block truncate font-medium">{x.name}</span>
                                            <span className="text-xs text-muted-foreground">
                                                {t(':sent of :n groups', { sent, n: x.group_jids.length })}
                                                {x.repeat !== 'none' && ` · ${x.repeat === 'daily' ? t('Every day') : t('Every week')}`}
                                                {x.status === 'scheduled' && x.scheduled_at && ` · ${t('next :when', { when: relativeTime(x.scheduled_at, locale) ?? '' })}`}
                                            </span>
                                        </span>
                                        <Badge variant={x.status === 'done' ? 'secondary' : x.status === 'cancelled' ? 'outline' : 'brand'}>{status[x.status] ?? x.status}</Badge>
                                        {p.canManage && ['scheduled', 'sending'].includes(x.status) && (
                                            <Button size="sm" variant="ghost" onClick={() => router.post(`/group-posts/${x.id}/cancel`, {}, { preserveScroll: true })}>
                                                {t('Cancel')}
                                            </Button>
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                    </section>
                )}
            </PageBody>
            {open && <GroupSheet group={open} onClose={() => setOpen(null)} canManage={p.canManage} />}
            <PostDialog open={posting} onOpenChange={setPosting} p={p} />
            {number && <CreateDialog open={creating} onOpenChange={setCreating} numberId={number.id} />}
        </>
    );
}

Groups.layout = { breadcrumbs: [{ title: 'Groups', href: '/groups' }] };
