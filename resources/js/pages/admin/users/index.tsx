import { Head, router } from '@inertiajs/react';
import { Ban, MoreHorizontal, ShieldCheck, UserCheck } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { ListToolbar } from '@/components/list-toolbar';
import { PageBody, PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { StatusBadge } from '@/components/status-badge';
import { UserCell } from '@/components/user-cell';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DataTable } from '@/components/ui/data-table';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { useTrans } from '@/hooks/use-trans';
import type { Paginated } from '@/types';

type Row = {
    id: number;
    name: string;
    email: string;
    reseller: string | null;
    workspaces: number;
    is_super_admin: boolean;
    two_factor: boolean;
    verified: boolean;
    suspended: boolean;
    created_at: string;
    can_act: boolean;
};

type Props = { users: Paginated<Row>; filters: { search: string; status: string | null }; counts: Record<string, number> };

export default function AdminUsers({ users, filters, counts }: Props) {
    const { t, locale } = useTrans();
    const date = (iso: string) => new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { dateStyle: 'medium' }).format(new Date(iso));
    const bulk = (ids: number[], action: string, clear: () => void) => router.post('/admin/users/bulk', { ids, action }, { preserveScroll: true, onSuccess: clear });

    return (
        <>
            <Head title={t('Users')} />
            <PageBody>
                <PageHeader title={t('Users')} description={t('Every account on the platform. Impersonation and suspension are recorded in the audit log.')} />
                <ListToolbar
                    path="/admin/users"
                    filters={filters}
                    counts={counts}
                    searchPlaceholder={t('Search by name or email')}
                    chips={[
                        { value: null, label: 'All', countKey: 'all' },
                        { value: 'active', label: 'Active', countKey: 'active' },
                        { value: 'suspended', label: 'Suspended', countKey: 'suspended' },
                        { value: 'admins', label: 'Super admins', countKey: 'admins' },
                    ]}
                />
                <DataTable
                    label={t('Users')}
                    rows={users.data}
                    selectable
                    selectLabel={t('Select row')}
                    selectAllLabel={t('Select all')}
                    selectedLabel={(n) => t(':count selected', { count: n })}
                    empty={<EmptyState illustration="contacts" title={t('No users found')} />}
                    bulkActions={(ids, clear) => (
                        <>
                            <Button size="sm" variant="outline" onClick={() => bulk(ids, 'unsuspend', clear)}>
                                <UserCheck className="size-3.5" />
                                {t('Unsuspend')}
                            </Button>
                            <Button size="sm" variant="destructive" onClick={() => confirm(t('Suspend :count users? They will be signed out.', { count: ids.length })) && bulk(ids, 'suspend', clear)}>
                                <Ban className="size-3.5" />
                                {t('Suspend')}
                            </Button>
                        </>
                    )}
                    columns={[
                        {
                            key: 'user',
                            header: t('User'),
                            cell: (u) => (
                                <UserCell
                                    name={u.name}
                                    email={`${u.email}${!u.verified ? ` · ${t('unverified')}` : ''}${u.two_factor ? ' · 2FA' : ''}`}
                                    extra={
                                        u.is_super_admin && (
                                            <Badge variant="ai" className="gap-1">
                                                <ShieldCheck className="size-3" />
                                                {t('Super admin')}
                                            </Badge>
                                        )
                                    }
                                />
                            ),
                        },
                        { key: 'reseller', header: t('Reseller'), className: 'hidden md:table-cell', cell: (u) => u.reseller ?? <span className="text-muted-foreground">{t('Direct')}</span> },
                        { key: 'workspaces', header: t('Workspaces'), className: 'hidden md:table-cell tabular', cell: (u) => u.workspaces },
                        { key: 'status', header: t('Status'), cell: (u) => <StatusBadge status={u.suspended ? 'suspended' : 'active'} /> },
                        { key: 'joined', header: t('Joined'), className: 'hidden lg:table-cell text-muted-foreground', cell: (u) => date(u.created_at) },
                        {
                            key: 'actions',
                            header: <span className="sr-only">{t('Actions')}</span>,
                            className: 'w-12',
                            cell: (u) =>
                                u.can_act && (
                                    <DropdownMenu>
                                        <DropdownMenuTrigger asChild>
                                            <Button variant="ghost" size="icon" className="size-8" aria-label={t('Actions')}>
                                                <MoreHorizontal className="size-4" />
                                            </Button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent align="end">
                                            {!u.suspended && <DropdownMenuItem onSelect={() => router.post(`/admin/users/${u.id}/impersonate`)}>{t('Impersonate')}</DropdownMenuItem>}
                                            <DropdownMenuSeparator />
                                            {u.suspended ? (
                                                <DropdownMenuItem onSelect={() => router.post(`/admin/users/${u.id}/unsuspend`, {}, { preserveScroll: true })}>{t('Unsuspend')}</DropdownMenuItem>
                                            ) : (
                                                <DropdownMenuItem
                                                    className="text-destructive-foreground"
                                                    onSelect={() => confirm(t('Suspend :name? They will be signed out.', { name: u.name })) && router.post(`/admin/users/${u.id}/suspend`, {}, { preserveScroll: true })}
                                                >
                                                    {t('Suspend')}
                                                </DropdownMenuItem>
                                            )}
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                ),
                        },
                    ]}
                />
                <Pagination page={users} />
            </PageBody>
        </>
    );
}

AdminUsers.layout = { breadcrumbs: [{ title: 'Users', href: '/admin/users' }] };
