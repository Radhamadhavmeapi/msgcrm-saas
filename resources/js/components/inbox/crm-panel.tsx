import { Link, router } from '@inertiajs/react';
import { CalendarClock, Handshake, StickyNote } from 'lucide-react';
import { useState } from 'react';
import { DealDialog } from '@/components/crm/deal-dialog';
import { HeatBadge } from '@/components/crm/heat-badge';
import { TaskDialog } from '@/components/crm/task-dialog';
import type { DealCard, Member, StageRef, TaskCard } from '@/components/crm/types';
import { money, SOURCE_LABELS } from '@/components/crm/types';
import { useContactDrawer } from '@/components/contacts/contact-drawer';
import { TagPill } from '@/components/contacts/tag-pill';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/hooks/use-trans';
import { relativeTime } from '@/components/numbers/number-card';
import { formatPhone } from '@/lib/phone';
import { cn } from '@/lib/utils';

type Ref = { id: number; name: string; color: string };
export type CrmContact = {
    id: number; name: string | null; phone: string; email: string | null; company: string | null; company_id: number | null; owner_id: number | null;
    tags: Ref[]; stage: Ref | null; custom_fields: Record<string, unknown>; source: string | null; score: number; heat: 'hot' | 'warm' | 'cold';
    opted_out: boolean; created_at: string | null; conversations: number; deals: DealCard[]; tasks: TaskCard[]; notes: { id: number; body: string; user: string | null; created_at: string }[];
};
export type CrmLookups = {
    stages: Ref[];
    members: Member[];
    tags: Ref[];
    fields: { id: number; key: string; label: string; type: string; options: string[] | null }[];
    companies: { id: number; name: string }[];
    pipeline: { id: number; stages: StageRef[]; currency: string; sources: string[] } | null;
};

const opts = { preserveScroll: true, preserveState: true, only: ['active'] };

function Row({ label, children }: { label: string; children: React.ReactNode }) {
    return (
        <div className="grid min-w-0 gap-1 [&_[data-slot=select-trigger]]:w-full">
            <span className="text-[11px] font-medium tracking-wide text-muted-foreground uppercase">{label}</span>
            {children}
        </div>
    );
}

