import { router, useForm } from '@inertiajs/react';
import { Copy, Crown, Loader2, MoreHorizontal, Pencil, RotateCcw, ShieldCheck, UserPlus, X } from 'lucide-react';
import type { FormEvent } from 'react';
import { useEffect, useState } from 'react';
import { Area, AreaChart, Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { ContactSearch } from '@/components/contacts/contact-search';
import type { Picked } from '@/components/contacts/contact-search';
import { ExportMenu } from '@/components/export-menu';
import InputError from '@/components/input-error';
import type { MediaItem } from '@/components/messaging/media-picker';
import { MediaPicker } from '@/components/messaging/media-picker';
import { relativeTime } from '@/components/numbers/number-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Switch } from '@/components/ui/switch';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { MessageEditor } from '@/components/messaging/message-editor';
import { Textarea } from '@/components/ui/textarea';
import { useClipboard } from '@/hooks/use-clipboard';
import { useTrans } from '@/hooks/use-trans';
import { postJson } from '@/lib/http';
import { formatPhone } from '@/lib/phone';

export type Moderation = { enabled?: boolean; links?: boolean; allow_domains?: string[]; spam?: boolean; spam_keywords?: string[]; max_warnings?: number; warn_text?: string | null };
export type Group = {
    id: number; jid: string; subject: string | null; description: string | null; size: number; is_admin: boolean; announce: boolean; locked: boolean; synced_at: string | null;
    welcome_enabled: boolean; welcome_text: string | null; auto_reply: boolean; moderation: Moderation | null;
};
type Member = { phone: string | null; jid: string | null; admin: string | null; name: string | null; is_contact: boolean; is_me: boolean };
type Analytics = {
    series: { date: string; size: number; joins: number; leaves: number; messages: number; moderated: number }[];
    totals: { joins: number; leaves: number; messages: number; moderated: number; growth: number };
    events: { phone: string | null; action: string; by_phone: string | null; created_at: string }[];
    moderation: { phone: string | null; name: string | null; reason: string; action: string; excerpt: string | null; created_at: string }[];
};

const opts = { preserveScroll: true, preserveState: true };
const axis = { stroke: 'var(--muted-foreground)', fontSize: 11, tickLine: false, axisLine: false } as const;
const tip = { contentStyle: { background: 'var(--popover)', border: '1px solid var(--border)', borderRadius: 12, fontSize: 12, color: 'var(--popover-foreground)' } };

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

export { PeoplePicker };

export function GroupSheet({ group, onClose, canManage }: { group: Group; onClose: () => void; canManage: boolean }) {
    const { t } = useTrans();
    const [data, setData] = useState<{ members: Member[]; invite: string | null } | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [tab, setTab] = useState('members');

    const load = () =>
        fetch(`/groups/${group.id}`, { headers: { Accept: 'application/json' } })
            .then(async (r) => (r.ok ? setData(await r.json()) : setError(((await r.json().catch(() => ({}))) as { errors?: Record<string, string[]> }).errors?.number?.[0] ?? t('Could not load the group.'))))
            .catch(() => setError(t('Could not load the group.')));

    useEffect(() => {
        void load();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [group.id]);

    return (
        <Sheet open onOpenChange={(o) => !o && onClose()}>
            <SheetContent className="w-full overflow-y-auto sm:max-w-xl">
                <SheetHeader>
                    <SheetTitle className="flex flex-wrap items-center gap-2">
                        {group.subject || t('Unnamed group')}
                        {group.is_admin && <Badge variant="brand">{t('Admin')}</Badge>}
                    </SheetTitle>
                    <SheetDescription>{t(':n members', { n: group.size })}</SheetDescription>
                </SheetHeader>
                <Tabs value={tab} onValueChange={setTab} className="px-4 pb-6">
                    <TabsList className="mb-4 w-full">
                        <TabsTrigger value="members">{t('Members')}</TabsTrigger>
                        <TabsTrigger value="automation" data-test="group-tab-automation">{t('Automation')}</TabsTrigger>
                        <TabsTrigger value="analytics" data-test="group-tab-analytics">{t('Analytics')}</TabsTrigger>
                        <TabsTrigger value="settings">{t('Settings')}</TabsTrigger>
                    </TabsList>
                    <TabsContent value="members">
                        {error && <p className="text-sm text-destructive-foreground">{error}</p>}
                        {!data && !error && <Loader2 className="mx-auto my-6 animate-spin text-muted-foreground" />}
                        {data && <MembersTab group={group} members={data.members} canManage={canManage} onChanged={load} />}
                    </TabsContent>
                    <TabsContent value="automation">
                        <AutomationTab group={group} canManage={canManage} />
                    </TabsContent>
                    <TabsContent value="analytics">{tab === 'analytics' && <AnalyticsTab group={group} />}</TabsContent>
                    <TabsContent value="settings">
                        <SettingsTab group={group} invite={data?.invite ?? null} canManage={canManage} setInvite={(invite) => setData((d) => (d ? { ...d, invite } : d))} />
                    </TabsContent>
                </Tabs>
            </SheetContent>
        </Sheet>
    );
}

function MembersTab({ group, members, canManage, onChanged }: { group: Group; members: Member[]; canManage: boolean; onChanged: () => void }) {
    const { t } = useTrans();
    const [picked, setPicked] = useState<Picked[]>([]);
    const [q, setQ] = useState('');
    const imp = useForm({ tag: `Group: ${group.subject ?? ''}`.slice(0, 50) });
    const act = (m: Member, action: 'promote' | 'demote' | 'remove') => {
        if (action === 'remove' && !confirm(t('Remove this member from the group?'))) return;
        router.post(`/groups/${group.id}/member`, { action, phone: m.phone, jid: m.jid }, { ...opts, onSuccess: onChanged });
    };
    const shown = members.filter((m) => !q || `${m.name ?? ''} ${m.phone ?? ''}`.toLowerCase().includes(q.toLowerCase()));

    return (
        <div className="grid gap-5">
            {canManage && group.is_admin && (
                <section className="grid gap-2">
                    <span className="flex items-center gap-2 text-sm font-medium">
                        <UserPlus className="size-4" />
                        {t('Add people from your contacts')}
                    </span>
                    <PeoplePicker picked={picked} setPicked={setPicked} max={20} />
                    <Button size="sm" className="w-fit" disabled={!picked.length} onClick={() => router.post(`/groups/${group.id}/participants`, { contact_ids: picked.map((p) => p.id) }, { ...opts, onSuccess: () => { setPicked([]); onChanged(); } })}>
                        {t('Add :n people', { n: picked.length })}
                    </Button>
                </section>
            )}
            <section className="grid gap-2">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <span className="text-sm font-medium">{t(':n members', { n: members.length })}</span>
                    {canManage && <ExportMenu size="sm" href={`/groups/${group.id}/export`} testId="group-export" />}
                </div>
                {canManage && (
                    <form className="flex gap-2" onSubmit={(e: FormEvent) => { e.preventDefault(); imp.post(`/groups/${group.id}/import`, opts); }}>
                        <Input value={imp.data.tag} onChange={(e) => imp.setData('tag', e.target.value)} className="h-9" aria-label={t('Tag for imported members')} />
                        <Button type="submit" size="sm" variant="gradient" disabled={imp.processing}>{t('Save to contacts')}</Button>
                    </form>
                )}
                {members.length > 8 && <Input value={q} onChange={(e) => setQ(e.target.value)} placeholder={t('Search members…')} className="h-9" aria-label={t('Search members')} />}
                <ul className="divide-y rounded-xl border text-sm" data-test="group-members">
                    {shown.map((m, i) => (
                        <li key={(m.jid ?? m.phone ?? 'h') + i} className="flex items-center gap-2 px-3 py-2">
                            <span className="min-w-0 flex-1">
                                <span className="block truncate">{m.is_me ? t('You (this number)') : m.name || (m.phone ? formatPhone(m.phone) : t('Hidden number'))}</span>
                                {m.name && m.phone && <span className="text-xs text-muted-foreground tabular">{formatPhone(m.phone)}</span>}
                            </span>
                            {m.admin && <Crown className="size-3.5 text-[var(--tile-amber)]" aria-label={t('Admin')} />}
                            {m.is_contact && <Badge variant="outline">{t('Contact')}</Badge>}
                            {canManage && group.is_admin && !m.is_me && (
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <Button size="icon" variant="ghost" className="size-7" aria-label={t('Member actions')}><MoreHorizontal className="size-4" /></Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end">
                                        {m.admin ? (
                                            <DropdownMenuItem onSelect={() => act(m, 'demote')}>{t('Dismiss as admin')}</DropdownMenuItem>
                                        ) : (
                                            <DropdownMenuItem onSelect={() => act(m, 'promote')}>{t('Make group admin')}</DropdownMenuItem>
                                        )}
                                        <DropdownMenuItem className="text-destructive-foreground" onSelect={() => act(m, 'remove')}>{t('Remove from group')}</DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            )}
                        </li>
                    ))}
                </ul>
            </section>
        </div>
    );
}

function AutomationTab({ group, canManage }: { group: Group; canManage: boolean }) {
    const { t } = useTrans();
    const m = group.moderation ?? {};
    const form = useForm({
        welcome_enabled: group.welcome_enabled,
        welcome_text: group.welcome_text ?? '',
        auto_reply: group.auto_reply,
        enabled: !!m.enabled,
        links: m.links ?? true,
        allow_domains: (m.allow_domains ?? []).join(', '),
        spam: m.spam ?? true,
        spam_keywords: (m.spam_keywords ?? []).join(', '),
        max_warnings: m.max_warnings ?? 1,
        warn_text: m.warn_text ?? '',
    });
    const d = form.data;
    const err = form.errors as Record<string, string | undefined>;
    const list = (s: string) => s.split(/[,\n]/).map((x) => x.trim()).filter(Boolean);
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((x) => ({
            welcome_enabled: x.welcome_enabled, welcome_text: x.welcome_text, auto_reply: x.auto_reply,
            moderation: { enabled: x.enabled, links: x.links, allow_domains: list(x.allow_domains), spam: x.spam, spam_keywords: list(x.spam_keywords), max_warnings: Number(x.max_warnings), warn_text: x.warn_text },
        }) as unknown as typeof x);
        form.patch(`/groups/${group.id}/automation`, opts);
    };
    const disabled = !canManage;

    return (
        <form onSubmit={submit} className="grid gap-5" data-test="group-automation">
            <fieldset className="grid gap-3 rounded-xl border p-4" disabled={disabled}>
                <label className="flex items-center justify-between gap-3">
                    <span className="grid">
                        <span className="text-sm font-medium">{t('Welcome new members')}</span>
                        <span className="text-xs text-muted-foreground">{t('Greets people who join, mentioning them. Joins within 20 seconds share one message.')}</span>
                    </span>
                    <Switch checked={d.welcome_enabled} onCheckedChange={(v) => form.setData('welcome_enabled', v)} aria-label={t('Welcome new members')} />
                </label>
                {d.welcome_enabled && (
                    <>
                        <MessageEditor
                            compact
                            rows={3}
                            value={d.welcome_text}
                            onChange={(v) => form.setData('welcome_text', v)}
                            aria-label={t('Welcome message')}
                            extraGroupLabel={t('Group')}
                            extraVariables={[
                                { key: 'members', label: t('New members'), description: t('@mentions of the people who joined.'), example: '@Priya @Rahul' },
                                { key: 'group', label: t('Group name'), description: t('The group\'s name.'), example: 'Pune Sweets Lovers' },
                                { key: 'count', label: t('How many joined'), description: t('Number of people in this welcome.'), example: '2' },
                            ]}
                            hint={t('e.g. Welcome {{members}} 👋 Please read the group description and keep it friendly.')}
                        />
                    </>
                )}
            </fieldset>

            <fieldset className="grid gap-3 rounded-xl border p-4" disabled={disabled}>
                <label className="flex items-center justify-between gap-3">
                    <span className="grid">
                        <span className="text-sm font-medium">{t('Keyword auto-replies in this group')}</span>
                        <span className="text-xs text-muted-foreground">{t('Your keyword rules (Automation) answer here too, at most once per rule every 5 minutes.')}</span>
                    </span>
                    <Switch checked={d.auto_reply} onCheckedChange={(v) => form.setData('auto_reply', v)} aria-label={t('Keyword auto-replies in this group')} />
                </label>
            </fieldset>

            <fieldset className="grid gap-3 rounded-xl border p-4" disabled={disabled || !group.is_admin}>
                <label className="flex items-center justify-between gap-3">
                    <span className="grid">
                        <span className="flex items-center gap-1.5 text-sm font-medium"><ShieldCheck className="size-4" />{t('Moderation')}</span>
                        <span className="text-xs text-muted-foreground">{group.is_admin ? t('Deletes unwanted messages automatically. Group admins are never moderated.') : t('Make your number an admin of this group to moderate it.')}</span>
                    </span>
                    <Switch checked={d.enabled && group.is_admin} onCheckedChange={(v) => form.setData('enabled', v)} aria-label={t('Moderation')} data-test="moderation-toggle" />
                </label>
                <InputError message={err.moderation} />
                {d.enabled && group.is_admin && (
                    <div className="grid gap-4 border-t pt-3">
                        <div className="grid gap-2">
                            <label className="flex items-center gap-2 text-sm"><Switch checked={d.links} onCheckedChange={(v) => form.setData('links', v)} />{t('Delete messages with links')}</label>
                            {d.links && (
                                <>
                                    <Input value={d.allow_domains} onChange={(e) => form.setData('allow_domains', e.target.value)} placeholder="yourshop.in, youtube.com" aria-label={t('Allowed domains')} />
                                    <p className="text-xs text-muted-foreground">{t('Links to these domains (and their subdomains) are allowed. Separate with commas.')}</p>
                                    <InputError message={Object.entries(err).find(([k]) => k.startsWith('moderation.allow_domains'))?.[1]} />
                                </>
                            )}
                        </div>
                        <div className="grid gap-2">
                            <label className="flex items-center gap-2 text-sm"><Switch checked={d.spam} onCheckedChange={(v) => form.setData('spam', v)} />{t('Spam words: warn, then remove')}</label>
                            {d.spam && (
                                <>
                                    <Textarea rows={2} value={d.spam_keywords} onChange={(e) => form.setData('spam_keywords', e.target.value)} placeholder={t('e.g. earn money, crypto, loan offer')} aria-label={t('Spam words')} />
                                    <div className="flex flex-wrap items-center gap-2 text-sm">
                                        <Label htmlFor="g-maxw">{t('Warnings before removal')}</Label>
                                        <Input id="g-maxw" type="number" min={1} max={5} value={d.max_warnings} onChange={(e) => form.setData('max_warnings', Number(e.target.value))} className="h-8 w-20" />
                                    </div>
                                    <Textarea rows={2} value={d.warn_text} onChange={(e) => form.setData('warn_text', e.target.value)} placeholder={"⚠️ {{member}}, please don't post that here ({{reason}}). Warning {{count}} of {{max}}: the next one removes you from the group."} aria-label={t('Warning message')} />
                                </>
                            )}
                        </div>
                    </div>
                )}
            </fieldset>
            {canManage && (
                <Button type="submit" variant="gradient" className="w-fit" disabled={form.processing}>
                    {form.processing && <Loader2 className="animate-spin" />}
                    {t('Save')}
                </Button>
            )}
        </form>
    );
}

function AnalyticsTab({ group }: { group: Group }) {
    const { t, locale } = useTrans();
    const [a, setA] = useState<Analytics | null>(null);
    const day = (d: string) => new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { day: 'numeric', month: 'short' }).format(new Date(d));

    useEffect(() => {
        void fetch(`/groups/${group.id}/analytics`, { headers: { Accept: 'application/json' } })
            .then(async (r) => {
                if (r.ok) setA(await r.json());
            })
            .catch(() => undefined);
    }, [group.id]);

    if (!a) return <Loader2 className="mx-auto my-6 animate-spin text-muted-foreground" />;
    const ACTION: Record<string, string> = { join: t('joined'), leave: t('left'), promote: t('made admin'), demote: t('dismissed as admin') };
    const MOD: Record<string, string> = { deleted: t('Message deleted'), warned: t('Warned'), removed: t('Removed'), failed: t('Could not act') };

    return (
        <div className="grid gap-5" data-test="group-analytics">
            <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                {[[t('Growth (30 days)'), (a.totals.growth > 0 ? '+' : '') + a.totals.growth], [t('Joined'), a.totals.joins], [t('Left'), a.totals.leaves], [t('Moderated'), a.totals.moderated]].map(([l, v]) => (
                    <div key={String(l)} className="rounded-xl border p-3">
                        <div className="text-xs text-muted-foreground">{l}</div>
                        <div className="text-lg font-semibold tabular">{v}</div>
                    </div>
                ))}
            </div>
            <section className="grid gap-2">
                <h3 className="text-sm font-medium">{t('Members over time')}</h3>
                <div className="h-44">
                    <ResponsiveContainer>
                        <AreaChart data={a.series} margin={{ left: -16, right: 6, top: 6 }}>
                            <defs>
                                <linearGradient id="g-size" x1="0" x2="0" y1="0" y2="1">
                                    <stop offset="0%" stopColor="var(--primary)" stopOpacity={0.35} />
                                    <stop offset="100%" stopColor="var(--primary)" stopOpacity={0} />
                                </linearGradient>
                            </defs>
                            <CartesianGrid vertical={false} stroke="var(--border)" />
                            <XAxis dataKey="date" {...axis} tickFormatter={day} minTickGap={24} />
                            <YAxis {...axis} allowDecimals={false} width={44} />
                            <Tooltip {...tip} labelFormatter={(d) => day(d as string)} />
                            <Area type="monotone" dataKey="size" name={t('Members')} stroke="var(--primary)" fill="url(#g-size)" strokeWidth={2} />
                        </AreaChart>
                    </ResponsiveContainer>
                </div>
            </section>
            <section className="grid gap-2">
                <h3 className="text-sm font-medium">{t('Joins and leaves')}</h3>
                <div className="h-32">
                    <ResponsiveContainer>
                        <BarChart data={a.series} margin={{ left: -16, right: 6, top: 6 }}>
                            <CartesianGrid vertical={false} stroke="var(--border)" />
                            <XAxis dataKey="date" {...axis} tickFormatter={day} minTickGap={24} />
                            <YAxis {...axis} allowDecimals={false} width={44} />
                            <Tooltip {...tip} labelFormatter={(d) => day(d as string)} />
                            <Bar dataKey="joins" name={t('Joined')} fill="var(--tile-emerald)" radius={[4, 4, 0, 0]} />
                            <Bar dataKey="leaves" name={t('Left')} fill="var(--tile-rose)" radius={[4, 4, 0, 0]} />
                        </BarChart>
                    </ResponsiveContainer>
                </div>
            </section>
            <section className="grid gap-2">
                <h3 className="text-sm font-medium">{t('Recent member activity')}</h3>
                {a.events.length === 0 ? <p className="text-xs text-muted-foreground">{t('Joins and leaves show up here from now on.')}</p> : (
                    <ul className="divide-y rounded-xl border text-xs">
                        {a.events.slice(0, 15).map((e, i) => (
                            <li key={i} className="flex justify-between gap-2 px-3 py-1.5">
                                <span>{e.phone ? formatPhone(e.phone) : t('Hidden number')} {ACTION[e.action] ?? e.action}</span>
                                <span className="text-muted-foreground">{relativeTime(e.created_at, locale)}</span>
                            </li>
                        ))}
                    </ul>
                )}
            </section>
            <section className="grid gap-2">
                <h3 className="text-sm font-medium">{t('Moderation log')}</h3>
                {a.moderation.length === 0 ? <p className="text-xs text-muted-foreground">{t('Nothing moderated yet.')}</p> : (
                    <ul className="divide-y rounded-xl border text-xs" data-test="moderation-log">
                        {a.moderation.map((l, i) => (
                            <li key={i} className="grid gap-0.5 px-3 py-1.5">
                                <span className="flex justify-between gap-2">
                                    <span className="font-medium">{MOD[l.action] ?? l.action} · {l.reason === 'link' ? t('link') : t('spam')}</span>
                                    <span className="text-muted-foreground">{relativeTime(l.created_at, locale)}</span>
                                </span>
                                <span className="text-muted-foreground">{l.name || (l.phone ? formatPhone(l.phone) : t('Hidden number'))}: {l.excerpt}</span>
                            </li>
                        ))}
                    </ul>
                )}
            </section>
        </div>
    );
}

