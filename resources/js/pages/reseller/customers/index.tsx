import { Head, Link, router } from '@inertiajs/react';
import { Ban, Play, Plus, Users } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { ListToolbar } from '@/components/list-toolbar';
import { PageBody, PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { StatusBadge } from '@/components/status-badge';
import { UserCell } from '@/components/user-cell';
import { Button } from '@/components/ui/button';
import { DataTable } from '@/components/ui/data-table';
import { useTableLabels } from '@/hooks/use-table-labels';
import { useTrans } from '@/hooks/use-trans';
import type { Paginated } from '@/types';

type Customer = {
    id: number;
    name: string;
    owner: { name: string; email: string } | null;
    members: number;
    status: 'active' | 'suspended';
    created_at: string;
};

type Props = {
    customers: Paginated<Customer>;
    filters: { search: string; status: string | null };
    counts: Record<string, number>;
    canAdd: boolean;
    limit: number | null;
};

export default function Customers({ customers, filters, counts, canAdd, limit }: Props) {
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
                            <Button size="sm" variant="destructive" onClick={() => confirm(t('Suspend :count customers?', { count: ids.length })) && bulk(ids, 'suspend', clear)}>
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
        </>
    );
}

Customers.layout = { breadcrumbs: [{ title: 'Customers', href: '/reseller/customers' }] };
