import { Head, Link, router } from '@inertiajs/react';
import { PlugZap, Smartphone } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/empty-state';
import { ListToolbar } from '@/components/list-toolbar';
import { NumberStatusBadge } from '@/components/numbers/number-status';
import { relativeTime } from '@/components/numbers/number-card';
import { PageBody, PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { DataTable } from '@/components/ui/data-table';
import { useTableLabels } from '@/hooks/use-table-labels';
import { useTrans } from '@/hooks/use-trans';
import { formatPhone } from '@/lib/phone';
import { useAsk } from '@/components/admin/confirm-dialog';
import type { Paginated, WaNumberCard } from '@/types';

type Row = WaNumberCard & { workspace: { id: number; name: string } | null };

export default function AdminNumbers({ numbers, filters, counts }: { numbers: Paginated<Row>; filters: { search: string; status: string | null }; counts: Record<string, number> }) {
    const ask = useAsk();
    const tableLabels = useTableLabels();
    const { t, locale } = useTrans();

    return (
        <>
            <Head title={t('Numbers')} />
            <PageBody>
                <PageHeader icon={Smartphone} tone="emerald" title={t('Numbers')} description={t('Health of every WhatsApp number on the platform.')} />
                <ListToolbar
                    path="/admin/numbers"
                    filters={filters}
                    counts={counts}
                    searchPlaceholder={t('Search phone, name or workspace')}
                    chips={[
                        { value: null, label: 'All', countKey: 'all' },
                        { value: 'connected', label: 'status.connected', countKey: 'connected' },
                        { value: 'connecting', label: 'status.connecting', countKey: 'connecting' },
                        { value: 'disconnected', label: 'status.disconnected', countKey: 'disconnected' },
                        { value: 'logged_out', label: 'status.logged_out', countKey: 'logged_out' },
                        { value: 'qr', label: 'status.qr', countKey: 'qr' },
                    ]}
                />
                <DataTable
                    id="admin-numbers"
                    exportName="numbers"
                    labels={tableLabels.labels}
                    label={t('Numbers')}
                    rows={numbers.data}
                    empty={<EmptyState illustration="numbers" title={t('No numbers found')} />}
                    columns={[
                        {
                            key: 'number', value: (n) => n.phone ?? '', label: t('Number'), sortable: true,
                            header: t('Number'),
                            cell: (n) => (
                                <div className="grid">
                                    <span className="font-medium">{n.name || t('New number')}</span>
                                    <span className="text-xs text-muted-foreground tabular">{formatPhone(n.phone) || '—'}</span>
                                </div>
                            ),
                        },
                        { key: 'workspace', value: (n) => n.workspace?.name ?? '', label: t('Workspace'), sortable: true, header: t('Workspace'), cell: (n) => (n.workspace ? <Link href={`/admin/workspaces?search=${encodeURIComponent(n.workspace.name)}`} className="hover:underline">{n.workspace.name}</Link> : '—') },
                        { key: 'status', value: (n) => n.status, label: t('Status'), sortable: true, header: t('Status'), cell: (n) => <NumberStatusBadge status={n.status} /> },
                        { key: 'error', value: (n) => n.last_error ?? '', label: t('Last error'), header: t('Last error'), className: 'hidden lg:table-cell text-xs text-muted-foreground', cell: (n) => (n.last_error ? t(`error.${n.last_error}`) : '—') },
                        { key: 'seen', value: (n) => n.last_seen_at ?? '', label: t('Last seen'), sortable: true, header: t('Last seen'), className: 'hidden md:table-cell text-muted-foreground', cell: (n) => relativeTime(n.last_seen_at, locale) ?? '—' },
                        {
                            key: 'actions',
                            header: <span className="sr-only">{t('Actions')}</span>,
                            className: 'text-right',
                            cell: (n) =>
                                n.status === 'connected' || n.status === 'connecting' ? (
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        className="text-destructive-foreground"
                                        onClick={() => ask(t('Disconnect this number? The session is kept and the owner can reconnect.'), () => router.post(`/admin/numbers/${n.id}/disconnect`, {}, { preserveScroll: true }))}
                                    >
                                        <PlugZap className="size-3.5" />
                                        {t('Force disconnect')}
                                    </Button>
                                ) : null,
                        },
                        { key: 'since', value: (n) => n.connected_at ?? '', label: t('Connected since'), header: t('Connected since'), className: 'hidden md:table-cell text-muted-foreground', cell: (n) => (n.status === 'connected' ? (relativeTime(n.connected_at, locale) ?? '—') : '—') },
                    ]}
                />
                <Pagination page={numbers} />
            </PageBody>
        </>
    );
}

AdminNumbers.layout = { breadcrumbs: [{ title: 'Numbers', href: '/admin/numbers' }] };
