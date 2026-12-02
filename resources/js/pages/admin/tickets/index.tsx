import { Head, router, useForm } from '@inertiajs/react';
import { LifeBuoy, MessageSquareQuote, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { useAsk } from '@/components/admin/confirm-dialog';
import { StickyFilters } from '@/components/admin/sticky-filters';
import { relativeTime } from '@/components/numbers/number-card';
import { PageBody, PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { SearchInput } from '@/components/search-input';
import { PRIORITY_VARIANT, SlaChip, STATUS_LABEL, STATUS_VARIANT } from '@/components/support/ticket-parts';
import type { Canned, Ticket } from '@/components/support/ticket-parts';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DataTable } from '@/components/ui/data-table';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { FilterChips } from '@/components/ui/filter-chips';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/hooks/use-trans';
import type { Paginated } from '@/types';

type Props = { tickets: Paginated<Ticket>; view: string; counts: Record<string, number | null>; filters: { search: string; priority: string | null; category: string | null }; categories: string[]; priorities: string[]; canned?: Canned[] };

function CannedManager({ open, onOpenChange, canned }: { open: boolean; onOpenChange: (o: boolean) => void; canned: Canned[] }) {
    const { t } = useTrans();
    const ask = useAsk();
    const form = useForm({ title: '', body: '' });

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto rounded-2xl sm:max-w-lg">
                <DialogHeader><DialogTitle>{t('Canned replies')}</DialogTitle><DialogDescription>{t('Saved answers the team can insert into any reply.')}</DialogDescription></DialogHeader>
                <ul className="grid gap-2">{canned.map((c) => <li key={c.id} className="flex items-start gap-2 rounded-xl border p-2 text-sm"><span className="grid flex-1"><span className="font-medium">{c.title}</span><span className="line-clamp-2 text-xs text-muted-foreground">{c.body}</span></span><Button size="icon" variant="ghost" className="size-7" aria-label={t('Delete')} onClick={() => ask(t('Delete canned reply ":title"?', { title: c.title }), () => router.delete(`/admin/canned-replies/${c.id}`, { preserveScroll: true }))}><Trash2 className="size-3.5" /></Button></li>)}</ul>
                <form className="grid gap-2 border-t pt-3" onSubmit={(e: FormEvent) => { e.preventDefault(); form.post('/admin/canned-replies', { preserveScroll: true, onSuccess: () => form.reset() }); }}>
                    <Input value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} placeholder={t('Title, e.g. "Reconnect your number"')} aria-label={t('Title')} />
                    <Textarea rows={4} value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} placeholder={t('Reply text')} aria-label={t('Reply text')} />
                    <Button type="submit" className="w-fit" disabled={!form.data.title.trim() || !form.data.body.trim()}>{t('Add')}</Button>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function AdminTickets({ tickets, view, counts, filters, categories, priorities, canned = [] }: Props) {
    const { t, locale } = useTrans();
    const [managing, setManaging] = useState(false);
    const go = (next: Record<string, string | null>) => router.get('/admin/tickets', Object.fromEntries(Object.entries({ view, ...filters, ...next }).filter(([, v]) => v)) as Record<string, string>, { preserveState: true, replace: true });
    const labels: Record<string, string> = { open: t('Open'), mine: t('Mine'), unassigned: t('Unassigned'), overdue: t('Past SLA'), pending: t('Waiting on customer'), resolved: t('Resolved'), reseller: t('With resellers'), all: t('All') };

    return (
        <>
            <Head title={t('Support tickets')} />
            <StickyFilters />
            <PageBody>
                <PageHeader icon={LifeBuoy} tone="emerald" title={t('Support tickets')} description={t('Direct customers and tickets escalated by resellers. Reply targets: urgent 2 h, high 8 h, normal 24 h, low 72 h.')}
                    stats={[{ label: t('Open'), value: counts.open ?? 0 }, { label: t('Unassigned'), value: counts.unassigned ?? 0 }, { label: t('Past SLA'), value: counts.overdue ?? 0 }, { label: t('Mine'), value: counts.mine ?? 0 }]}
                    actions={<Button variant="outline" onClick={() => setManaging(true)}><MessageSquareQuote />{t('Canned replies')}</Button>} />
                <DataTable<Ticket>
                    id="admin-tickets"
                    label={t('Support tickets')}
                    rows={tickets.data}
                    dense
                    exportName="tickets"
                    onRowOpen={(r) => router.visit(`/admin/tickets/${r.id}`)}
                    toolbarExtra={
                        <>
                            <FilterChips label={t('View')} value={view} onChange={(v) => go({ view: v })} chips={Object.keys(labels).map((k) => ({ value: k, label: labels[k], count: counts[k] ?? undefined }))} />
                            <Select value={filters.priority ?? 'all'} onValueChange={(v) => go({ priority: v === 'all' ? null : v })}><SelectTrigger className="h-8 w-32" aria-label={t('Priority')}><SelectValue /></SelectTrigger><SelectContent><SelectItem value="all">{t('Any priority')}</SelectItem>{priorities.map((p) => <SelectItem key={p} value={p}>{t(p)}</SelectItem>)}</SelectContent></Select>
                            <Select value={filters.category ?? 'all'} onValueChange={(v) => go({ category: v === 'all' ? null : v })}><SelectTrigger className="h-8 w-32" aria-label={t('Category')}><SelectValue /></SelectTrigger><SelectContent><SelectItem value="all">{t('Any topic')}</SelectItem>{categories.map((c) => <SelectItem key={c} value={c}>{t(c)}</SelectItem>)}</SelectContent></Select>
                            <SearchInput value={filters.search} placeholder={t('Subject, email or T-00012')} className="w-56" />
                        </>
                    }
                    columns={[
                        { key: 'ref', label: t('Ticket'), header: t('Ticket'), value: (r) => r.ref, cell: (r) => <span className="grid"><a href={`/admin/tickets/${r.id}`} onClick={(e) => { e.preventDefault(); router.visit(`/admin/tickets/${r.id}`); }} className="font-medium hover:underline">{r.subject}</a><span className="font-mono text-xs text-muted-foreground">{r.ref}</span></span> },
                        { key: 'user', label: t('Customer'), header: t('Customer'), value: (r) => r.user?.email ?? '', cell: (r) => <span className="grid text-xs"><span>{r.user?.name}</span><span className="text-muted-foreground">{r.workspace?.name}{r.reseller && ` · ${r.reseller.name}`}</span></span> },
                        { key: 'priority', label: t('Priority'), header: t('Priority'), value: (r) => r.priority, cell: (r) => <Badge variant={PRIORITY_VARIANT[r.priority]}>{t(r.priority)}</Badge> },
                        { key: 'status', label: t('Status'), header: t('Status'), value: (r) => r.status, cell: (r) => <span className="flex flex-wrap gap-1"><Badge variant={STATUS_VARIANT[r.status]}>{t(STATUS_LABEL[r.status])}</Badge>{r.escalated && <Badge variant="reseller">{t('escalated')}</Badge>}<SlaChip t={r} /></span> },
                        { key: 'assignee', label: t('Assignee'), header: t('Assignee'), className: 'hidden md:table-cell', value: (r) => r.assignee?.name ?? '', cell: (r) => r.assignee?.name ?? <span className="text-muted-foreground">—</span> },
                        { key: 'updated', label: t('Updated'), header: t('Updated'), className: 'hidden lg:table-cell text-xs text-muted-foreground', value: (r) => r.updated_at, cell: (r) => relativeTime(r.updated_at, locale) },
                    ]}
                />
                <Pagination page={tickets} />
            </PageBody>
            <CannedManager open={managing} onOpenChange={setManaging} canned={canned} />
        </>
    );
}

AdminTickets.layout = { breadcrumbs: [{ title: 'Support tickets', href: '/admin/tickets' }] };
