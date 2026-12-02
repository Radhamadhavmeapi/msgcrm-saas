import { Head, Link, router, useForm } from '@inertiajs/react';
import { CalendarPlus, Layers, Repeat } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { STATUS_VARIANT } from '@/components/admin/panels-360';
import { clearStickyFilters, StickyFilters } from '@/components/admin/sticky-filters';
import { money } from '@/components/crm/types';
import InputError from '@/components/input-error';
import { relativeTime } from '@/components/numbers/number-card';
import { PageBody, PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { SearchInput } from '@/components/search-input';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DataTable } from '@/components/ui/data-table';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { FilterChips } from '@/components/ui/filter-chips';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTrans } from '@/hooks/use-trans';
import type { Paginated } from '@/types';

type Row = { id: number; name: string; owner: { id: number; name: string; email: string } | null; reseller: string | null; plan: { id: number; name: string } | null; interval: string | null; last_paid: string | null; mrr: number; expires_at: string | null; state: string; status: string };
type Props = { rows: Paginated<Row>; counts: Record<string, number>; filters: { state: string | null; search: string; plan: number | null; sort: string; dir: 'asc' | 'desc' }; plans: { id: number; name: string }[] };

function Bulk({ ids, mode, plans, onClose }: { ids: number[]; mode: 'extend' | 'plan'; plans: Props['plans']; onClose: () => void }) {
    const { t } = useTrans();
    const form = useForm({ ids, action: mode, days: '30', plan_id: '', reason: '' });

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="rounded-2xl sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{mode === 'extend' ? t('Extend :n subscriptions', { n: ids.length }) : t('Change plan for :n workspaces', { n: ids.length })}</DialogTitle>
                    <DialogDescription>{mode === 'extend' ? t('Adds days to the current expiry (from today if it already expired). No payment is created.') : t('Moves them to the plan right away; expiry dates stay as they are. No payment is created.')}</DialogDescription>
                </DialogHeader>
                <form className="grid gap-3" onSubmit={(e: FormEvent) => { e.preventDefault(); form.post('/admin/subscriptions/bulk', { preserveScroll: true, onSuccess: onClose }); }}>
                    {mode === 'extend' ? (
                        <div className="grid gap-1.5"><Label htmlFor="b-days">{t('Days')}</Label><Input id="b-days" type="number" min={1} value={form.data.days} onChange={(e) => form.setData('days', e.target.value)} /><InputError message={form.errors.days} /></div>
                    ) : (
                        <div className="grid gap-1.5"><Label>{t('Plan')}</Label>
                            <Select value={form.data.plan_id} onValueChange={(v) => form.setData('plan_id', v)}><SelectTrigger><SelectValue placeholder={t('Choose a plan')} /></SelectTrigger><SelectContent>{plans.map((p) => <SelectItem key={p.id} value={String(p.id)}>{p.name}</SelectItem>)}</SelectContent></Select>
                            <InputError message={form.errors.plan_id} />
                        </div>
                    )}
                    <div className="grid gap-1.5"><Label htmlFor="b-reason">{t('Reason (audit log)')}</Label><Input id="b-reason" value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} placeholder={t('e.g. Outage compensation')} /><InputError message={form.errors.reason} /></div>
                    <DialogFooter><Button type="submit" disabled={form.processing || !form.data.reason.trim()}>{mode === 'extend' ? t('Extend') : t('Change plan')}</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function Subscriptions({ rows, counts, filters, plans }: Props) {
    const { t, locale } = useTrans();
    const [bulk, setBulk] = useState<{ ids: number[]; mode: 'extend' | 'plan' } | null>(null);
    const go = (next: Record<string, string | number | null | undefined>) =>
        router.get('/admin/subscriptions', Object.fromEntries(Object.entries({ ...filters, ...next }).filter(([, v]) => v !== null && v !== undefined && v !== '')) as Record<string, string>, { preserveState: true, replace: true, preserveScroll: true });
    const date = (iso: string | null) => (iso ? new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { dateStyle: 'medium' }).format(new Date(iso)) : '—');
    const label: Record<string, string> = { active: t('Active'), trial: t('Trial'), past_due: t('Past due'), expired: t('Expired'), none: t('No plan') };

    return (
        <>
            <Head title={t('Subscriptions')} />
            <StickyFilters />
            <PageBody>
                <PageHeader icon={Repeat} tone="teal" title={t('Subscriptions')} description={t('Every workspace\'s plan and where it stands. Select rows to extend or change plans in bulk.')}
                    stats={[{ label: t('Active'), value: counts.active ?? 0 }, { label: t('Trial'), value: counts.trial ?? 0 }, { label: t('Past due'), value: counts.past_due ?? 0 }, { label: t('Expired'), value: counts.expired ?? 0 }]} />
                <DataTable<Row>
                    id="admin-subscriptions"
                    label={t('Subscriptions')}
                    rows={rows.data}
                    dense
                    selectable
                    exportName="subscriptions"
                    sort={{ key: filters.sort, dir: filters.dir }}
                    onSort={(s) => go({ sort: s.key, dir: s.dir })}
                    onRowOpen={(r) => router.visit(`/admin/workspaces/${r.id}`)}
                    toolbarExtra={
                        <>
                            <FilterChips label={t('State')} value={filters.state} onChange={(v) => go({ state: v, page: null })} chips={[{ value: null, label: t('All') }, ...Object.keys(label).map((k) => ({ value: k, label: label[k], count: counts[k] }))]} />
                            <Select value={filters.plan ? String(filters.plan) : 'all'} onValueChange={(v) => go({ plan: v === 'all' ? null : v })}>
                                <SelectTrigger className="h-8 w-40" aria-label={t('Plan')}><SelectValue /></SelectTrigger>
                                <SelectContent><SelectItem value="all">{t('All plans')}</SelectItem>{plans.map((p) => <SelectItem key={p.id} value={String(p.id)}>{p.name}</SelectItem>)}</SelectContent>
                            </Select>
                            <SearchInput value={filters.search} placeholder={t('Workspace or owner email')} className="w-56" />
                            {(filters.state || filters.plan || filters.search) && <Button size="sm" variant="ghost" onClick={() => clearStickyFilters('/admin/subscriptions')}>{t('Clear')}</Button>}
                        </>
                    }
                    bulkActions={(ids, clear) => (
                        <>
                            <Button size="sm" variant="outline" onClick={() => { setBulk({ ids, mode: 'extend' }); clear(); }}><CalendarPlus className="size-3.5" />{t('Extend')}</Button>
                            <Button size="sm" variant="outline" onClick={() => { setBulk({ ids, mode: 'plan' }); clear(); }}><Layers className="size-3.5" />{t('Change plan')}</Button>
                        </>
                    )}
                    columns={[
                        { key: 'name', label: t('Workspace'), header: t('Workspace'), sortable: true, value: (r) => r.name, cell: (r) => <Link href={`/admin/workspaces/${r.id}`} className="font-medium hover:underline">{r.name}</Link> },
                        { key: 'owner', label: t('Owner'), header: t('Owner'), value: (r) => r.owner?.email ?? '', cell: (r) => (r.owner ? <Link href={`/admin/users/${r.owner.id}`} className="text-xs hover:underline">{r.owner.email}</Link> : '—') },
                        { key: 'plan', label: t('Plan'), header: t('Plan'), value: (r) => r.plan?.name ?? '', cell: (r) => <span>{r.plan?.name ?? '—'}{r.interval && <span className="ml-1 text-xs text-muted-foreground">{r.interval === 'year' ? t('yearly') : t('monthly')}</span>}</span> },
                        { key: 'state', label: t('State'), header: t('State'), value: (r) => r.state, cell: (r) => <Badge variant={STATUS_VARIANT[r.state] ?? 'muted'}>{label[r.state] ?? r.state}</Badge> },
                        { key: 'plan_expires_at', label: t('Expires'), header: t('Expires'), sortable: true, value: (r) => r.expires_at ?? '', cell: (r) => <span className="grid"><span>{date(r.expires_at)}</span>{r.expires_at && <span className="text-xs text-muted-foreground">{relativeTime(r.expires_at, locale)}</span>}</span> },
                        { key: 'mrr', label: 'MRR', header: 'MRR', className: 'text-right tabular', value: (r) => r.mrr, cell: (r) => (r.mrr ? money(r.mrr) : '—') },
                        { key: 'last_paid', label: t('Last paid'), header: t('Last paid'), className: 'hidden lg:table-cell text-xs text-muted-foreground', value: (r) => r.last_paid ?? '', cell: (r) => (r.last_paid ? relativeTime(r.last_paid, locale) : '—') },
                        { key: 'reseller', label: t('Reseller'), header: t('Reseller'), className: 'hidden xl:table-cell', value: (r) => r.reseller ?? '', cell: (r) => r.reseller ?? <span className="text-muted-foreground">{t('Direct')}</span> },
                    ]}
                />
                <Pagination page={rows} />
            </PageBody>
            {bulk && <Bulk ids={bulk.ids} mode={bulk.mode} plans={plans} onClose={() => setBulk(null)} />}
        </>
    );
}

Subscriptions.layout = { breadcrumbs: [{ title: 'Subscriptions', href: '/admin/subscriptions' }] };
