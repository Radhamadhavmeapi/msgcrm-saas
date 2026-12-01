import { Head, Link, router } from '@inertiajs/react';
import { MoreHorizontal, Plus } from 'lucide-react';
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
};

type Props = { resellers: Paginated<AdminReseller>; filters: { search: string; status: string | null }; counts: Record<string, number> };

export default function AdminResellers({ resellers, filters, counts }: Props) {
    const { t } = useTrans();

    return (
        <>
            <Head title={t('Resellers')} />
            <PageBody>
                <PageHeader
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
                    label={t('Resellers')}
                    rows={resellers.data}
                    empty={<EmptyState illustration="empty" title={t('No resellers yet')} />}
                    columns={[
                        {
                            key: 'name',
                            header: t('Reseller'),
                            cell: (r) => (
                                <div className="grid">
                                    <span className="font-medium">{r.name}</span>
                                    <span className="font-mono text-xs text-muted-foreground">{r.slug}</span>
                                </div>
                            ),
                        },
                        { key: 'owner', header: t('Owner'), className: 'hidden md:table-cell', cell: (r) => <UserCell name={r.owner?.name} email={r.owner?.email} /> },
                        {
                            key: 'customers',
                            header: t('Customers'),
                            className: 'min-w-40',
                            cell: (r) => <Meter label={t('Customer workspaces')} used={r.customers} limit={r.max_workspaces} unlimitedLabel={t('Unlimited')} />,
                        },
                        { key: 'numbers', header: t('Numbers limit'), className: 'hidden lg:table-cell tabular', cell: (r) => r.max_numbers ?? '∞' },
                        { key: 'status', header: t('Status'), cell: (r) => <StatusBadge status={r.status} /> },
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
                                        <DropdownMenuItem asChild>
                                            <Link href={`/admin/resellers/${r.id}/edit`}>{t('Edit limits')}</Link>
                                        </DropdownMenuItem>
                                        {r.status === 'active' ? (
                                            <DropdownMenuItem className="text-destructive-foreground" onSelect={() => router.post(`/admin/resellers/${r.id}/suspend`, {}, { preserveScroll: true })}>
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
        </>
    );
}

AdminResellers.layout = { breadcrumbs: [{ title: 'Resellers', href: '/admin/resellers' }] };
