import { Head, Link, router } from '@inertiajs/react';
import { MoreHorizontal, Plus, Store } from 'lucide-react';
import { useState } from 'react';
import { SuspendResellerDialog } from '@/components/admin/suspend-reseller';
import { money } from '@/components/crm/types';
import { StickyFilters } from '@/components/admin/sticky-filters';
import { EmptyState } from '@/components/empty-state';
import { ListToolbar } from '@/components/list-toolbar';
import { PageBody, PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { StatusBadge } from '@/components/status-badge';
import { UserCell } from '@/components/user-cell';
import { Button } from '@/components/ui/button';
import { DataTable } from '@/components/ui/data-table';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Meter } from '@/components/ui/meter';
import { useTableLabels } from '@/hooks/use-table-labels';
import { useTrans } from '@/hooks/use-trans';
import type { Paginated } from '@/types';

export type AdminReseller = {
    id: number;
    name: string;
    slug: string;
    status: 'active' | 'suspended';
    max_workspaces: number | null;
    max_numbers: number | null;
    monthly_message_pool: number | null;
    credits: string;
    owner: { name: string; email: string } | null;
    customers: number;
    created_at: string;
    commission_rate: number;
    revenue_month: number;
    balance: number;
    stats: { key: string; used: number; limit: number | null }[];
};

type Props = { resellers: Paginated<AdminReseller>; filters: { search: string; status: string | null }; counts: Record<string, number> };

export default function AdminResellers({ resellers, filters, counts }: Props) {
    const tableLabels = useTableLabels();
    const { t } = useTrans();
    const [suspending, setSuspending] = useState<AdminReseller | null>(null);
    const stat = (r: AdminReseller, key: string) => r.stats.find((s) => s.key === key) ?? { used: 0, limit: null };

    return (
        <>
            <Head title={t('Resellers')} />
            <PageBody>
                <StickyFilters />
                <PageHeader icon={Store} tone="amber"
                    title={t('Resellers')}
                    description={t('White-label partners and their limits.')}
                    actions={
                        <Button asChild variant="gradient">
                            <Link href="/admin/resellers/create">
                                <Plus className="size-4" />
                                {t('New reseller')}
                            </Link>
                        </Button>
                    }
                />
                <ListToolbar
                    path="/admin/resellers"
                    filters={filters}
                    counts={counts}
                    searchPlaceholder={t('Search by name or slug')}
                    chips={[
                        { value: null, label: 'All', countKey: 'all' },
                        { value: 'active', label: 'Active', countKey: 'active' },
                        { value: 'suspended', label: 'Suspended', countKey: 'suspended' },
                    ]}
                />
                <DataTable
                    id="admin-resellers"
                    exportName="resellers"
                    labels={tableLabels.labels}
                    label={t('Resellers')}
                    rows={resellers.data}
                    dense
                    onRowOpen={(r) => router.visit(`/admin/resellers/${r.id}`)}
                    empty={<EmptyState illustration="empty" title={t('No resellers yet')} />}
                    columns={[
                        {
                            key: 'name', value: (r) => r.name, label: t('Reseller'), sortable: true,
                            header: t('Reseller'),
                            cell: (r) => (
                                <div className="grid">
                                    <Link href={`/admin/resellers/${r.id}`} className="font-medium hover:underline">{r.name}</Link>
                                    <span className="font-mono text-xs text-muted-foreground">{r.slug}</span>
                                </div>
                            ),
                        },
                        { key: 'owner', value: (r) => r.owner?.email ?? '', label: t('Owner'), header: t('Owner'), className: 'hidden md:table-cell', cell: (r) => <UserCell name={r.owner?.name} email={r.owner?.email} /> },
                        {
                            key: 'customers', value: (r) => r.customers, label: t('Customers'), sortable: true,
                            header: t('Customers'),
                            className: 'min-w-40',
                            cell: (r) => <Meter label={t('Customer workspaces')} used={r.customers} limit={r.max_workspaces} unlimitedLabel={t('Unlimited')} />,
                        },
                        { key: 'numbers', value: (r) => stat(r, 'numbers').used, label: t('Numbers'), header: t('Numbers'), className: 'hidden lg:table-cell min-w-36', cell: (r) => <Meter label={t('Numbers')} used={stat(r, 'numbers').used} limit={stat(r, 'numbers').limit} unlimitedLabel={t('Unlimited')} /> },
                        { key: 'messages', value: (r) => stat(r, 'messages').used, label: t('Messages this month'), header: t('Messages / pool'), className: 'hidden xl:table-cell min-w-36', cell: (r) => <Meter label={t('Messages this month')} used={stat(r, 'messages').used} limit={stat(r, 'messages').limit} unlimitedLabel={t('Unlimited')} /> },
                        { key: 'revenue', value: (r) => r.revenue_month, label: t('Revenue this month'), sortable: true, header: t('Revenue (month)'), className: 'text-right tabular', cell: (r) => money(r.revenue_month) },
                        { key: 'balance', value: (r) => r.balance, label: t('Commission balance'), header: t('Balance'), className: 'hidden lg:table-cell text-right tabular', cell: (r) => <span title={t('Commission rate :r%', { r: r.commission_rate })}>{money(r.balance)}</span> },
                        { key: 'status', value: (r) => r.status, label: t('Status'), sortable: true, header: t('Status'), cell: (r) => <StatusBadge status={r.status} /> },
                        {
                            key: 'actions',
                            header: <span className="sr-only">{t('Actions')}</span>,
                            className: 'w-12',
                            cell: (r) => (
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <Button variant="ghost" size="icon" className="size-8" aria-label={t('Actions')}>
                                            <MoreHorizontal className="size-4" />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end">
                                        <DropdownMenuItem asChild><Link href={`/admin/resellers/${r.id}`}>{t('Open')}</Link></DropdownMenuItem>
                                        <DropdownMenuItem asChild>
                                            <Link href={`/admin/resellers/${r.id}/edit`}>{t('Edit limits')}</Link>
                                        </DropdownMenuItem>
                                        {r.status === 'active' ? (
                                            <DropdownMenuItem className="text-destructive-foreground" onSelect={() => setSuspending(r)}>
                                                {t('Suspend')}
                                            </DropdownMenuItem>
                                        ) : (
                                            <DropdownMenuItem onSelect={() => router.post(`/admin/resellers/${r.id}/activate`, {}, { preserveScroll: true })}>{t('Reactivate')}</DropdownMenuItem>
                                        )}
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            ),
                        },
                    ]}
                />
                <Pagination page={resellers} />
            </PageBody>
            {suspending && <SuspendResellerDialog reseller={suspending} customers={suspending.customers} onClose={() => setSuspending(null)} />}
        </>
    );
}

AdminResellers.layout = { breadcrumbs: [{ title: 'Resellers', href: '/admin/resellers' }] };
