import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { Card360 } from '@/components/admin/panels-360';
import { PageBody, PageHeader } from '@/components/page-header';
import { PRIORITY_VARIANT, ReplyBox, SlaChip, STATUS_LABEL, STATUS_VARIANT, Thread } from '@/components/support/ticket-parts';
import type { Canned, Ticket, TicketMessage } from '@/components/support/ticket-parts';
import { Badge } from '@/components/ui/badge';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTrans } from '@/hooks/use-trans';

type Props = { ticket: Ticket & { plan: string | null }; messages: TicketMessage[]; staff: { id: number; name: string }[]; canned: Canned[]; others: { id: number; ref: string; subject: string; status: string }[]; categories: string[]; priorities: string[]; statuses: string[] };

export default function AdminTicket(p: Props) {
    const { t, locale } = useTrans();
    const tk = p.ticket;
    const patch = (data: Record<string, unknown>) => router.patch(`/admin/tickets/${tk.id}`, data as never, { preserveScroll: true });
    const fmt = (iso: string | null) => (iso ? new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(iso)) : '—');

    return (
        <>
            <Head title={tk.subject} />
            <PageBody>
                <Link href="/admin/tickets" className="flex w-fit items-center gap-1 text-sm text-muted-foreground hover:text-foreground"><ArrowLeft className="size-4" />{t('Support tickets')}</Link>
                <PageHeader title={tk.subject} description={<span className="flex flex-wrap items-center gap-2"><span className="font-mono">{tk.ref}</span><Badge variant={STATUS_VARIANT[tk.status]}>{t(STATUS_LABEL[tk.status])}</Badge><Badge variant={PRIORITY_VARIANT[tk.priority]}>{t(tk.priority)}</Badge><SlaChip t={tk} />{tk.escalated && <Badge variant="reseller">{t('escalated by :name', { name: tk.reseller?.name ?? '' })}</Badge>}</span>} />
                <div className="grid gap-4 lg:grid-cols-[1fr_20rem]">
                    <div className="grid content-start gap-4">
                        <Thread messages={p.messages} staffView />
                        <ReplyBox url={`/admin/tickets/${tk.id}/reply`} staff canned={p.canned} statuses={p.statuses} cannedUrl="/admin/canned-replies" disabled={tk.platform ? null : t(':name handles this ticket until they escalate it. You can read it here.', { name: tk.reseller?.name ?? t('The reseller') })} />
                    </div>
                    <div className="grid content-start gap-4">
                        <Card360 title={t('Ticket')}>
                            <div className="grid gap-2 text-sm" data-test="ticket-sidebar">
                                <label className="grid gap-1"><span className="text-xs text-muted-foreground">{t('Assignee')}</span>
                                    <Select value={tk.assignee ? String(tk.assignee.id) : 'none'} onValueChange={(v) => patch({ assigned_to: v === 'none' ? null : Number(v) })} disabled={!tk.platform}><SelectTrigger className="h-8" aria-label={t('Assignee')}><SelectValue /></SelectTrigger><SelectContent><SelectItem value="none">{t('Unassigned')}</SelectItem>{p.staff.map((s) => <SelectItem key={s.id} value={String(s.id)}>{s.name}</SelectItem>)}</SelectContent></Select></label>
                                <label className="grid gap-1"><span className="text-xs text-muted-foreground">{t('Status')}</span>
                                    <Select value={tk.status} onValueChange={(v) => patch({ status: v })} disabled={!tk.platform}><SelectTrigger className="h-8" aria-label={t('Status')}><SelectValue /></SelectTrigger><SelectContent>{p.statuses.map((s) => <SelectItem key={s} value={s}>{t(STATUS_LABEL[s])}</SelectItem>)}</SelectContent></Select></label>
                                <label className="grid gap-1"><span className="text-xs text-muted-foreground">{t('Priority')}</span>
                                    <Select value={tk.priority} onValueChange={(v) => patch({ priority: v })} disabled={!tk.platform}><SelectTrigger className="h-8" aria-label={t('Priority')}><SelectValue /></SelectTrigger><SelectContent>{p.priorities.map((s) => <SelectItem key={s} value={s}>{t(s)}</SelectItem>)}</SelectContent></Select></label>
                                <label className="grid gap-1"><span className="text-xs text-muted-foreground">{t('Topic')}</span>
                                    <Select value={tk.category} onValueChange={(v) => patch({ category: v })} disabled={!tk.platform}><SelectTrigger className="h-8" aria-label={t('Topic')}><SelectValue /></SelectTrigger><SelectContent>{p.categories.map((s) => <SelectItem key={s} value={s}>{t(s)}</SelectItem>)}</SelectContent></Select></label>
                                <dl className="grid gap-1 border-t pt-2 text-xs"><div className="flex justify-between"><dt className="text-muted-foreground">{t('Opened')}</dt><dd>{fmt(tk.created_at)}</dd></div><div className="flex justify-between"><dt className="text-muted-foreground">{t('First response')}</dt><dd>{fmt(tk.first_response_at)}</dd></div><div className="flex justify-between"><dt className="text-muted-foreground">{t('Reply due')}</dt><dd>{tk.status === 'open' ? fmt(tk.sla_due_at) : '—'}</dd></div></dl>
                            </div>
                        </Card360>
                        <Card360 title={t('Customer')}>
                            <div className="grid gap-1 text-sm">
                                {tk.user && <Link href={`/admin/users/${tk.user.id}`} className="font-medium hover:underline">{tk.user.name}</Link>}
                                <span className="text-xs text-muted-foreground">{tk.user?.email}</span>
                                {tk.workspace && <Link href={`/admin/workspaces/${tk.workspace.id}`} className="text-xs hover:underline">{tk.workspace.name}{tk.plan && ` · ${tk.plan}`}</Link>}
                                {tk.reseller && <Link href={`/admin/resellers/${tk.reseller.id}`}><Badge variant="reseller">{tk.reseller.name}</Badge></Link>}
                            </div>
                            {p.others.length > 0 && <ul className="grid gap-1 border-t pt-2 text-xs">{p.others.map((o) => <li key={o.id}><Link href={`/admin/tickets/${o.id}`} className="hover:underline">{o.ref} · {o.subject}</Link> <span className="text-muted-foreground">({t(STATUS_LABEL[o.status])})</span></li>)}</ul>}
                        </Card360>
                    </div>
                </div>
            </PageBody>
        </>
    );
}

AdminTicket.layout = ({ ticket }: Props) => ({ breadcrumbs: [{ title: 'Support tickets', href: '/admin/tickets' }, { title: ticket.ref, href: `/admin/tickets/${ticket.id}`, raw: true }] });
