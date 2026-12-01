import { Head, router, useForm } from '@inertiajs/react';
import { Copy, Crown, Download, Loader2, Megaphone, Pencil, Plus, RefreshCw, RotateCcw, UserPlus, UsersRound, X } from 'lucide-react';
import type { FormEvent } from 'react';
import { useEffect, useState } from 'react';
import { ContactSearch } from '@/components/contacts/contact-search';
import type { Picked } from '@/components/contacts/contact-search';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import type { MediaItem } from '@/components/messaging/media-picker';
import { MediaPicker } from '@/components/messaging/media-picker';
import { relativeTime } from '@/components/numbers/number-card';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Textarea } from '@/components/ui/textarea';
import { useClipboard } from '@/hooks/use-clipboard';
import { useTrans } from '@/hooks/use-trans';
import { formatPhone } from '@/lib/phone';
import { postJson } from '@/lib/http';

type Group = { id: number; jid: string; subject: string | null; description: string | null; size: number; is_admin: boolean; announce: boolean; synced_at: string | null };
type Post = { id: number; name: string; group_jids: string[]; status: string; repeat: string; scheduled_at: string | null; results: Record<string, string> | null; runs: number };
type Props = {
    numbers: { id: number; name: string | null; phone: string | null; status: string }[];
    numberId: number | null;
    groups: Group[];
    posts: Post[];
    templates: { id: number; name: string }[];
    tags: { id: number; name: string }[];
    timezone: string;
    canManage: boolean;
};

function PeoplePicker({ picked, setPicked, max }: { picked: Picked[]; setPicked: (p: Picked[]) => void; max: number }) {
    const { t } = useTrans();

    return (
        <div className="grid gap-2">
            <ContactSearch picked={picked} onPick={(c) => picked.length < max && setPicked([...picked, c])} />
            <div className="flex flex-wrap gap-1.5">
                {picked.map((c) => (
                    <span key={c.id} className="inline-flex items-center gap-1 rounded-full border py-0.5 pr-1 pl-2.5 text-xs">
                        {c.name || formatPhone(c.phone)}
                        <button type="button" onClick={() => setPicked(picked.filter((x) => x.id !== c.id))} aria-label={t('Remove')}>
                            <X className="size-3" />
                        </button>
                    </span>
                ))}
            </div>
            <p className="text-xs text-muted-foreground">{t('Up to :max people at a time; at most 100 a day per number.', { max })}</p>
        </div>
    );
}

