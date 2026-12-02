import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Ban, Play, Plus, Users } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { ListToolbar } from '@/components/list-toolbar';
import { PageBody, PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { StatusBadge } from '@/components/status-badge';
import { UserCell } from '@/components/user-cell';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import InputError from '@/components/input-error';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { DataTable } from '@/components/ui/data-table';
import { useTableLabels } from '@/hooks/use-table-labels';
import { useTrans } from '@/hooks/use-trans';
import { useAsk } from '@/components/admin/confirm-dialog';
import type { Paginated } from '@/types';

type Customer = {
    id: number;
    name: string;
    owner: { name: string; email: string } | null;
    members: number;
    status: 'active' | 'suspended';
    plan: { id: number; name: string } | null;
    plan_expires_at: string | null;
    billing_state: 'active' | 'grace' | 'paused';
    created_at: string;
};

function PlanDialog({ customer, plans, onClose }: { customer: Customer; plans: { id: number; name: string }[]; onClose: () => void }) {
    const { t } = useTrans();
    const form = useForm({ plan_id: customer.plan ? String(customer.plan.id) : 'none', plan_expires_at: customer.plan_expires_at ?? '' });

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="rounded-2xl sm:max-w-sm">
                <DialogHeader>
                    <DialogTitle>{t('Plan for :name', { name: customer.name })}</DialogTitle>
                    <DialogDescription>{t('Sending pauses a few days after the expiry date unless the customer renews.')}</DialogDescription>
                </DialogHeader>
                <Select value={form.data.plan_id} onValueChange={(v) => form.setData('plan_id', v)}>
                    <SelectTrigger aria-label={t('Plan')}>
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="none">{t('Default (no plan)')}</SelectItem>
                        {plans.map((p) => (
                            <SelectItem key={p.id} value={String(p.id)}>
                                {p.name}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <Input type="date" value={form.data.plan_expires_at} onChange={(e) => form.setData('plan_expires_at', e.target.value)} aria-label={t('Expires on')} />
                <InputError message={form.errors.plan_expires_at ?? form.errors.plan_id} />
                <DialogFooter>
                    <Button
                        variant="gradient"
                        disabled={form.processing}
                        onClick={() => {
                            form.transform((d) => ({ plan_id: d.plan_id === 'none' ? null : Number(d.plan_id), plan_expires_at: d.plan_expires_at || null }) as unknown as typeof d);
                            form.patch(`/reseller/customers/${customer.id}/plan`, { preserveScroll: true, onSuccess: onClose });
                        }}
                    >
                        {t('Save')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

type Props = {
    customers: Paginated<Customer>;
    filters: { search: string; status: string | null };
    counts: Record<string, number>;
    canAdd: boolean;
    limit: number | null;
    plans: { id: number; name: string }[];
};

export default function Customers({ customers, filters, counts, canAdd, limit, plans }: Props) {
    const ask = useAsk();
    const [planFor, setPlanFor] = useState<Customer | null>(null);
    const tableLabels = useTableLabels();
    const { t, locale } = useTrans();
    const date = (iso: string) => new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { dateStyle: 'medium' }).format(new Date(iso));
    const bulk = (ids: number[], action: string, clear: () => void) => router.post('/reseller/customers/bulk', { ids, action }, { preserveScroll: true, onSuccess: clear });

    return (
        <>
            <Head title={t('Customers')} />
            <PageBody>
                <PageHeader icon={Users} tone="amber"
                    title={t('Customers')}
                    description={limit === null ? t('Workspaces of your customers.') : t('Workspaces of your customers (limit :limit).', { limit })}
                    actions={
                        canAdd ? (
                            <Button asChild variant="gradient">
                                <Link href="/reseller/customers/create">
                                    <Plus className="size-4" />
                                    {t('Add customer')}
                                </Link>
                            </Button>
                        ) : (
                            <p className="text-sm text-muted-foreground">{t('Customer limit reached')}</p>
                        )
                    }
                />
                <ListToolbar
                    path="/reseller/customers"
                    filters={filters}
                    counts={counts}
                    searchPlaceholder={t('Search by name or email')}
                    chips={[
                        { value: null, label: 'All', countKey: 'all' },
                        { value: 'active', label: 'Active', countKey: 'active' },
                        { value: 'suspended', label: 'Suspended', countKey: 'suspended' },
                    ]}
                />
                <DataTable
                    id="reseller-customers"
                    exportName="customers"
                    labels={tableLabels.labels}
                    label={t('Customers')}
                    rows={customers.data}
                    selectable
                    selectLabel={t('Select row')}
                    selectAllLabel={t('Select all')}
                    selectedLabel={(n) => t(':count selected', { count: n })}
                    empty={
                        <EmptyState
                            illustration="contacts"
                            title={filters.search || filters.status ? t('No customers match your search') : t('No customers yet')}
                            description={filters.search ? undefined : t('Add your first customer to give them their own workspace.')}
                        />
                    }
                    bulkActions={(ids, clear) => (
                        <>
                            <Button size="sm" variant="outline" onClick={() => bulk(ids, 'activate', clear)}>
                                <Play className="size-3.5" />
                                {t('Reactivate')}
                            </Button>
                            <Button size="sm" variant="destructive" onClick={() => ask(t('Suspend :count customers?', { count: ids.length }), () => bulk(ids, 'suspend', clear))}>
                                <Ban className="size-3.5" />
                                {t('Suspend')}
                            </Button>
                        </>
                    )}
                    columns={[
                        { key: 'name', value: (c) => c.name, label: t('Workspace'), sortable: true, header: t('Workspace'), cell: (c) => <span className="font-medium">{c.name}</span> },
                        { key: 'owner', value: (c) => c.owner?.email ?? '', label: t('Owner'), header: t('Owner'), cell: (c) => <UserCell name={c.owner?.name} email={c.owner?.email} /> },
                        { key: 'members', value: (c) => c.members, label: t('Members'), sortable: true, header: t('Members'), className: 'hidden md:table-cell tabular', cell: (c) => c.members },
                        { key: 'status', value: (c) => c.status, label: t('Status'), sortable: true, header: t('Status'), cell: (c) => <StatusBadge status={c.status} /> },
                        {
                            key: 'plan',
                            value: (c) => c.plan?.name ?? '',
                            label: t('Plan'),
                            sortable: true,
                            header: t('Plan'),
                            cell: (c) => (
                                <button type="button" className="text-left hover:underline" onClick={() => setPlanFor(c)}>
                                    {c.plan?.name ?? t('Default')}
                                    {c.plan_expires_at && <span className="block text-xs text-muted-foreground">{t('until :d', { d: date(c.plan_expires_at) })}</span>}
                                    {c.billing_state !== 'active' && <Badge variant={c.billing_state === 'paused' ? 'destructive' : 'warning'}>{c.billing_state === 'paused' ? t('Sending paused') : t('Grace period')}</Badge>}
                                </button>
                            ),
                        },
                        { key: 'created', value: (c) => c.created_at, label: t('Created'), sortable: true, header: t('Created'), className: 'hidden md:table-cell text-muted-foreground', cell: (c) => date(c.created_at) },
                        {
                            key: 'actions',
                            header: <span className="sr-only">{t('Actions')}</span>,
                            className: 'text-right',
                            cell: (c) =>
                                c.status === 'active' ? (
                                    <Button size="sm" variant="ghost" className="text-destructive-foreground" onClick={() => router.post(`/reseller/customers/${c.id}/suspend`, {}, { preserveScroll: true })}>
                                        {t('Suspend')}
                                    </Button>
                                ) : (
                                    <Button size="sm" variant="ghost" onClick={() => router.post(`/reseller/customers/${c.id}/activate`, {}, { preserveScroll: true })}>
                                        {t('Reactivate')}
                                    </Button>
                                ),
                        },
                    ]}
                />
                <Pagination page={customers} />
            </PageBody>
            {planFor && <PlanDialog customer={planFor} plans={plans} onClose={() => setPlanFor(null)} />}
        </>
    );
}

Customers.layout = { breadcrumbs: [{ title: 'Customers', href: '/reseller/customers' }] };
