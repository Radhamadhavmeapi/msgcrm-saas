import { Head, Link, router } from '@inertiajs/react';
import { MoreHorizontal, Plus, Store } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageBody, PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { SearchInput } from '@/components/search-input';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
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

export default function AdminResellers({ resellers, filters }: { resellers: Paginated<AdminReseller>; filters: { search: string } }) {
    const { t } = useTrans();
    const lim = (v: number | null) => (v === null ? '∞' : v);

    return (
        <>
            <Head title={t('Resellers')} />
            <PageBody>
                <PageHeader
                    title={t('Resellers')}
                    description={t('White-label partners and their limits.')}
                    actions={
                        <Button asChild className="gap-1.5">
                            <Link href="/admin/resellers/create">
                                <Plus className="size-4" />
                                {t('New reseller')}
                            </Link>
                        </Button>
                    }
                />
                <SearchInput value={filters.search} placeholder={t('Search by name or slug')} />
                {resellers.data.length === 0 ? (
                    <EmptyState icon={Store} title={t('No resellers yet')} />
                ) : (
                    <Card className="py-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>{t('Reseller')}</TableHead>
                                    <TableHead>{t('Owner')}</TableHead>
                                    <TableHead>{t('Customers')}</TableHead>
                                    <TableHead className="hidden lg:table-cell">{t('Numbers limit')}</TableHead>
                                    <TableHead>{t('Status')}</TableHead>
                                    <TableHead className="w-12" />
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {resellers.data.map((r) => (
                                    <TableRow key={r.id}>
                                        <TableCell>
                                            <div className="font-medium">{r.name}</div>
                                            <div className="font-mono text-xs text-muted-foreground">{r.slug}</div>
                                        </TableCell>
                                        <TableCell>
                                            <div>{r.owner?.name}</div>
                                            <div className="text-xs text-muted-foreground">{r.owner?.email}</div>
                                        </TableCell>
                                        <TableCell className="tabular-nums">
                                            {r.customers} / {lim(r.max_workspaces)}
                                        </TableCell>
                                        <TableCell className="hidden tabular-nums lg:table-cell">{lim(r.max_numbers)}</TableCell>
                                        <TableCell>
                                            <StatusBadge status={r.status} />
                                        </TableCell>
                                        <TableCell>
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
                                                        <DropdownMenuItem className="text-destructive" onSelect={() => router.post(`/admin/resellers/${r.id}/suspend`, {}, { preserveScroll: true })}>
                                                            {t('Suspend')}
                                                        </DropdownMenuItem>
                                                    ) : (
                                                        <DropdownMenuItem onSelect={() => router.post(`/admin/resellers/${r.id}/activate`, {}, { preserveScroll: true })}>
                                                            {t('Reactivate')}
                                                        </DropdownMenuItem>
                                                    )}
                                                </DropdownMenuContent>
                                            </DropdownMenu>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </Card>
                )}
                <Pagination page={resellers} />
            </PageBody>
        </>
    );
}

AdminResellers.layout = { breadcrumbs: [{ title: 'Resellers', href: '/admin/resellers' }] };