function GroupSheet({ group, onClose, canManage }: { group: Group; onClose: () => void; canManage: boolean }) {
    const { t } = useTrans();
    const [, copy] = useClipboard();
    const [data, setData] = useState<{ members: { phone: string | null; admin: string | null; name: string | null; is_contact: boolean }[]; invite: string | null } | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [picked, setPicked] = useState<Picked[]>([]);
    const [edit, setEdit] = useState(false);
    const [photo, setPhoto] = useState<MediaItem | null>(null);
    const [picking, setPicking] = useState(false);
    const form = useForm({ subject: group.subject ?? '', description: group.description ?? '' });
    const imp = useForm({ tag: `Group: ${group.subject ?? ''}`.slice(0, 50) });

    useEffect(() => {
        fetch(`/groups/${group.id}`, { headers: { Accept: 'application/json' } })
            .then(async (r) => (r.ok ? setData(await r.json()) : setError(((await r.json().catch(() => ({}))) as { errors?: Record<string, string[]> }).errors?.number?.[0] ?? t('Could not load the group.'))))
            .catch(() => setError(t('Could not load the group.')));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [group.id]);

    const invite = data?.invite ? `https://chat.whatsapp.com/${data.invite}` : null;

    return (
        <Sheet open onOpenChange={(o) => !o && onClose()}>
            <SheetContent className="w-full overflow-y-auto sm:max-w-lg">
                <SheetHeader>
                    <SheetTitle className="flex items-center gap-2">
                        {group.subject || t('Unnamed group')}
                        {group.is_admin && <Badge variant="brand">{t('Admin')}</Badge>}
                    </SheetTitle>
                    <SheetDescription>{t(':n members', { n: group.size })}</SheetDescription>
                </SheetHeader>
                <div className="grid gap-5 px-4 pb-6">
                    {error && <p className="text-sm text-destructive-foreground">{error}</p>}
                    {!data && !error && <Loader2 className="mx-auto my-6 animate-spin text-muted-foreground" />}

                    {invite && (
                        <section className="grid gap-2 rounded-xl border p-3 text-sm">
                            <span className="font-medium">{t('Invite link')}</span>
                            <div className="flex gap-2">
                                <Input value={invite} readOnly className="h-9 font-mono text-xs" aria-label={t('Invite link')} />
                                <Button size="icon" variant="outline" className="size-9" onClick={() => copy(invite)} aria-label={t('Copy')}>
                                    <Copy className="size-4" />
                                </Button>
                                {canManage && (
                                    <Button
                                        size="icon"
                                        variant="outline"
                                        className="size-9"
                                        aria-label={t('Reset link')}
                                        onClick={async () => {
                                            if (!confirm(t('Reset the invite link? The old link stops working.'))) return;
                                            const r = await postJson<{ invite: string }>(`/groups/${group.id}/invite-reset`);
                                            r.ok && setData((d) => (d ? { ...d, invite: r.data.invite } : d));
                                        }}
                                    >
                                        <RotateCcw className="size-4" />
                                    </Button>
                                )}
                            </div>
                        </section>
                    )}

                    {canManage && group.is_admin && (
                        <section className="grid gap-2">
                            <button type="button" className="flex items-center gap-2 text-sm font-medium" onClick={() => setEdit((e) => !e)}>
                                <Pencil className="size-4" />
                                {t('Edit name, description or photo')}
                            </button>
                            {edit && (
                                <form
                                    className="grid gap-2"
                                    onSubmit={(e: FormEvent) => {
                                        e.preventDefault();
                                        form.transform((d) => ({ ...d, photo_id: photo?.id ?? null }) as typeof d);
                                        form.patch(`/groups/${group.id}`, { preserveScroll: true });
                                    }}
                                >
                                    <Input value={form.data.subject} onChange={(e) => form.setData('subject', e.target.value)} maxLength={100} aria-label={t('Group name')} />
                                    <Textarea rows={3} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} aria-label={t('Description')} placeholder={t('Description')} />
                                    <div className="flex items-center gap-2 text-sm">
                                        <Button type="button" size="sm" variant="outline" onClick={() => setPicking(true)}>
                                            {photo ? t('Change photo') : t('Choose photo')}
                                        </Button>
                                        {photo && <span className="truncate text-xs text-muted-foreground">{photo.name}</span>}
                                    </div>
                                    <Button type="submit" size="sm" variant="gradient" className="w-fit" disabled={form.processing}>
                                        {t('Save')}
                                    </Button>
                                </form>
                            )}
                            <MediaPicker open={picking} onOpenChange={setPicking} kinds={['image']} onPick={setPhoto} />
                        </section>
                    )}

                    {canManage && group.is_admin && (
                        <section className="grid gap-2">
                            <span className="flex items-center gap-2 text-sm font-medium">
                                <UserPlus className="size-4" />
                                {t('Add people from your contacts')}
                            </span>
                            <PeoplePicker picked={picked} setPicked={setPicked} max={20} />
                            <Button size="sm" className="w-fit" disabled={!picked.length} onClick={() => router.post(`/groups/${group.id}/participants`, { contact_ids: picked.map((p) => p.id) }, { preserveScroll: true, onSuccess: () => setPicked([]) })}>
                                {t('Add :n people', { n: picked.length })}
                            </Button>
                        </section>
                    )}

                    {data && (
                        <section className="grid gap-2">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <span className="text-sm font-medium">{t('Members')}</span>
                                {canManage && (
                                    <div className="flex gap-1.5">
                                        <Button size="sm" variant="outline" asChild>
                                            <a href={`/groups/${group.id}/export`}>
                                                <Download className="size-3.5" />
                                                CSV
                                            </a>
                                        </Button>
                                    </div>
                                )}
                            </div>
                            {canManage && (
                                <form
                                    className="flex gap-2"
                                    onSubmit={(e: FormEvent) => {
                                        e.preventDefault();
                                        imp.post(`/groups/${group.id}/import`, { preserveScroll: true });
                                    }}
                                >
                                    <Input value={imp.data.tag} onChange={(e) => imp.setData('tag', e.target.value)} className="h-9" aria-label={t('Tag for imported members')} />
                                    <Button type="submit" size="sm" variant="gradient" disabled={imp.processing}>
                                        {t('Save to contacts')}
                                    </Button>
                                </form>
                            )}
                            <ul className="divide-y rounded-xl border text-sm">
                                {data.members.map((m, i) => (
                                    <li key={(m.phone ?? 'h') + i} className="flex items-center gap-2 px-3 py-2">
                                        <span className="min-w-0 flex-1">
                                            <span className="block truncate">{m.name || (m.phone ? formatPhone(m.phone) : t('Hidden number'))}</span>
                                            {m.name && m.phone && <span className="text-xs text-muted-foreground tabular">{formatPhone(m.phone)}</span>}
                                        </span>
                                        {m.admin && <Crown className="size-3.5 text-[var(--tile-amber)]" aria-label={t('Admin')} />}
                                        {m.is_contact && <Badge variant="outline">{t('Contact')}</Badge>}
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )}
                </div>
            </SheetContent>
        </Sheet>
    );
}

function PostDialog({ open, onOpenChange, p }: { open: boolean; onOpenChange: (o: boolean) => void; p: Props }) {
    const { t } = useTrans();
    const [media, setMedia] = useState<MediaItem | null>(null);
    const [picking, setPicking] = useState(false);
    const form = useForm({ name: '', group_ids: [] as number[], template_id: '', text: '', repeat: 'none', schedule_at: '' });
    const d = form.data;
    const errors = form.errors as Record<string, string | undefined>;

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto rounded-2xl sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>{t('Post to groups')}</DialogTitle>
                    <DialogDescription>{t('Groups get the post one by one with a 15–45 second pause. Spintax is varied for every group.')}</DialogDescription>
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
                                <Textarea rows={4} value={d.text} onChange={(e) => form.setData('text', e.target.value)} placeholder={t('{Good morning|Hello} everyone! Today\'s offer…')} aria-label={t('Message')} />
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
                        { label: t('Groups'), value: p.groups.length },
                        { label: t('Where you are admin'), value: p.groups.filter((g) => g.is_admin).length },
                        { label: t('Members (total)'), value: p.groups.reduce((a, g) => a + g.size, 0).toLocaleString() },
                        { label: t('Scheduled posts'), value: p.posts.filter((x) => x.status === 'scheduled').length },
                    ]}
                    actions={
                        number && (
                            <>
                                <Button variant="outline" disabled={number.status !== 'connected' || syncing} onClick={() => router.post(`/groups/sync/${number.id}`, {}, { preserveScroll: true, onStart: () => setSyncing(true), onFinish: () => setSyncing(false) })}>
                                    {syncing ? <Loader2 className="animate-spin" /> : <RefreshCw />}
                                    {t('Refresh groups')}
                                </Button>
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
                                    {g.is_admin && <Badge variant="brand">{t('Admin')}</Badge>}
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