/** Live Chat right panel: the contact's CRM card, editable inline (saves on change). */
export function CrmPanel({ contact, lookups }: { contact: CrmContact; lookups: CrmLookups }) {
    const { t, locale } = useTrans();
    const [dealOpen, setDealOpen] = useState(false);
    const [taskOpen, setTaskOpen] = useState(false);
    const [note, setNote] = useState('');
    const drawer = useContactDrawer();
    const patch = (data: Record<string, unknown>) => router.patch(`/contacts/${contact.id}/crm`, data as never, opts);
    const fmt = (iso: string) => new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }).format(new Date(iso));

    return (
        <div className="grid min-w-0 gap-4 text-sm">
            <div className="grid gap-1">
                <a {...drawer.link(contact.id)} className="truncate text-base font-semibold hover:underline" data-test="crm-contact-link">{contact.name || formatPhone(contact.phone)}</a>
                <span className="text-xs text-muted-foreground">{formatPhone(contact.phone)}</span>
                <div className="flex flex-wrap items-center gap-1.5 pt-1">
                    <HeatBadge score={contact.score} heat={contact.heat} />
                    {contact.source && <span className="text-[11px] text-muted-foreground">{t(SOURCE_LABELS[contact.source] ?? contact.source)}</span>}
                </div>
            </div>

            <Row label={t('Stage')}>
                <Select value={contact.stage ? String(contact.stage.id) : 'none'} onValueChange={(v) => patch({ lifecycle_stage_id: v === 'none' ? null : Number(v) })}>
                    <SelectTrigger className="h-8" aria-label={t('Stage')}><SelectValue /></SelectTrigger>
                    <SelectContent>
                        <SelectItem value="none">{t('No stage')}</SelectItem>
                        {lookups.stages.map((s) => <SelectItem key={s.id} value={String(s.id)}>{s.name}</SelectItem>)}
                    </SelectContent>
                </Select>
            </Row>
            <Row label={t('Owner')}>
                <Select value={contact.owner_id ? String(contact.owner_id) : 'none'} onValueChange={(v) => patch({ owner_id: v === 'none' ? null : Number(v) })}>
                    <SelectTrigger className="h-8" aria-label={t('Owner')}><SelectValue /></SelectTrigger>
                    <SelectContent>
                        <SelectItem value="none">{t('Unassigned')}</SelectItem>
                        {lookups.members.map((m) => <SelectItem key={m.id} value={String(m.id)}>{m.name}</SelectItem>)}
                    </SelectContent>
                </Select>
            </Row>
            {lookups.companies.length > 0 && (
                <Row label={t('Company')}>
                    <Select value={contact.company_id ? String(contact.company_id) : 'none'} onValueChange={(v) => patch({ company_id: v === 'none' ? null : Number(v) })}>
                        <SelectTrigger className="h-8" aria-label={t('Company')}><SelectValue /></SelectTrigger>
                        <SelectContent>
                            <SelectItem value="none">{contact.company ? t(':name (not linked)', { name: contact.company }) : t('No company')}</SelectItem>
                            {lookups.companies.map((c) => <SelectItem key={c.id} value={String(c.id)}>{c.name}</SelectItem>)}
                        </SelectContent>
                    </Select>
                </Row>
            )}
            <Row label={t('Tags')}>
                <div className="flex flex-wrap gap-1">
                    {lookups.tags.map((tg) => {
                        const on = contact.tags.some((x) => x.id === tg.id);

                        return (
                            <button key={tg.id} type="button" aria-pressed={on} onClick={() => patch({ tags: on ? contact.tags.filter((x) => x.id !== tg.id).map((x) => x.id) : [...contact.tags.map((x) => x.id), tg.id] })} className={cn('rounded-full', !on && 'opacity-45 hover:opacity-80')}>
                                <TagPill tag={tg} className="h-5 text-[10px]" />
                            </button>
                        );
                    })}
                    {lookups.tags.length === 0 && <span className="text-xs text-muted-foreground">{t('No tags yet.')}</span>}
                </div>
            </Row>
            {lookups.fields.map((f) => {
                const v = contact.custom_fields[f.key];

                return (
                    <Row key={f.key} label={f.label}>
                        {f.type === 'dropdown' ? (
                            <Select value={v ? String(v) : 'none'} onValueChange={(x) => patch({ field: f.key, value: x === 'none' ? null : x })}>
                                <SelectTrigger className="h-8" aria-label={f.label}><SelectValue /></SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">—</SelectItem>
                                    {(f.options ?? []).map((o) => <SelectItem key={o} value={o}>{o}</SelectItem>)}
                                </SelectContent>
                            </Select>
                        ) : f.type === 'checkbox' ? (
                            <Checkbox checked={!!v} onCheckedChange={(c) => patch({ field: f.key, value: !!c })} aria-label={f.label} />
                        ) : (
                            <Input key={String(v ?? '')} className="h-8" type={f.type === 'number' ? 'number' : f.type === 'date' ? 'date' : 'text'} defaultValue={v === null || v === undefined ? '' : String(v)} onBlur={(e) => e.target.value !== String(v ?? '') && patch({ field: f.key, value: e.target.value })} aria-label={f.label} />
                        )}
                    </Row>
                );
            })}

            {lookups.pipeline && (
                <Row label={t('Deals')}>
                    <div className="grid gap-2">
                        {contact.deals.map((d) => (
                            <div key={d.id} className="grid min-w-0 gap-1.5 overflow-hidden rounded-lg border p-2">
                                <div className="flex min-w-0 items-center justify-between gap-2">
                                    <Link href={`/deals/${d.id}`} className="truncate text-xs font-medium hover:underline">{d.title}</Link>
                                    <span className="shrink-0 text-xs font-semibold tabular">{money(d.value, d.currency, true)}</span>
                                </div>
                                {d.pipeline_id === lookups.pipeline!.id ? (
                                    <Select value={String(d.stage_id)} onValueChange={(v) => router.post(`/deals/${d.id}/move`, { stage_id: Number(v) }, opts)}>
                                        <SelectTrigger className="h-7 text-xs" aria-label={t('Move to stage')}><SelectValue /></SelectTrigger>
                                        <SelectContent>{lookups.pipeline!.stages.filter((s) => s.type === 'open' || s.id === d.stage_id).map((s) => <SelectItem key={s.id} value={String(s.id)}>{s.name}</SelectItem>)}</SelectContent>
                                    </Select>
                                ) : (
                                    <span className="text-[11px] text-muted-foreground">{d.stage?.name}</span>
                                )}
                            </div>
                        ))}
                        <Button size="sm" variant="outline" className="w-fit" onClick={() => setDealOpen(true)}><Handshake className="size-3.5" />{t('Create deal')}</Button>
                    </div>
                </Row>
            )}

            <Row label={t('Tasks')}>
                <ul className="grid gap-1.5">
                    {contact.tasks.map((x) => (
                        <li key={x.id} className="flex items-start gap-2">
                            <Checkbox className="mt-0.5" checked={false} onCheckedChange={() => router.patch(`/tasks/${x.id}`, { done: true }, opts)} aria-label={t('Mark done: :title', { title: x.title })} />
                            <span className="min-w-0 flex-1">
                                <span className="block truncate text-xs">{x.title}</span>
                                {x.due_at && <span className={cn('text-[10px] text-muted-foreground', x.overdue && 'font-medium text-destructive-foreground')}>{fmt(x.due_at)}</span>}
                            </span>
                        </li>
                    ))}
                </ul>
                <Button size="sm" variant="ghost" className="w-fit px-1" onClick={() => setTaskOpen(true)}><CalendarClock className="size-3.5" />{t('Add task')}</Button>
            </Row>

            <Row label={t('Notes')}>
                <div className="grid gap-1.5">
                    <Textarea rows={2} value={note} onChange={(e) => setNote(e.target.value)} placeholder={t('Note about this contact…')} aria-label={t('Contact note')} className="text-xs" />
                    <Button size="sm" variant="outline" className="w-fit" disabled={!note.trim()} onClick={() => router.post(`/contacts/${contact.id}/notes`, { body: note }, { ...opts, onSuccess: () => setNote('') })}><StickyNote className="size-3.5" />{t('Add note')}</Button>
                    {contact.notes.map((n) => (
                        <p key={n.id} className="rounded-lg bg-muted/60 p-2 text-xs whitespace-pre-wrap">
                            {n.body}
                            <span className="mt-0.5 block text-[10px] text-muted-foreground">{n.user ?? t('System')} · {relativeTime(n.created_at, locale)}</span>
                        </p>
                    ))}
                </div>
            </Row>

            {dealOpen && lookups.pipeline && (
                <DealDialog open onClose={() => setDealOpen(false)} stages={lookups.pipeline.stages} members={lookups.members} tags={lookups.tags} sources={lookups.pipeline.sources} currency={lookups.pipeline.currency} contact={{ id: contact.id, name: contact.name, phone: contact.phone }} />
            )}
            {taskOpen && <TaskDialog open onClose={() => setTaskOpen(false)} url="/tasks" members={lookups.members} extra={{ contact_id: contact.id }} />}
        </div>
    );
}
