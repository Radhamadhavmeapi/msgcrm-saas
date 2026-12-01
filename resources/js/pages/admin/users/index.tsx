import { Head, router } from '@inertiajs/react';
import { MoreHorizontal, ShieldCheck, Users } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageBody, PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { SearchInput } from '@/components/search-input';
import { StatusBadge } from '@/components/status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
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

export default function AdminUsers({ users, filters }: { users: Paginated<Row>; filters: { search: string } }) {
    const { t, locale } = useTrans();
    const date = (iso: string) => new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { dateStyle: 'medium' }).format(new Date(iso));

    return (
        <>
            <Head title={t('Users')} />
            <PageBody>
                <PageHeader title={t('Users')} description={t('Every account on the platform. Impersonation and suspension are recorded in the audit log.')} />
                <SearchInput value={filters.search} placeholder={t('Search by name or email')} />
                {users.data.length === 0 ? (
                    <EmptyState icon={Users} title={t('No users found')} />
                ) : (
                    <Card className="py-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>{t('User')}</TableHead>
                                    <TableHead className="hidden md:table-cell">{t('Reseller')}</TableHead>
                                    <TableHead className="hidden md:table-cell">{t('Workspaces')}</TableHead>
                                    <TableHead>{t('Status')}</TableHead>
                                    <TableHead className="hidden lg:table-cell">{t('Joined')}</TableHead>
                                    <TableHead className="w-12" />
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {users.data.map((u) => (
                                    <TableRow key={u.id}>
                                        <TableCell>
                                            <div className="flex items-center gap-1.5 font-medium">
                                                {u.name}
                                                {u.is_super_admin && (
                                                    <Badge variant="secondary" className="gap-1">
                                                        <ShieldCheck className="size-3" />
                                                        {t('Super admin')}
                                                    </Badge>
                                                )}
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                {u.email}
                                                {!u.verified && ` · ${t('unverified')}`}
                                                {u.two_factor && ' · 2FA'}
                                            </div>
                                        </TableCell>
                                        <TableCell className="hidden md:table-cell">{u.reseller ?? <span className="text-muted-foreground">{t('Direct')}</span>}</TableCell>
                                        <TableCell className="hidden md:table-cell">{u.workspaces}</TableCell>
                                        <TableCell>
                                            <StatusBadge status={u.suspended ? 'suspended' : 'active'} />
                                        </TableCell>
                                        <TableCell className="hidden text-muted-foreground lg:table-cell">{date(u.created_at)}</TableCell>
                                        <TableCell>
                                            {u.can_act && (
                                                <DropdownMenu>
                                                    <DropdownMenuTrigger asChild>
                                                        <Button variant="ghost" size="icon" className="size-8" aria-label={t('Actions')}>
                                                            <MoreHorizontal className="size-4" />
                                                        </Button>
                                                    </DropdownMenuTrigger>
                                                    <DropdownMenuContent align="end">
                                                        {!u.suspended && (
                                                            <DropdownMenuItem onSelect={() => router.post(`/admin/users/${u.id}/impersonate`)}>
                                                                {t('Impersonate')}
                                                            </DropdownMenuItem>
                                                        )}
                                                        <DropdownMenuSeparator />
                                                        {u.suspended ? (
                                                            <DropdownMenuItem onSelect={() => router.post(`/admin/users/${u.id}/unsuspend`, {}, { preserveScroll: true })}>
                                                                {t('Unsuspend')}
                                                            </DropdownMenuItem>
                                                        ) : (
                                                            <DropdownMenuItem
                                                                className="text-destructive"
                                                                onSelect={() =>
                                                                    confirm(t('Suspend :name? They will be signed out.', { name: u.name })) &&
                                                                    router.post(`/admin/users/${u.id}/suspend`, {}, { preserveScroll: true })
                                                                }
                                                            >
                                                                {t('Suspend')}
                                                            </DropdownMenuItem>
                                                        )}
                                                    </DropdownMenuContent>
                                                </DropdownMenu>
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </Card>
                )}
                <Pagination page={users} />
            </PageBody>
        </>
    );
}

AdminUsers.layout = { breadcrumbs: [{ title: 'Users', href: '/admin/users' }] };
