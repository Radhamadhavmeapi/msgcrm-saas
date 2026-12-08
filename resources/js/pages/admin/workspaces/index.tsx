import { Head, Link, router } from '@inertiajs/react';
import { Ban, Building2, Play } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { StickyFilters } from '@/components/admin/sticky-filters';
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
import { useAsk } from '@/components/admin/confirm-dialog';
import { daysLeftText, expiryTone, shortDate } from '@/lib/expiry';
import { cn } from '@/lib/utils';
import type { Paginated } from '@/types';

type Row = {
    plan: string | null;
    plan_expires_at: string | null;
    days_left: number | null;
    numbers: number;
    billing: string;
    sending: string | null;
    id: number;
    name: string;
    owner: { id: number; name: string; email: string } | null;
    reseller: string | null;
    members: number;
    status: 'active' | 'suspended';
    created_at: string;
};

type Props = { workspaces: Paginated<Row>; filters: { search: string; status: string | null }; counts: Record<string, number> };

export default function AdminWorkspaces({ workspaces, filters, counts }: Props) {
    const ask = useAsk();
    const tableLabels = useTableLabels();
    const { t, locale } = useTrans();
    const date = (iso: string) => new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { dateStyle: 'medium' }).format(new Date(iso));
    const bulk = (ids: number[], action: string, clear: () => void) => router.post('/admin/workspaces/bulk', { ids, action }, { preserveScroll: true, onSuccess: clear });

    return (
        <>
            <Head title={t('Workspaces')} />
            <PageBody>
                <PageHeader icon={Building2} tone="indigo" title={t('Workspaces')} description={t('Every customer workspace on the platform.')} />
                <StickyFilters />
                <ListToolbar
                    path="/admin/workspaces"
                    filters={filters}
                    counts={counts}
                    searchPlaceholder={t('Search by name or owner email')}
                    chips={[
                        { value: null, label: 'All', countKey: 'all' },
                        { value: 'active', label: 'Active', countKey: 'active' },
                        { value: 'suspended', label: 'Suspended', countKey: 'suspended' },
                        { value: 'expiring', label: 'Expiring in 7 days', countKey: 'expiring' },
                        { value: 'expired', label: 'Expired', countKey: 'expired' },
                    ]}
                />
                <DataTable
                    id="admin-workspaces"
                    exportName="workspaces"
                    labels={tableLabels.labels}
                    label={t('Workspaces')}
                    rows={workspaces.data}
                    dense
                    onRowOpen={(w) => router.visit(`/admin/workspaces/${w.id}`)}
                    selectable
                    selectLabel={t('Select row')}
                    selectAllLabel={t('Select all')}
                    selectedLabel={(n) => t(':count selected', { count: n })}
                    empty={<EmptyState illustration="empty" title={t('No workspaces found')} />}
                    bulkActions={(ids, clear) => (
                        <>
                            <Button size="sm" variant="outline" onClick={() => bulk(ids, 'activate', clear)}>
                                <Play className="size-3.5" />
                                {t('Reactivate')}
                            </Button>
                            <Button size="sm" variant="destructive" onClick={() => ask(t('Suspend :count workspaces?', { count: ids.length }), () => bulk(ids, 'suspend', clear))}>
                                <Ban className="size-3.5" />
                                {t('Suspend')}
                            </Button>
                        </>
                    )}
                    columns={[
                        {
                            key: 'name', value: (w) => w.name, label: t('Workspace'), sortable: true,
                            header: t('Workspace'),
                            cell: (w) => (
                                <Link href={`/admin/workspaces/${w.id}`} className="font-medium hover:underline">
                                    {w.name} <span className="text-xs text-muted-foreground tabular">#{w.id}</span>
                                </Link>
                            ),
                        },
                        { key: 'owner', value: (w) => w.owner?.email ?? '', label: t('Owner'), header: t('Owner'), cell: (w) => <UserCell name={w.owner?.name} email={w.owner?.email} /> },
                        { key: 'reseller', value: (w) => w.reseller ?? '', label: t('Reseller'), header: t('Reseller'), className: 'hidden md:table-cell', cell: (w) => w.reseller ?? <span className="text-muted-foreground">{t('Direct')}</span> },
                        { key: 'plan', value: (w) => w.plan ?? '', label: t('Plan'), sortable: true, header: t('Plan'), className: 'hidden md:table-cell', cell: (w) => (
                            <span>{w.plan ?? '—'}</span>
                        ) },
                        { key: 'expiry', value: (w) => w.plan_expires_at ?? '', label: t('Expiry date (IST)'), sortable: true, header: t('Expiry date (IST)'), className: 'hidden md:table-cell tabular', cell: (w) => (w.plan_expires_at ? shortDate(w.plan_expires_at, locale, true) : '—') },
                        { key: 'days_left', value: (w) => w.days_left ?? -99999, label: t('Days left'), sortable: true, header: t('Days left'), className: 'tabular', cell: (w) => <span className={cn('font-medium', expiryTone(w.days_left))}>{daysLeftText(t, w.days_left)}</span> },
                        { key: 'numbers', value: (w) => w.numbers, label: t('Numbers'), sortable: true, header: t('Numbers'), className: 'hidden lg:table-cell tabular', cell: (w) => w.numbers },
                        { key: 'sending', value: (w) => w.sending ?? w.billing, label: t('Sending'), header: t('Sending'), className: 'hidden lg:table-cell', cell: (w) => (w.sending === 'admin' ? <Badge variant="danger">{t('suspended')}</Badge> : w.billing !== 'active' ? <Badge variant="warning">{t(w.billing)}</Badge> : <span className="text-xs text-muted-foreground">{t('OK')}</span>) },
                        { key: 'members', value: (w) => w.members, label: t('Members'), sortable: true, header: t('Members'), className: 'hidden md:table-cell tabular', cell: (w) => w.members },
                        { key: 'status', value: (w) => w.status, label: t('Status'), sortable: true, header: t('Status'), cell: (w) => <StatusBadge status={w.status} /> },
                        { key: 'created', value: (w) => w.created_at, label: t('Created'), sortable: true, header: t('Created'), className: 'hidden lg:table-cell text-muted-foreground', cell: (w) => date(w.created_at) },
                        {
                            key: 'actions',
                            header: <span className="sr-only">{t('Actions')}</span>,
                            className: 'text-right',
                            cell: (w) =>
                                w.status === 'active' ? (
                                    <Button size="sm" variant="ghost" className="text-destructive-foreground" onClick={() => router.post(`/admin/workspaces/${w.id}/suspend`, {}, { preserveScroll: true })}>
                                        {t('Suspend')}
                                    </Button>
                                ) : (
                                    <Button size="sm" variant="ghost" onClick={() => router.post(`/admin/workspaces/${w.id}/activate`, {}, { preserveScroll: true })}>
                                        {t('Reactivate')}
                                    </Button>
                                ),
                        },
                    ]}
                />
                <Pagination page={workspaces} />
            </PageBody>
        </>
    );
}

AdminWorkspaces.layout = { breadcrumbs: [{ title: 'Workspaces', href: '/admin/workspaces' }] };