function SettingsTab({ group, invite, canManage, setInvite }: { group: Group; invite: string | null; canManage: boolean; setInvite: (c: string) => void }) {
    const { t } = useTrans();
    const [, copy] = useClipboard();
    const [photo, setPhoto] = useState<MediaItem | null>(null);
    const [picking, setPicking] = useState(false);
    const form = useForm({ subject: group.subject ?? '', description: group.description ?? '' });
    const link = invite ? `https://chat.whatsapp.com/${invite}` : null;
    const admin = canManage && group.is_admin;

    return (
        <div className="grid gap-5">
            {link && (
                <section className="grid gap-2 rounded-xl border p-3 text-sm">
                    <span className="font-medium">{t('Invite link')}</span>
                    <div className="flex gap-2">
                        <Input value={link} readOnly className="h-9 font-mono text-xs" aria-label={t('Invite link')} />
                        <Button size="icon" variant="outline" className="size-9" onClick={() => copy(link)} aria-label={t('Copy')}><Copy className="size-4" /></Button>
                        {canManage && (
                            <Button size="icon" variant="outline" className="size-9" aria-label={t('Reset link')} onClick={async () => {
                                if (!confirm(t('Reset the invite link? The old link stops working.'))) return;
                                const r = await postJson<{ invite: string }>(`/groups/${group.id}/invite-reset`);
                                if (r.ok) setInvite(r.data.invite);
                            }}>
                                <RotateCcw className="size-4" />
                            </Button>
                        )}
                    </div>
                </section>
            )}
            {!group.is_admin && <p className="rounded-xl bg-muted/60 p-3 text-sm text-muted-foreground">{t('Your number is not an admin here, so the group settings are read-only.')}</p>}
            {admin && (
                <section className="grid gap-3 rounded-xl border p-4">
                    <label className="flex items-center justify-between gap-3 text-sm">
                        <span className="grid"><span className="font-medium">{t('Only admins can send messages')}</span><span className="text-xs text-muted-foreground">{t('Turns the group into an announcement group.')}</span></span>
                        <Switch checked={group.announce} onCheckedChange={(v) => router.post(`/groups/${group.id}/settings`, { announce: v }, opts)} aria-label={t('Only admins can send messages')} />
                    </label>
                    <label className="flex items-center justify-between gap-3 text-sm">
                        <span className="grid"><span className="font-medium">{t('Only admins can edit group info')}</span><span className="text-xs text-muted-foreground">{t('Name, description and photo.')}</span></span>
                        <Switch checked={group.locked} onCheckedChange={(v) => router.post(`/groups/${group.id}/settings`, { locked: v }, opts)} aria-label={t('Only admins can edit group info')} />
                    </label>
                </section>
            )}
            {admin && (
                <form className="grid gap-2" onSubmit={(e: FormEvent) => { e.preventDefault(); form.transform((d) => ({ ...d, photo_id: photo?.id ?? null }) as typeof d); form.patch(`/groups/${group.id}`, opts); }}>
                    <span className="flex items-center gap-2 text-sm font-medium"><Pencil className="size-4" />{t('Name, description and photo')}</span>
                    <Input value={form.data.subject} onChange={(e) => form.setData('subject', e.target.value)} maxLength={100} aria-label={t('Group name')} />
                    <Textarea rows={3} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} aria-label={t('Description')} placeholder={t('Description')} />
                    <div className="flex items-center gap-2 text-sm">
                        <Button type="button" size="sm" variant="outline" onClick={() => setPicking(true)}>{photo ? t('Change photo') : t('Choose photo')}</Button>
                        {photo && <span className="truncate text-xs text-muted-foreground">{photo.name}</span>}
                    </div>
                    <Button type="submit" size="sm" variant="gradient" className="w-fit" disabled={form.processing}>{t('Save')}</Button>
                    <MediaPicker open={picking} onOpenChange={setPicking} kinds={['image']} onPick={setPhoto} />
                </form>
            )}
        </div>
    );
}
