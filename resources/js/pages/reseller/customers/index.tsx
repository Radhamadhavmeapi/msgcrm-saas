import { Head, Link, router } from '@inertiajs/react';
import { Building2, MoreHorizontal, Plus } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageBody, PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { SearchInput } from '@/components/search-input';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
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
    filters: { search: string };
    canAdd: boolean;
    limit: number | null;
};

export default function Customers({ customers, filters, canAdd, limit }: Props) {
    const { t, locale } = useTrans();
    const date = (iso: string) => new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { dateStyle: 'medium' }).format(new Date(iso));

    return (
        <>
            <Head title={t('Customers')} />
            <PageBody>
                <PageHeader
                    title={t('Customers')}
                    description={limit === null ? t('Workspaces of your customers.') : t('Workspaces of your customers (limit :limit).', { limit })}
                    actions={
                        canAdd ? (
                            <Button asChild className="gap-1.5">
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
                <SearchInput value={filters.search} placeholder={t('Search by name or email')} />

                {customers.data.length === 0 ? (
                    <EmptyState
                        icon={Building2}
                        title={filters.search ? t('No customers match your search') : t('No customers yet')}
                        description={filters.search ? undefined : t('Add your first customer to give them their own workspace.')}
                    />
                ) : (
                    <Card className="py-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>{t('Workspace')}</TableHead>
                                    <TableHead>{t('Owner')}</TableHead>
                                    <TableHead className="hidden md:table-cell">{t('Members')}</TableHead>
                                    <TableHead>{t('Status')}</TableHead>
                                    <TableHead className="hidden md:table-cell">{t('Created')}</TableHead>
                                    <TableHead className="w-12" />
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {customers.data.map((c) => (
                                    <TableRow key={c.id}>
                                        <TableCell className="font-medium">{c.name}</TableCell>
                                        <TableCell>
                                            <div>{c.owner?.name}</div>
                                            <div className="text-xs text-muted-foreground">{c.owner?.email}</div>
                                        </TableCell>
                                        <TableCell className="hidden md:table-cell">{c.members}</TableCell>
                                        <TableCell>
                                            <StatusBadge status={c.status} />
                                        </TableCell>
                                        <TableCell className="hidden text-muted-foreground md:table-cell">{date(c.created_at)}</TableCell>
                                        <TableCell>
                                            <DropdownMenu>
                                                <DropdownMenuTrigger asChild>
                                                    <Button variant="ghost" size="icon" className="size-8" aria-label={t('Actions')}>
                                                        <MoreHorizontal className="size-4" />
                                                    </Button>
                                                </DropdownMenuTrigger>
                                                <DropdownMenuContent align="end">
                                                    {c.status === 'active' ? (
                                                        <DropdownMenuItem
                                                            className="text-destructive"
                                                            onSelect={() => router.post(`/reseller/customers/${c.id}/suspend`, {}, { preserveScroll: true })}
                                                        >
                                                            {t('Suspend')}
                                                        </DropdownMenuItem>
                                                    ) : (
                                                        <DropdownMenuItem
                                                            onSelect={() => router.post(`/reseller/customers/${c.id}/activate`, {}, { preserveScroll: true })}
                                                        >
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
                <Pagination page={customers} />
            </PageBody>
        </>
    );
}

Customers.layout = { breadcrumbs: [{ title: 'Customers', href: '/reseller/customers' }] };
