/**
 * The whole deal view, used by the deal page (pages/pipeline/deal.tsx, variant "page") and by the deal drawer
 * (components/contacts/contact-drawer.tsx with ?deal=<id>, variant "drawer").
 *
 * Header (both): title, value, pipeline/stage picker, owner, expected close, Won / Lost (Lost asks for a reason from the
 * configurable list). The drawer then shows tabs: Chat (opened first: the contact's WhatsApp chat with a reply box that
 * sends through Live Chat), Details (the contact, the lead details card, line items + quotation, deal details), and
 * Notes, Tasks, Files, Timeline, Audit shared with the contact (a note added here is a contact note tagged with the
 * deal). Every action is a normal Inertia visit that redirects back; the drawer refetches after each one.
 */
import { Link, router, useForm, usePage } from '@inertiajs/react';
import {
    ArrowRightLeft, BadgeIndianRupee, CalendarClock, CheckCircle2, Download, FileText, Flag, Handshake, History, IndianRupee, ListChecks, MessageCircle, Paperclip, Pencil, Phone, Plus, Send, ShieldCheck,
    StickyNote, Trash2, Trophy, UserRound, XCircle, Zap,
} from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import type { ContactProfileData } from '@/components/contacts/contact-profile';
import { AutoStageIcon, ContactAuditPanel, ContactFilesPanel, ContactNotesPanel, ContactTasksPanel, ContactTimeline } from '@/components/contacts/contact-profile';
import { useContactDrawer } from '@/components/contacts/contact-drawer';
import { initials } from '@/components/contacts/tag-pill';
import { ChatDrawer, ChatThread } from '@/components/crm/chat-drawer';
import { CloseDealDialog } from '@/components/crm/close-deal-dialog';
import { DealDialog } from '@/components/crm/deal-dialog';
import { HeatBadge } from '@/components/crm/heat-badge';
import { LeadDetailsCard } from '@/components/crm/lead-details';
import { TaskDialog } from '@/components/crm/task-dialog';
import type { DealCard, Member, StageRef, TagRef, TaskCard } from '@/components/crm/types';
import { money, SOURCE_LABELS } from '@/components/crm/types';
import InputError from '@/components/input-error';
import type { MediaItem } from '@/components/messaging/media-picker';
import { MediaPicker } from '@/components/messaging/media-picker';
import { relativeTime } from '@/components/numbers/number-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DetailList } from '@/components/ui/detail-list';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectGroup, SelectItem, SelectLabel, SelectTrigger, SelectValue } from '@/components/ui/select';
import { ScrollTabsList, Tabs, TabsContent, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/hooks/use-trans';
import { formatPhone } from '@/lib/phone';
import { cn } from '@/lib/utils';

type Item = { id?: number; product_id: number | null; name: string; quantity: number; unit_price: number; discount_pct: number; tax_rate: number; total?: number };
type Deal = DealCard & {
    company: { id: number; name: string } | null;
    items: Item[];
    totals: { subtotal: number; discount: number; tax: number; total: number };
    files: { id: number; media: MediaItem }[];
};
type Contact = {
    id: number; name: string | null; phone: string; email: string | null; company: string | null; score: number; heat: 'hot' | 'warm' | 'cold'; source: string | null;
    stage: { id: number; name: string; color: string } | null; owner: string | null; tags: TagRef[]; opted_out: boolean; last_message_at: string | null;
    other_deals: { id: number; title: string; value: number; status: string; stage: string | null }[]; conversation_id: number | null;
};
type Entry = { id: string; kind: string; at: string; user: string | null; data: Record<string, any> | null };
export type DealProfileData = {
    deal: Deal;
    contact: Contact | null;
    timeline: Entry[];
    tasks: TaskCard[];
    pipelines: { id: number; name: string; stages: StageRef[] }[];
    members: Member[];
    tagsAll: TagRef[];
    products: { id: number; name: string; sku: string | null; price: number; tax_rate: number }[];
    sources: string[];
    reasons: { won: string[]; lost: string[] };
    numbers: { id: number; name: string | null; phone: string | null; status: string }[];
    quotationNumber: string;
};

function Panel({ title, icon: Icon, action, children, className }: { title: string; icon?: typeof Flag; action?: ReactNode; children: ReactNode; className?: string }) {
    return (
        <section className={cn('grid min-w-0 content-start gap-3 rounded-2xl border bg-card/80 p-4 shadow-soft', className)}>
            <div className="flex min-w-0 flex-wrap items-center justify-between gap-2">
                <h2 className="flex items-center gap-2 text-sm font-semibold">
                    {Icon && <Icon className="size-4 text-muted-foreground" />}
                    {title}
                </h2>
                {action}
            </div>
            {children}
        </section>
    );
}

export function DealProfile({ data: p, contactData, variant = 'page' }: { data: DealProfileData; contactData?: ContactProfileData | null; variant?: 'page' | 'drawer' }) {
    const { t, locale } = useTrans();
    const drawerCtx = useContactDrawer();
    const d = p.deal;
    const drawer = variant === 'drawer';
    const errors = (usePage().props.errors ?? {}) as Record<string, string>;
    const pipeline = p.pipelines.find((x) => x.id === d.pipeline_id);
    const stages = pipeline?.stages ?? [];
    const won = stages.find((s) => s.type === 'won');
    const lost = stages.find((s) => s.type === 'lost');
    const [tab, setTab] = useState<string>(drawer ? (p.contact ? 'chat' : 'details') : 'timeline');
    const [editing, setEditing] = useState(false);
    const [chat, setChat] = useState(false);
    const [task, setTask] = useState(false);
    const [closing, setClosing] = useState<{ kind: 'won' | 'lost'; stageId: number } | null>(null);
    const [picking, setPicking] = useState(false);
    const [paying, setPaying] = useState(false);
    const [quote, setQuote] = useState(false);
    const [items, setItems] = useState<Item[]>(d.items);
    const note = useForm({ body: '' });
    const fmt = (iso: string) => new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(iso));
    const itemsDirty = JSON.stringify(items) !== JSON.stringify(d.items);
    const line = (i: Item) => {
        const net = i.quantity * i.unit_price * (1 - i.discount_pct / 100);

        return net + (net * i.tax_rate) / 100;
    };
    const patch = (data: Record<string, unknown>) => router.patch(`/deals/${d.id}`, data as never, { preserveScroll: true, preserveState: true });

    /** Pipeline/stage picker: won/lost stages ask for a reason; other pipelines move the deal across. */
    const moveTo = (stageId: number) => {
        if (stageId === d.stage_id) return;
        const s = p.pipelines.flatMap((x) => x.stages).find((x) => x.id === stageId);
        if (!s) return;
        if (s.type !== 'open') {
            setClosing({ kind: s.type, stageId: s.id });
            return;
        }
        router.post(`/deals/${d.id}/move`, { stage_id: stageId }, { preserveScroll: true, preserveState: true });
    };

    const describe = (e: Entry): { icon: typeof Flag; text: ReactNode; tone?: string } => {
        const x = e.data ?? {};
        switch (e.kind) {
            case 'created': return { icon: Plus, text: t('Deal created in :stage', { stage: x.stage }) };
            case 'stage': return { icon: ArrowRightLeft, text: t('Moved from :from to :to', { from: x.from ?? '—', to: x.to }) };
            case 'pipeline': return { icon: ArrowRightLeft, text: t('Moved to pipeline :to', { to: x.to ?? '—' }) };
            case 'reopened': return { icon: ArrowRightLeft, text: t('Reopened: moved to :to', { to: x.to }) };
            case 'won': return { icon: Trophy, text: x.reason ? t('Won: :reason', { reason: x.reason }) : t('Won'), tone: 'text-brand' };
            case 'lost': return { icon: XCircle, text: x.reason ? t('Lost: :reason', { reason: x.reason }) : t('Lost'), tone: 'text-destructive-foreground' };
            case 'value': return { icon: IndianRupee, text: t('Value :from → :to', { from: money(x.from, d.currency), to: money(x.to, d.currency) }) };
            case 'owner': return { icon: Handshake, text: x.to ? t('Owner changed to :name', { name: String(x.to) }) : t('Owner removed') };
            case 'items': return { icon: ListChecks, text: t(':n line items, total :total', { n: x.count, total: money(x.total, d.currency) }) };
            case 'task': return { icon: ListChecks, text: t('Task: :title', { title: x.title }) };
            case 'task_done': return { icon: CheckCircle2, text: t('Task done: :title', { title: x.title }) };
            case 'file': return { icon: Paperclip, text: t('File attached: :name', { name: x.name }) };
            case 'quotation': return { icon: FileText, text: t('Quotation :number sent to :to', { number: x.number, to: x.sent_to }) };
            case 'payment': return { icon: BadgeIndianRupee, text: t('Payment received: :amount by :method', { amount: money(x.amount, d.currency), method: String(x.method).toUpperCase() }) + (x.reference ? ` · ${x.reference}` : ''), tone: 'text-brand' };
            case 'automation': return { icon: Zap, text: t('Automation (:action): :result', { action: x.action, result: x.result }) };
            case 'contact_merged': return { icon: Handshake, text: t('Contact merged: :from → :to', { from: String(x.from ?? '—'), to: String(x.to ?? '—') }) };
            case 'note_body': return { icon: StickyNote, text: <span className="whitespace-pre-wrap">{x.body}</span> };
            case 'message': return { icon: MessageCircle, text: <span className={cn('whitespace-pre-wrap', x.direction === 'in' ? '' : 'text-muted-foreground')}>{x.direction === 'in' ? '← ' : '→ '}{x.body}</span> };
            default: return { icon: Flag, text: e.kind };
        }
    };

    const history = (
        <ol className="grid min-w-0 gap-3">
            {p.timeline.map((e) => {
                const x = describe(e);

                return (
                    <li key={e.id} className="flex min-w-0 gap-3 text-sm">
                        <span className={cn('mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-full bg-muted', x.tone)}>
                            <x.icon className="size-3.5" />
                        </span>
                        <div className="min-w-0 flex-1">
                            <div className="[overflow-wrap:anywhere] break-words">{x.text}</div>
                            <p className="text-[11px] text-muted-foreground">
                                {fmt(e.at)}
                                {e.user ? ` · ${e.user}` : ''}
                            </p>
                        </div>
                    </li>
                );
            })}
            {p.timeline.length === 0 && <p className="text-sm text-muted-foreground">{t('Nothing yet.')}</p>}
        </ol>
    );

    const header = (
        <header className={cn('grid min-w-0 gap-3 border bg-card/80 shadow-soft', drawer ? 'rounded-2xl p-4' : 'gap-4 rounded-3xl p-5')} data-test="deal-header">
            <div className="flex min-w-0 flex-wrap items-start gap-3">
                <div className="min-w-0 flex-1">
                    {drawer ? <h2 className="text-lg font-semibold tracking-tight [overflow-wrap:anywhere]">{d.title}</h2> : <h1 className="text-2xl font-semibold tracking-tight [overflow-wrap:anywhere]">{d.title}</h1>}
                    <p className="mt-1 flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                        <span className={cn('font-semibold text-foreground tabular', drawer ? 'text-base' : 'text-lg')} data-test="deal-value">{money(d.value, d.currency)}</span>
                        <span>· {t(':p% probability', { p: d.probability })}</span>
                        <span>· ≈ {money(d.weighted, d.currency)}</span>
                        {d.status !== 'open' && <Badge variant={d.status === 'won' ? 'success' : 'muted'}>{d.status === 'won' ? t('Won') : t('Lost')}{d.close_reason ? ` · ${d.close_reason}` : ''}</Badge>}
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    {!drawer && p.contact && (
                        <>
                            <Button variant="outline" onClick={() => setChat(true)}>
                                <MessageCircle />
                                {t('Chat')}
                            </Button>
                            <Button variant="outline" size="icon" asChild aria-label={t('Call')}>
                                <a href={`tel:+${p.contact.phone}`}>
                                    <Phone />
                                </a>
                            </Button>
                        </>
                    )}
                    <Button variant="outline" size={drawer ? 'sm' : 'icon'} onClick={() => setEditing(true)} aria-label={t('Edit deal')}>
                        <Pencil />
                    </Button>
                    {d.status === 'open' && won && (
                        <Button variant="gradient" size={drawer ? 'sm' : 'default'} onClick={() => setClosing({ kind: 'won', stageId: won.id })} data-test="deal-won">
                            <Trophy />
                            {t('Won')}
                        </Button>
                    )}
                    {d.status === 'open' && lost && (
                        <Button variant="outline" size={drawer ? 'sm' : 'default'} onClick={() => setClosing({ kind: 'lost', stageId: lost.id })} data-test="deal-lost">
                            <XCircle />
                            {t('Lost')}
                        </Button>
                    )}
                </div>
            </div>
            <div className="grid min-w-0 grid-cols-1 gap-2 sm:grid-cols-3">
                <div className="grid min-w-0 gap-1">
                    <Label className="text-[11px] text-muted-foreground">{t('Pipeline · stage')}</Label>
                    <Select value={String(d.stage_id)} onValueChange={(v) => moveTo(Number(v))}>
                        <SelectTrigger className="h-8 w-full min-w-0" aria-label={t('Pipeline and stage')} data-test="deal-stage">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {p.pipelines.map((pl) => (
                                <SelectGroup key={pl.id}>
                                    <SelectLabel className="text-xs">{pl.name}</SelectLabel>
                                    {pl.stages.map((s) => (
                                        <SelectItem key={s.id} value={String(s.id)}>
                                            <span className="mr-1 inline-block size-2 rounded-full" style={{ background: s.color }} />
                                            {pl.id === d.pipeline_id ? s.name : `${pl.name} · ${s.name}`}
                                        </SelectItem>
                                    ))}
                                </SelectGroup>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
                <div className="grid min-w-0 gap-1">
                    <Label className="text-[11px] text-muted-foreground">{t('Owner')}</Label>
                    <Select value={d.owner ? String(d.owner.id) : 'none'} onValueChange={(v) => patch({ owner_id: v === 'none' ? null : Number(v) })}>
                        <SelectTrigger className="h-8 w-full min-w-0" aria-label={t('Owner')} data-test="deal-owner">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="none">{t('No owner')}</SelectItem>
                            {p.members.map((m) => (
                                <SelectItem key={m.id} value={String(m.id)}>
                                    {m.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
                <div className="grid min-w-0 gap-1">
                    <Label className="text-[11px] text-muted-foreground" htmlFor={`close-${d.id}`}>{t('Expected close')}</Label>
                    <Input id={`close-${d.id}`} type="date" className="h-8 min-w-0" defaultValue={d.expected_close_on ?? ''} key={d.expected_close_on ?? ''} onBlur={(e) => e.target.value !== (d.expected_close_on ?? '') && patch({ expected_close_on: e.target.value || null })} />
                </div>
            </div>
            {!drawer && (
                <ol className="flex gap-1 overflow-x-auto" aria-label={t('Stages')}>
                    {stages.filter((s) => s.type === 'open' || s.id === d.stage_id).map((s) => {
                        const idx = stages.findIndex((x) => x.id === s.id);
                        const cur = stages.findIndex((x) => x.id === d.stage_id);
                        const done = d.status === 'open' ? idx <= cur : s.id === d.stage_id;

                        return (
                            <li key={s.id} className="min-w-28 flex-1">
                                <button
                                    type="button"
                                    disabled={s.id === d.stage_id || s.type !== 'open'}
                                    onClick={() => router.post(`/deals/${d.id}/move`, { stage_id: s.id }, { preserveScroll: true })}
                                    aria-current={s.id === d.stage_id ? 'step' : undefined}
                                    className={cn('w-full truncate rounded-lg px-2 py-1.5 text-xs font-medium transition-colors', done ? 'text-white' : 'bg-muted text-muted-foreground hover:bg-accent')}
                                    style={done ? { background: s.color } : undefined}
                                    title={t('Move to :stage', { stage: s.name })}
                                >
                                    {s.name}
                                </button>
                            </li>
                        );
                    })}
                </ol>
            )}
        </header>
    );

    const itemsPanel = (
        <Panel
            title={t('Line items')}
            icon={ListChecks}
            action={
                <div className="flex flex-wrap gap-2">
                    <Button size="sm" variant="outline" asChild>
                        <a href={`/deals/${d.id}/quotation`} target="_blank" rel="noreferrer">
                            <Download className="size-3.5" />
                            {t('Quotation PDF')}
                        </a>
                    </Button>
                    {p.contact && (
                        <Button size="sm" variant="gradient" onClick={() => setQuote(true)}>
                            <Send className="size-3.5" />
                            {t('Send on WhatsApp')}
                        </Button>
                    )}
                </div>
            }
        >
            <InputError message={errors.quotation} />
            <div className="min-w-0 overflow-x-auto">
                <table className="w-full min-w-[40rem] text-sm">
                    <thead className="text-xs text-muted-foreground">
                        <tr>
                            <th className="py-1 text-left font-medium">{t('Item')}</th>
                            <th className="w-20 py-1 text-right font-medium">{t('Qty')}</th>
                            <th className="w-28 py-1 text-right font-medium">{t('Price')}</th>
                            <th className="w-20 py-1 text-right font-medium">{t('Disc. %')}</th>
                            <th className="w-20 py-1 text-right font-medium">{t('GST %')}</th>
                            <th className="w-28 py-1 text-right font-medium">{t('Total')}</th>
                            <th className="w-8" />
                        </tr>
                    </thead>
                    <tbody>
                        {items.map((it, i) => {
                            const set = (patchItem: Partial<Item>) => setItems((xs) => xs.map((x, j) => (j === i ? { ...x, ...patchItem } : x)));
                            const num = (k: 'quantity' | 'unit_price' | 'discount_pct' | 'tax_rate') => (
                                <Input type="number" min="0" step="0.01" className="h-8 text-right" value={it[k]} onChange={(e) => set({ [k]: Number(e.target.value) })} aria-label={k} />
                            );

                            return (
                                <tr key={i} className="border-t">
                                    <td className="py-1.5 pr-2">
                                        <Input className="h-8" value={it.name} onChange={(e) => set({ name: e.target.value })} aria-label={t('Item')} />
                                    </td>
                                    <td className="py-1.5 pl-1">{num('quantity')}</td>
                                    <td className="py-1.5 pl-1">{num('unit_price')}</td>
                                    <td className="py-1.5 pl-1">{num('discount_pct')}</td>
                                    <td className="py-1.5 pl-1">{num('tax_rate')}</td>
                                    <td className="py-1.5 text-right tabular">{money(line(it), d.currency)}</td>
                                    <td>
                                        <Button size="icon" variant="ghost" className="size-7" onClick={() => setItems((xs) => xs.filter((_, j) => j !== i))} aria-label={t('Remove')}>
                                            <Trash2 className="size-3.5" />
                                        </Button>
                                    </td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>
            <div className="flex min-w-0 flex-wrap items-center gap-2">
                <Select value="" onValueChange={(v) => { const pr = p.products.find((x) => String(x.id) === v); pr && setItems((xs) => [...xs, { product_id: pr.id, name: pr.name, quantity: 1, unit_price: pr.price, discount_pct: 0, tax_rate: pr.tax_rate }]); }}>
                    <SelectTrigger className="h-8 w-56 max-w-full" aria-label={t('Add product')}>
                        <SelectValue placeholder={p.products.length ? t('+ Add from products') : t('No products yet')} />
                    </SelectTrigger>
                    <SelectContent>
                        {p.products.map((pr) => (
                            <SelectItem key={pr.id} value={String(pr.id)}>
                                {pr.name} · {money(pr.price, d.currency)}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <Button size="sm" variant="outline" onClick={() => setItems((xs) => [...xs, { product_id: null, name: '', quantity: 1, unit_price: 0, discount_pct: 0, tax_rate: 18 }])}>
                    <Plus className="size-3.5" />
                    {t('Custom line')}
                </Button>
                <span className="ml-auto text-sm">
                    {t('Total')}: <strong className="tabular">{money(items.reduce((n, i) => n + line(i), 0), d.currency)}</strong>
                </span>
                <Button size="sm" variant="gradient" disabled={!itemsDirty || items.some((i) => !i.name.trim())} onClick={() => router.put(`/deals/${d.id}/items`, { items: items.map(({ total, id, ...x }) => x) }, { preserveScroll: true })}>
                    {t('Save items')}
                </Button>
            </div>
            {d.items.length > 0 && <p className="text-xs text-muted-foreground">{t('With line items, the deal value is their total including GST.')}</p>}
        </Panel>
    );

    const dealTasks = (
        <Panel title={t('Tasks')} icon={CheckCircle2} action={<Button size="sm" onClick={() => setTask(true)}><Plus className="size-3.5" />{t('Add task')}</Button>}>
            <ul className="grid gap-2">
                {p.tasks.map((x) => (
                    <li key={x.id} className="flex min-w-0 items-start gap-3 rounded-xl border p-3 text-sm">
                        <Checkbox checked={x.done} onCheckedChange={(c) => router.patch(`/tasks/${x.id}`, { done: !!c }, { preserveScroll: true })} aria-label={t('Done')} className="mt-0.5" />
                        <div className="min-w-0 flex-1">
                            <p className={cn('font-medium [overflow-wrap:anywhere]', x.done && 'text-muted-foreground line-through')}>{x.title}</p>
                            <p className={cn('text-xs text-muted-foreground', x.overdue && 'font-medium text-destructive-foreground')}>
                                {x.due_at ? fmt(x.due_at) : t('No due date')} · {x.assignee?.name ?? t('Unassigned')}
                            </p>
                        </div>
                        <Button size="icon" variant="ghost" className="size-7" onClick={() => router.delete(`/tasks/${x.id}`, { preserveScroll: true })} aria-label={t('Delete task')}>
                            <Trash2 className="size-3.5" />
                        </Button>
                    </li>
                ))}
                {p.tasks.length === 0 && <p className="text-sm text-muted-foreground">{t('No tasks yet.')}</p>}
            </ul>
        </Panel>
    );

    const dealFiles = (
        <Panel title={drawer ? t('Deal files') : t('Files')} icon={Paperclip} action={<Button size="sm" onClick={() => setPicking(true)}><Plus className="size-3.5" />{t('Attach')}</Button>}>
            <ul className="grid gap-2">
                {d.files.map((f) => (
                    <li key={f.id} className="flex min-w-0 items-center gap-3 rounded-xl border p-2.5 text-sm">
                        <FileText className="size-4 shrink-0 text-muted-foreground" />
                        <a href={f.media.url} target="_blank" rel="noreferrer" className="min-w-0 flex-1 truncate hover:underline">
                            {f.media.name}
                        </a>
                        <Button size="icon" variant="ghost" className="size-7" onClick={() => router.delete(`/deals/${d.id}/files/${f.id}`, { preserveScroll: true })} aria-label={t('Remove')}>
                            <Trash2 className="size-3.5" />
                        </Button>
                    </li>
                ))}
                {d.files.length === 0 && <p className="text-sm text-muted-foreground">{t('Quotations you send are kept here too.')}</p>}
            </ul>
        </Panel>
    );

    const contactPanel = p.contact ? (
        <Panel
            title={t('Contact')}
            icon={UserRound}
            action={
                <a {...drawerCtx.link(p.contact.id)} className="text-xs text-brand hover:underline" data-test="deal-open-contact">
                    {t('Open contact')}
                </a>
            }
        >
            <div className="flex min-w-0 items-start gap-3">
                <span className="flex size-10 shrink-0 items-center justify-center rounded-full bg-brand-gradient text-xs font-semibold text-primary-foreground" aria-hidden>
                    {initials(p.contact.name, p.contact.phone)}
                </span>
                <div className="grid min-w-0 flex-1 gap-0.5">
                    <p className="truncate font-medium">{p.contact.name || formatPhone(p.contact.phone)}</p>
                    <p className="text-sm text-muted-foreground tabular">{formatPhone(p.contact.phone)}</p>
                    <div className="flex flex-wrap items-center gap-1.5 pt-1">
                        <HeatBadge score={p.contact.score} heat={p.contact.heat} />
                        {p.contact.stage && <Badge variant="secondary">{p.contact.stage.name}{contactData?.contact.stage_auto && <AutoStageIcon />}</Badge>}
                        {p.contact.opted_out && <Badge variant="danger">{t('Opted out')}</Badge>}
                        {p.contact.tags.map((tg) => (
                            <span key={tg.id} className="text-[11px]" style={{ color: tg.color }}>#{tg.name}</span>
                        ))}
                    </div>
                </div>
            </div>
            <DetailList
                className="border-t pt-3"
                items={[
                    { label: t('Email'), value: p.contact.email ?? '—' },
                    { label: t('Company'), value: d.company?.name ?? p.contact.company ?? '—' },
                    { label: t('Source'), value: p.contact.source ? t(SOURCE_LABELS[p.contact.source] ?? p.contact.source) : '—' },
                    { label: t('Owner'), value: p.contact.owner ?? '—' },
                    { label: t('Last message'), value: (p.contact.last_message_at ? relativeTime(p.contact.last_message_at, locale) : null) ?? '—' },
                ]}
            />
            {p.contact.other_deals.length > 0 && (
                <div className="grid gap-1 border-t pt-3 text-sm">
                    <p className="text-xs font-medium text-muted-foreground">{t('Other deals')}</p>
                    {p.contact.other_deals.map((o) => (
                        <a key={o.id} {...drawerCtx.link({ kind: 'deal', id: o.id })} className="flex min-w-0 justify-between gap-2 hover:underline">
                            <span className="truncate">{o.title}</span>
                            <span className="shrink-0 text-muted-foreground tabular">{o.stage ? `${o.stage} · ` : ''}{money(o.value, d.currency, true)}</span>
                        </a>
                    ))}
                </div>
            )}
        </Panel>
    ) : (
        <Panel title={t('Contact')}>
            <p className="text-sm text-muted-foreground">{t('No contact linked.')}</p>
            <Button size="sm" variant="outline" className="w-fit" onClick={() => setEditing(true)}>{t('Link a contact')}</Button>
        </Panel>
    );

    const detailsPanel = (
        <Panel title={t('Details')}>
            <DetailList
                items={[
                    { label: t('Stage'), value: d.stage?.name ?? '—' },
                    { label: t('Owner'), value: d.owner?.name ?? '—' },
                    { label: t('Expected close'), value: d.expected_close_on ? new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { dateStyle: 'medium' }).format(new Date(d.expected_close_on)) : '—' },
                    { label: t('Source'), value: d.source ? t(SOURCE_LABELS[d.source] ?? d.source) : '—' },
                    { label: t('Tags'), value: d.tags.map((x) => x.name).join(', ') || '—' },
                    { label: t('Created'), value: d.created_at ? fmt(d.created_at) : '—' },
                ]}
            />
            <div className="flex flex-wrap gap-2 border-t pt-3">
                <Button size="sm" variant="outline" onClick={() => setPaying(true)}>
                    <BadgeIndianRupee className="size-3.5" />
                    {t('Record payment')}
                </Button>
                <Button size="sm" variant="ghost" className="text-destructive-foreground" onClick={() => confirm(t('Delete this deal?')) && router.delete(`/deals/${d.id}`)}>
                    <Trash2 className="size-3.5" />
                    {t('Delete')}
                </Button>
            </div>
        </Panel>
    );

    const dialogs = (
        <>
            {editing && pipeline && <DealDialog open onClose={() => setEditing(false)} stages={pipeline.stages} members={p.members} tags={p.tagsAll} sources={p.sources} currency={d.currency} deal={d} />}
            {task && <TaskDialog open onClose={() => setTask(false)} url={`/deals/${d.id}/tasks`} members={p.members} />}
            {closing && <CloseDealDialog dealId={d.id} kind={closing.kind} stageId={closing.stageId} reasons={p.reasons[closing.kind]} onClose={() => setClosing(null)} />}
            {!drawer && <ChatDrawer contactId={chat && p.contact ? p.contact.id : null} onClose={() => setChat(false)} />}
            <MediaPicker open={picking} onOpenChange={setPicking} kinds={['document', 'image', 'video', 'audio']} onPick={(m) => { setPicking(false); router.post(`/deals/${d.id}/files`, { media_id: m.id }, { preserveScroll: true }); }} />
            {paying && <PaymentDialog dealId={d.id} currency={d.currency} onClose={() => setPaying(false)} />}
            {quote && p.contact && <QuoteDialog dealId={d.id} number={p.quotationNumber} numbers={p.numbers} contact={p.contact} onClose={() => setQuote(false)} />}
        </>
    );

    if (drawer) {
        const c = contactData;
        const openTasks = c ? c.tasks.filter((x) => !x.done).length : p.tasks.filter((x) => !x.done).length;

        return (
            <>
                <div className="grid min-w-0 grid-cols-[minmax(0,1fr)] gap-4" data-test="deal-profile">
                    {header}
                    <Tabs value={tab} onValueChange={setTab} className="min-w-0">
                        <ScrollTabsList aria-label={t('Deal sections')}>
                            {p.contact && (
                                <TabsTrigger value="chat">
                                    <MessageCircle className="size-4" />
                                    {t('Chat')}
                                </TabsTrigger>
                            )}
                            <TabsTrigger value="details">
                                <Handshake className="size-4" />
                                {t('Details')}
                            </TabsTrigger>
                            {c && (
                                <TabsTrigger value="notes">
                                    <StickyNote className="size-4" />
                                    {t('Notes')} {c.notes.length > 0 && <span className="text-xs text-muted-foreground tabular">{c.notes.length}</span>}
                                </TabsTrigger>
                            )}
                            <TabsTrigger value="tasks">
                                <CalendarClock className="size-4" />
                                {t('Tasks')} {openTasks > 0 && <span className="text-xs text-muted-foreground tabular">{openTasks}</span>}
                            </TabsTrigger>
                            <TabsTrigger value="files">
                                <Paperclip className="size-4" />
                                {t('Files')}
                            </TabsTrigger>
                            {c && (
                                <TabsTrigger value="timeline">
                                    <History className="size-4" />
                                    {t('Timeline')}
                                </TabsTrigger>
                            )}
                            <TabsTrigger value="audit">
                                <ShieldCheck className="size-4" />
                                {t('Audit')}
                            </TabsTrigger>
                        </ScrollTabsList>

                        {p.contact && (
                            <TabsContent value="chat" className="mt-3 min-w-0">
                                <ChatThread contactId={p.contact.id} className="h-[min(560px,calc(100dvh-18rem))] overflow-hidden rounded-2xl border" />
                            </TabsContent>
                        )}
                        <TabsContent value="details" className="mt-3 grid min-w-0 grid-cols-[minmax(0,1fr)] gap-4">
                            {contactPanel}
                            {c?.lead && <LeadDetailsCard lead={c.lead} />}
                            {itemsPanel}
                            {detailsPanel}
                        </TabsContent>
                        {c && (
                            <TabsContent value="notes" className="mt-3 min-w-0">
                                <ContactNotesPanel contactId={c.contact.id} notes={c.notes} postUrl={`/deals/${d.id}/notes`} />
                            </TabsContent>
                        )}
                        <TabsContent value="tasks" className="mt-3 min-w-0">
                            {c ? <ContactTasksPanel contactId={c.contact.id} tasks={c.tasks} members={c.members} postUrl={`/deals/${d.id}/tasks`} /> : dealTasks}
                        </TabsContent>
                        <TabsContent value="files" className="mt-3 grid min-w-0 grid-cols-[minmax(0,1fr)] gap-4">
                            {dealFiles}
                            {c && <ContactFilesPanel files={c.files} />}
                        </TabsContent>
                        {c && (
                            <TabsContent value="timeline" className="mt-3 min-w-0">
                                <ContactTimeline entries={c.timeline} />
                            </TabsContent>
                        )}
                        <TabsContent value="audit" className="mt-3 grid min-w-0 grid-cols-[minmax(0,1fr)] gap-4">
                            <Panel title={t('Deal history')} icon={Flag}>
                                {history}
                            </Panel>
                            {c && (
                                <Panel title={t('Contact changes')} icon={ShieldCheck}>
                                    <ContactAuditPanel activity={c.activity} />
                                </Panel>
                            )}
                        </TabsContent>
                    </Tabs>
                </div>
                {dialogs}
            </>
        );
    }

    return (
        <>
            <Link href={`/pipeline?pipeline=${d.pipeline_id}`} className="w-fit text-sm text-muted-foreground hover:text-foreground">
                ← {pipeline?.name ?? t('Pipeline')}
            </Link>
            {header}
            <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_340px]">
                <div className="grid min-w-0 content-start gap-4">
                    <nav role="tablist" className="flex flex-wrap gap-1">
                        {([['timeline', t('Timeline'), Flag], ['items', t('Line items (:n)', { n: d.items.length }), ListChecks], ['tasks', t('Tasks (:n)', { n: p.tasks.filter((x) => !x.done).length }), CheckCircle2], ['files', t('Files (:n)', { n: d.files.length }), Paperclip]] as const).map(([id, label, Icon]) => (
                            <button key={id} type="button" role="tab" aria-selected={tab === id} onClick={() => setTab(id)} className="nav-item nav-tab inline-flex h-9 items-center gap-2 rounded-xl px-3 text-sm text-muted-foreground">
                                <Icon className="size-4" />
                                {label}
                            </button>
                        ))}
                    </nav>

                    {tab === 'timeline' && (
                        <Panel title={t('Activity')} icon={Flag}>
                            <form onSubmit={(e: FormEvent) => (e.preventDefault(), note.post(`/deals/${d.id}/notes`, { preserveScroll: true, onSuccess: () => note.reset() }))} className="grid gap-2">
                                <Textarea rows={2} value={note.data.body} onChange={(e) => note.setData('body', e.target.value)} placeholder={t('Add a note…')} aria-label={t('Note')} />
                                <Button size="sm" className="w-fit" disabled={!note.data.body.trim() || note.processing}>
                                    {t('Add note')}
                                </Button>
                            </form>
                            {history}
                        </Panel>
                    )}
                    {tab === 'items' && itemsPanel}
                    {tab === 'tasks' && dealTasks}
                    {tab === 'files' && dealFiles}
                </div>

                <aside className="grid min-w-0 content-start gap-4">
                    {contactPanel}
                    {detailsPanel}
                </aside>
            </div>
            {dialogs}
        </>
    );
}

function PaymentDialog({ dealId, currency, onClose }: { dealId: number; currency: string; onClose: () => void }) {
    const { t } = useTrans();
    const form = useForm({ amount: '', method: 'upi', reference: '', note: '' });

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="rounded-2xl sm:max-w-sm">
                <DialogHeader>
                    <DialogTitle>{t('Record payment')}</DialogTitle>
                    <DialogDescription>{t('Shows on the deal timeline. Does not charge anyone.')}</DialogDescription>
                </DialogHeader>
                <form onSubmit={(e) => (e.preventDefault(), form.post(`/deals/${dealId}/payments`, { preserveScroll: true, onSuccess: onClose }))} className="grid gap-3">
                    <div className="grid gap-2">
                        <Label htmlFor="pay-amount">{t('Amount (:currency)', { currency })}</Label>
                        <Input id="pay-amount" type="number" min="0.01" step="0.01" value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} required />
                        <InputError message={form.errors.amount} />
                    </div>
                    <Select value={form.data.method} onValueChange={(v) => form.setData('method', v)}>
                        <SelectTrigger aria-label={t('Method')}>
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {['upi', 'bank', 'cash', 'card', 'cheque', 'other'].map((m) => (
                                <SelectItem key={m} value={m}>
                                    {m.toUpperCase()}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <Input value={form.data.reference} onChange={(e) => form.setData('reference', e.target.value)} placeholder={t('Reference / UTR (optional)')} aria-label={t('Reference')} />
                    <DialogFooter>
                        <Button type="submit" variant="gradient" disabled={form.processing}>{t('Save')}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function QuoteDialog({ dealId, number, numbers, contact, onClose }: { dealId: number; number: string; numbers: DealProfileData['numbers']; contact: Contact; onClose: () => void }) {
    const { t } = useTrans();
    const connected = numbers.filter((n) => n.status === 'connected');
    const form = useForm({ number_id: connected[0] ? String(connected[0].id) : '', caption: t('Hi :name, here is our quotation :number. Reply here with any questions.', { name: contact.name ?? '', number }) });

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="rounded-2xl sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{t('Send quotation on WhatsApp')}</DialogTitle>
                    <DialogDescription>{t('The PDF goes to :to and is saved under Files.', { to: formatPhone(contact.phone) })}</DialogDescription>
                </DialogHeader>
                <form onSubmit={(e) => (e.preventDefault(), form.post(`/deals/${dealId}/quotation/send`, { preserveScroll: true, onSuccess: onClose }))} className="grid gap-3">
                    <Select value={form.data.number_id} onValueChange={(v) => form.setData('number_id', v)}>
                        <SelectTrigger aria-label={t('Send from')}>
                            <SelectValue placeholder={t('No connected number')} />
                        </SelectTrigger>
                        <SelectContent>
                            {connected.map((n) => (
                                <SelectItem key={n.id} value={String(n.id)}>
                                    {n.name || formatPhone(n.phone)}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <Textarea rows={3} value={form.data.caption} onChange={(e) => form.setData('caption', e.target.value)} aria-label={t('Message')} />
                    <InputError message={(form.errors as Record<string, string>).quotation} />
                    {contact.opted_out && <p className="text-sm text-destructive-foreground">{t('This contact opted out.')}</p>}
                    <DialogFooter>
                        <Button type="submit" variant="gradient" disabled={form.processing || !form.data.number_id || contact.opted_out}>
                            <Send className="size-4" />
                            {t('Send')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
