import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, BarChart3, MessageSquareReply, Plus, Tag, Timer, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Switch } from '@/components/ui/switch';
import { cn } from '@/lib/utils';
import type { FormEvent } from 'react';
import { TagPill } from '@/components/contacts/tag-pill';
import InputError from '@/components/input-error';
import { PageBody, PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { MessageEditor } from '@/components/messaging/message-editor';
import { useTrans } from '@/hooks/use-trans';

type Agent = { id: number; name: string; sent: number; avg_response: number | null; resolved: number; open: number; handled: number; frt: number | null; resolution: number | null; csat: number | null; ratings: number; sla_pct: number | null; available: boolean; working_hours: Record<string, [string, string]> | null };
type Svc = { sla: { first_response_minutes: number; resolution_hours: number }; csat: { enabled: boolean; message: string; thanks: string }; round_robin: { enabled: boolean } };
type Props = {
    agents: Agent[];
    totals: { conversations: number; waiting: number; avg_response: number | null; resolved: number; frt: number | null; resolution: number | null; csat: number | null; ratings: number; csat_dist: Record<string, number>; overdue: number };
    crmSettings: Svc;
    meId: number;
    labels: { id: number; name: string; color: string }[];
    quickReplies: { id: number; shortcut: string; title: string; body: string }[];
    canManage: boolean;
};

const PALETTE = ['#10b981', '#0ea5e9', '#6366f1', '#f59e0b', '#f43f5e', '#8b5cf6', '#64748b'];

function duration(s: number | null, t: (k: string, r?: Record<string, string | number>) => string): string {
    if (s === null) {
        return '—';
    }

    if (s < 60) {
        return t(':n s', { n: s });
    }

    if (s < 3600) {
        return t(':n min', { n: Math.round(s / 60) });
    }

    return t(':n h', { n: Math.round((s / 3600) * 10) / 10 });
}

const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'] as const;

/** Working hours editor for one member (null = always available). */
function HoursDialog({ agent, onClose }: { agent: Agent; onClose: () => void }) {
    const { t } = useTrans();
    const [always, setAlways] = useState(agent.working_hours === null);
    const [hours, setHours] = useState<Record<string, [string, string]>>(agent.working_hours ?? Object.fromEntries(DAYS.slice(0, 6).map((d) => [d, ['09:00', '18:00']])));
    const names: Record<string, string> = { mon: t('Mon'), tue: t('Tue'), wed: t('Wed'), thu: t('Thu'), fri: t('Fri'), sat: t('Sat'), sun: t('Sun') };

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="rounded-2xl sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{t('Working hours: :name', { name: agent.name })}</DialogTitle>
                    <DialogDescription>{t('Round robin only assigns new chats inside these hours (workspace time zone).')}</DialogDescription>
                </DialogHeader>
                <label className="flex items-center gap-2 text-sm"><Switch checked={always} onCheckedChange={setAlways} />{t('Always available')}</label>
                {!always && (
                    <div className="grid gap-2">
                        {DAYS.map((d) => {
                            const on = !!hours[d];

                            return (
                                <div key={d} className="flex items-center gap-2 text-sm">
                                    <Checkbox checked={on} onCheckedChange={(c) => setHours((h) => { const n = { ...h }; if (c) n[d] = ['09:00', '18:00']; else delete n[d]; return n; })} aria-label={names[d]} />
                                    <span className="w-10">{names[d]}</span>
                                    {on && (
                                        <>
                                            <Input type="time" className="h-8 w-28" value={hours[d][0]} onChange={(e) => setHours((h) => ({ ...h, [d]: [e.target.value, h[d][1]] }))} aria-label={t('From')} />
                                            –
                                            <Input type="time" className="h-8 w-28" value={hours[d][1]} onChange={(e) => setHours((h) => ({ ...h, [d]: [h[d][0], e.target.value] }))} aria-label={t('To')} />
                                        </>
                                    )}
                                </div>
                            );
                        })}
                    </div>
                )}
                <DialogFooter>
                    <Button variant="gradient" onClick={() => router.put(`/live-chat/members/${agent.id}/hours`, { hours: always ? null : hours } as never, { preserveScroll: true, onSuccess: onClose })}>{t('Save')}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function ServiceSettings({ value, canManage }: { value: Svc; canManage: boolean }) {
    const { t } = useTrans();
    const [s, setS] = useState(value);

    return (
        <section className="grid content-start gap-3 rounded-2xl border bg-card/80 p-5 shadow-soft">
            <h2 className="flex items-center gap-2 font-medium"><Timer className="size-4 text-brand" />{t('Service levels, CSAT and assignment')}</h2>
            <div className="flex flex-wrap gap-4 text-sm">
                <label className="grid gap-1"><span className="text-xs text-muted-foreground">{t('First response within (minutes)')}</span><Input type="number" min="1" className="h-8 w-28" value={s.sla.first_response_minutes} onChange={(e) => setS({ ...s, sla: { ...s.sla, first_response_minutes: Number(e.target.value) } })} disabled={!canManage} /></label>
                <label className="grid gap-1"><span className="text-xs text-muted-foreground">{t('Resolve within (hours)')}</span><Input type="number" min="1" className="h-8 w-28" value={s.sla.resolution_hours} onChange={(e) => setS({ ...s, sla: { ...s.sla, resolution_hours: Number(e.target.value) } })} disabled={!canManage} /></label>
            </div>
            <label className="flex items-center gap-2 text-sm"><Switch checked={s.round_robin.enabled} onCheckedChange={(v) => setS({ ...s, round_robin: { enabled: v } })} disabled={!canManage} />{t('Round robin: assign new chats to available agents in working hours')}</label>
            <label className="flex items-center gap-2 text-sm"><Switch checked={s.csat.enabled} onCheckedChange={(v) => setS({ ...s, csat: { ...s.csat, enabled: v } })} disabled={!canManage} />{t('Ask for a 1–5 rating after a chat is resolved (CSAT)')}</label>
            {s.csat.enabled && <MessageEditor compact rows={3} value={s.csat.message} onChange={(v) => setS({ ...s, csat: { ...s.csat, message: v } })} aria-label={t('Rating question')} disabled={!canManage} />}
            {canManage && <Button size="sm" variant="gradient" className="w-fit" disabled={JSON.stringify(s) !== JSON.stringify(value) ? false : true} onClick={() => router.put('/live-chat/settings', s as never, { preserveScroll: true })}>{t('Save')}</Button>}
        </section>
    );
}

export default function InboxStats({ agents, totals, labels, quickReplies, canManage, crmSettings, meId }: Props) {
    const { t } = useTrans();
    const label = useForm({ name: '', color: PALETTE[0] });
    const reply = useForm({ shortcut: '', title: '', body: '' });
    const [hoursFor, setHoursFor] = useState<Agent | null>(null);

    return (
        <>
            <Head title={t('Team & settings')} />
            <PageBody>
                <Link href="/live-chat" className="inline-flex w-fit items-center gap-1 text-sm text-muted-foreground hover:text-foreground">
                    <ArrowLeft className="size-4" />
                    {t('Live Chat')}
                </Link>
                <PageHeader
                    icon={BarChart3}
                    tone="teal"
                    title={t('Team & settings')}
                    description={t('Agent performance over the last 30 days, plus chat labels and quick replies.')}
                    stats={[
                        { label: t('Conversations'), value: totals.conversations },
                        { label: t('Waiting for a reply'), value: totals.waiting },
                        { label: t('Avg. first response'), value: duration(totals.frt ?? totals.avg_response, t), hint: t(':n overdue now', { n: totals.overdue }) },
                        { label: t('Avg. resolution'), value: duration(totals.resolution, t), hint: t(':n resolved', { n: totals.resolved }) },
                        { label: t('CSAT'), value: totals.csat === null ? '—' : `${totals.csat} / 5`, hint: t(':n ratings', { n: totals.ratings }) },
                    ]}
                />
                <section className="overflow-x-auto rounded-2xl border bg-card/80 shadow-soft">
                    <table className="w-full min-w-[56rem] text-sm">
                        <thead className="bg-surface-2/80 text-xs text-muted-foreground">
                            <tr>
                                <th className="px-4 py-2.5 text-left font-medium">{t('Agent')}</th>
                                <th className="px-4 py-2.5 text-right font-medium">{t('Chats handled')}</th>
                                <th className="px-4 py-2.5 text-right font-medium">{t('Replies sent')}</th>
                                <th className="px-4 py-2.5 text-right font-medium">{t('First response')}</th>
                                <th className="px-4 py-2.5 text-right font-medium">{t('Within SLA')}</th>
                                <th className="px-4 py-2.5 text-right font-medium">{t('Resolution time')}</th>
                                <th className="px-4 py-2.5 text-right font-medium">{t('Resolved')}</th>
                                <th className="px-4 py-2.5 text-right font-medium">{t('CSAT')}</th>
                                <th className="px-4 py-2.5 text-right font-medium">{t('Open now')}</th>
                                <th className="px-4 py-2.5 text-right font-medium">{t('Hours')}</th>
                            </tr>
                        </thead>
                        <tbody className="tabular">
                            {agents.map((a) => (
                                <tr key={a.id} className="border-t">
                                    <td className="px-4 py-3 font-medium">
                                        <span className="inline-flex items-center gap-1.5"><span className={cn('size-2 rounded-full', a.available ? 'bg-[var(--tile-emerald)]' : 'bg-muted-foreground/40')} title={a.available ? t('Available') : t('Away')} />{a.name}</span>
                                    </td>
                                    <td className="px-4 py-3 text-right">{a.handled}</td>
                                    <td className="px-4 py-3 text-right">{a.sent}</td>
                                    <td className="px-4 py-3 text-right">{duration(a.frt ?? a.avg_response, t)}</td>
                                    <td className="px-4 py-3 text-right">{a.sla_pct === null ? '—' : `${a.sla_pct}%`}</td>
                                    <td className="px-4 py-3 text-right">{duration(a.resolution, t)}</td>
                                    <td className="px-4 py-3 text-right">{a.resolved}</td>
                                    <td className="px-4 py-3 text-right">{a.csat === null ? '—' : `${a.csat} (${a.ratings})`}</td>
                                    <td className="px-4 py-3 text-right">{a.open}</td>
                                    <td className="px-4 py-3 text-right">
                                        {(canManage || a.id === meId) ? <Button size="sm" variant="ghost" className="h-7 text-xs" onClick={() => setHoursFor(a)}>{a.working_hours ? t('Set') : t('Always')}</Button> : a.working_hours ? t('Set') : t('Always')}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </section>

                <div className="grid gap-6 lg:grid-cols-2">
                    <ServiceSettings value={crmSettings} canManage={canManage} />
                    <section className="grid content-start gap-2 rounded-2xl border bg-card/80 p-5 shadow-soft">
                        <h2 className="font-medium">{t('Customer ratings (30 days)')}</h2>
                        {totals.ratings === 0 && <p className="text-sm text-muted-foreground">{crmSettings.csat.enabled ? t('No ratings yet.') : t('Turn on CSAT to collect ratings after chats are resolved.')}</p>}
                        {[5, 4, 3, 2, 1].map((n) => {
                            const c = Number(totals.csat_dist[n] ?? 0);

                            return totals.ratings > 0 ? (
                                <div key={n} className="flex items-center gap-2 text-sm">
                                    <span className="w-8 tabular">{n}★</span>
                                    <div className="h-2 flex-1 rounded-full bg-muted"><div className="h-full rounded-full bg-[var(--tile-amber)]" style={{ width: `${(c / totals.ratings) * 100}%` }} /></div>
                                    <span className="w-8 text-right text-xs text-muted-foreground tabular">{c}</span>
                                </div>
                            ) : null;
                        })}
                    </section>
                    <section className="grid content-start gap-3 rounded-2xl border bg-card/80 p-5 shadow-soft">
                        <h2 className="flex items-center gap-2 font-medium">
                            <Tag className="size-4 text-brand" />
                            {t('Chat labels')}
                        </h2>
                        <ul className="flex flex-wrap gap-1.5">
                            {labels.length === 0 && <li className="text-sm text-muted-foreground">{t('No labels yet.')}</li>}
                            {labels.map((l) => (
                                <li key={l.id} className="inline-flex items-center gap-1">
                                    <TagPill tag={l} className="h-6 px-2.5 text-xs" />
                                    {canManage && (
                                        <button type="button" aria-label={t('Delete :name', { name: l.name })} className="text-muted-foreground hover:text-destructive-foreground" onClick={() => confirm(t('Delete the label ":name"?', { name: l.name })) && router.delete(`/live-chat/labels/${l.id}`, { preserveScroll: true })}>
                                            <Trash2 className="size-3.5" />
                                        </button>
                                    )}
                                </li>
                            ))}
                        </ul>
                        {canManage && (
                            <form
                                onSubmit={(e: FormEvent) => {
                                    e.preventDefault();
                                    label.post('/live-chat/labels', { preserveScroll: true, onSuccess: () => label.reset() });
                                }}
                                className="flex flex-wrap items-center gap-2 border-t pt-3"
                            >
                                <Input value={label.data.name} onChange={(e) => label.setData('name', e.target.value)} placeholder={t('e.g. Order issue')} className="h-9 w-44 flex-1" aria-label={t('Label name')} required maxLength={40} />
                                <div className="flex gap-1" role="radiogroup" aria-label={t('Colour')}>
                                    {PALETTE.map((c) => (
                                        <button key={c} type="button" role="radio" aria-checked={label.data.color === c} aria-label={c} onClick={() => label.setData('color', c)} className={`size-5 rounded-full ${label.data.color === c ? 'ring-2 ring-foreground/60 ring-offset-2 ring-offset-background' : ''}`} style={{ background: c }} />
                                    ))}
                                </div>
                                <Button type="submit" size="sm" disabled={label.processing}>
                                    <Plus className="size-3.5" />
                                    {t('Add')}
                                </Button>
                                <InputError message={label.errors.name} className="w-full" />
                            </form>
                        )}
                    </section>

                    <section className="grid content-start gap-3 rounded-2xl border bg-card/80 p-5 shadow-soft">
                        <h2 className="flex items-center gap-2 font-medium">
                            <MessageSquareReply className="size-4 text-brand" />
                            {t('Quick replies')}
                        </h2>
                        <p className="text-xs text-muted-foreground">{t('Type / in the chat box to use them.')}</p>
                        <ul className="grid gap-2">
                            {quickReplies.length === 0 && <li className="text-sm text-muted-foreground">{t('No quick replies yet.')}</li>}
                            {quickReplies.map((r) => (
                                <li key={r.id} className="flex items-start gap-2 rounded-xl border p-3 text-sm">
                                    <code className="shrink-0 text-xs text-brand">/{r.shortcut}</code>
                                    <span className="min-w-0 flex-1">
                                        <span className="block font-medium">{r.title}</span>
                                        <span className="line-clamp-2 text-muted-foreground">{r.body}</span>
                                    </span>
                                    {canManage && (
                                        <button type="button" aria-label={t('Delete :name', { name: r.title })} className="text-muted-foreground hover:text-destructive-foreground" onClick={() => router.delete(`/live-chat/quick-replies/${r.id}`, { preserveScroll: true })}>
                                            <Trash2 className="size-3.5" />
                                        </button>
                                    )}
                                </li>
                            ))}
                        </ul>
                        {canManage && (
                            <form
                                onSubmit={(e: FormEvent) => {
                                    e.preventDefault();
                                    reply.post('/live-chat/quick-replies', { preserveScroll: true, onSuccess: () => reply.reset() });
                                }}
                                className="grid gap-2 border-t pt-3"
                            >
                                <div className="grid grid-cols-[140px_1fr] gap-2">
                                    <div className="grid gap-1">
                                        <Label htmlFor="qr-short" className="text-xs">
                                            {t('Shortcut')}
                                        </Label>
                                        <Input id="qr-short" value={reply.data.shortcut} onChange={(e) => reply.setData('shortcut', e.target.value.toLowerCase().replace(/[^a-z0-9_-]/g, ''))} placeholder="price" required />
                                    </div>
                                    <div className="grid gap-1">
                                        <Label htmlFor="qr-title" className="text-xs">
                                            {t('Title')}
                                        </Label>
                                        <Input id="qr-title" value={reply.data.title} onChange={(e) => reply.setData('title', e.target.value)} placeholder={t('Price list')} required />
                                    </div>
                                </div>
                                <MessageEditor compact value={reply.data.body} onChange={(v) => reply.setData('body', v)} rows={3} aria-label={t('Message')} required hint={t('e.g. Hi {{first_name|there}}, here is our price list…')} />
                                <InputError message={reply.errors.shortcut ?? reply.errors.body} />
                                <Button type="submit" size="sm" className="w-fit" disabled={reply.processing}>
                                    <Plus className="size-3.5" />
                                    {t('Add quick reply')}
                                </Button>
                            </form>
                        )}
                    </section>
                </div>
            </PageBody>
            {hoursFor && <HoursDialog agent={hoursFor} onClose={() => setHoursFor(null)} />}
        </>
    );
}

InboxStats.layout = { breadcrumbs: [{ title: 'Live Chat', href: '/live-chat' }, { title: 'Team & settings', href: '/live-chat/stats' }] };
