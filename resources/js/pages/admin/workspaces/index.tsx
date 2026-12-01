import { Head, router } from '@inertiajs/react';
import { Building2 } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageBody, PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { SearchInput } from '@/components/search-input';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';
import type { Paginated } from '@/types';

type Row = {
    id: number;
    name: string;
    owner: { id: number; name: string; email: string } | null;
    reseller: string | null;
    members: number;
    status: 'active' | 'suspended';
    created_at: string;
};

export default function AdminWorkspaces({ workspaces, filters }: { workspaces: Paginated<Row>; filters: { search: string; status: string | null } }) {
    const { t, locale } = useTrans();
    const date = (iso: string) => new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { dateStyle: 'medium' }).format(new Date(iso));
    const setStatus = (status: string | null) =>
        router.get('/admin/workspaces', { ...(filters.search ? { search: filters.search } : {}), ...(status ? { status } : {}) }, { preserveState: true, replace: true });

    return (
        <>
            <Head title={t('Workspaces')} />
            <PageBody>
                <PageHeader title={t('Workspaces')} description={t('Every customer workspace on the platform.')} />
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
                    <SearchInput value={filters.search} placeholder={t('Search by name or owner email')} />
                    <div className="flex gap-1">
                        {[
                            [null, 'All'],
                            ['active', 'Active'],
                            ['suspended', 'Suspended'],
                        ].map(([value, label]) => (
                            <Button
                                key={label}
                                size="sm"
                                variant="outline"
                                className={cn((filters.status ?? null) === value && 'bg-muted')}
                                onClick={() => setStatus(value)}
                            >
                                {t(label as string)}
                            </Button>
                        ))}
                    </div>
                </div>
                {workspaces.data.length === 0 ? (
                    <EmptyState icon={Building2} title={t('No workspaces found')} />
                ) : (
                    <Card className="py-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>{t('Workspace')}</TableHead>
                                    <TableHead>{t('Owner')}</TableHead>
                                    <TableHead className="hidden md:table-cell">{t('Reseller')}</TableHead>
                                    <TableHead className="hidden md:table-cell">{t('Members')}</TableHead>
                                    <TableHead>{t('Status')}</TableHead>
                                    <TableHead className="hidden lg:table-cell">{t('Created')}</TableHead>
                                    <TableHead />
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {workspaces.data.map((w) => (
                                    <TableRow key={w.id}>
                                        <TableCell className="font-medium">
                                            {w.name} <span className="text-xs text-muted-foreground">#{w.id}</span>
                                        </TableCell>
                                        <TableCell>
                                            <div>{w.owner?.name}</div>
                                            <div className="text-xs text-muted-foreground">{w.owner?.email}</div>
                                        </TableCell>
                                        <TableCell className="hidden md:table-cell">{w.reseller ?? <span className="text-muted-foreground">{t('Direct')}</span>}</TableCell>
                                        <TableCell className="hidden md:table-cell">{w.members}</TableCell>
                                        <TableCell>
                                            <StatusBadge status={w.status} />
                                        </TableCell>
                                        <TableCell className="hidden text-muted-foreground lg:table-cell">{date(w.created_at)}</TableCell>
                                        <TableCell className="text-right">
                                            {w.status === 'active' ? (
                                                <Button size="sm" variant="ghost" className="text-destructive" onClick={() => router.post(`/admin/workspaces/${w.id}/suspend`, {}, { preserveScroll: true })}>
                                                    {t('Suspend')}
                                                </Button>
                                            ) : (
                                                <Button size="sm" variant="ghost" onClick={() => router.post(`/admin/workspaces/${w.id}/activate`, {}, { preserveScroll: true })}>
                                                    {t('Reactivate')}
                                                </Button>
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </Card>
                )}
                <Pagination page={workspaces} />
            </PageBody>
        </>
    );
}

AdminWorkspaces.layout = { breadcrumbs: [{ title: 'Workspaces', href: '/admin/workspaces' }] };
