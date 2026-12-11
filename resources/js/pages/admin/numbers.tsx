import { Head, Link, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { HealthPill } from '@/components/admin/panels-360';
import { StickyFilters } from '@/components/admin/sticky-filters';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { BellRing, PlugZap, Smartphone } from 'lucide-react';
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

export default function AdminNumbers({ numbers, filters, counts, reasons = {} }: { numbers: Paginated<Row>; filters: { search: string; status: string | null; reason?: string | null }; counts: Record<string, number>; reasons?: Record<string, number> }) {
    const ask = useAsk();
    const [notifying, setNotifying] = useState<number[] | null>(null);
    const notifyForm = useForm({ title: '', message: '' });
    const tableLabels = useTableLabels();
    const { t, locale } = useTrans();

    return (
        <>
            <Head title={t('Numbers')} />
            <PageBody>
                <StickyFilters />
                <PageHeader icon={Smartphone} tone="emerald" title={t('Numbers monitor')} description={t('Health of every WhatsApp number on the platform. Select numbers to notify their owners.')}
                    stats={[{ label: t('Connected'), value: counts.connected ?? 0 }, { label: t('Disconnected'), value: (counts.disconnected ?? 0) + (counts.logged_out ?? 0) }, { label: t('At risk'), value: counts.at_risk ?? 0 }]} />
                <div className="flex flex-wrap items-center gap-1.5 text-xs" data-test="number-summary">
                    {([
                        ['connected', t('Connected')],
                        ['disconnected', t('Disconnected')],
                        ['logged_out', t('Logged out')],
                        ['waiting', t('Waiting for QR')],
                    ] as const).map(([k, label]) => (
                        <Link key={k} href={filters.status === k ? '/admin/numbers' : `/admin/numbers?status=${k}`} className={`rounded-full border px-2.5 py-0.5 hover:bg-accent ${filters.status === k ? 'bg-accent font-medium' : ''}`}>
                            {label} <span className="tabular font-medium">{counts[k] ?? 0}</span>
                        </Link>
                    ))}
                </div>
                {Object.keys(reasons).length > 0 && (
                    <div className="flex flex-wrap items-center gap-1.5 text-xs" data-test="disconnect-reasons">
                        <span className="text-muted-foreground">{t('Disconnect reasons:')}</span>
                        {Object.entries(reasons).map(([r, c]) => (
                            <Link key={r} href={`/admin/numbers?status=disconnected&reason=${encodeURIComponent(r)}`} className={`rounded-full border px-2 py-0.5 hover:bg-accent ${filters.reason === r ? 'bg-accent font-medium' : ''}`}>{t(`error.${r}`)} · {c}</Link>
                        ))}
                    </div>
                )}
                <ListToolbar
                    path="/admin/numbers"
                    filters={filters}
                    counts={counts}
                    searchPlaceholder={t('Search phone, name or workspace')}
                    chips={[
                        { value: null, label: 'All', countKey: 'all' },
                        { value: 'at_risk', label: 'At risk', countKey: 'at_risk' },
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
                    dense
                    selectable
                    bulkActions={(ids, clear) => <Button size="sm" variant="outline" onClick={() => { setNotifying(ids); clear(); }}><BellRing className="size-3.5" />{t('Notify owners')}</Button>}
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
                        { key: 'workspace', value: (n) => n.workspace?.name ?? '', label: t('Workspace'), sortable: true, header: t('Workspace'), cell: (n) => (n.workspace ? <Link href={`/admin/workspaces/${n.workspace.id}`} className="hover:underline">{n.workspace.name}</Link> : '—') },
                        { key: 'status', value: (n) => n.status, label: t('Status'), sortable: true, header: t('Status'), cell: (n) => <NumberStatusBadge status={n.status} reason={n.last_error} /> },
                        { key: 'health', value: (n) => n.health_score ?? 100, label: t('Health'), sortable: true, header: t('Health'), cell: (n) => (n.health_score === null || n.health_score === undefined ? '—' : <HealthPill score={n.health_score} />) },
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
            <Dialog open={!!notifying} onOpenChange={(o) => !o && setNotifying(null)}>
                <DialogContent className="rounded-2xl sm:max-w-md">
                    <DialogHeader><DialogTitle>{t('Notify the owners of :n numbers', { n: notifying?.length ?? 0 })}</DialogTitle><DialogDescription>{t('Owners and admins of each workspace get it in the bell and by email, with the list of their numbers.')}</DialogDescription></DialogHeader>
                    <form className="grid gap-3" onSubmit={(e: FormEvent) => { e.preventDefault(); notifyForm.transform((d) => ({ ...d, ids: notifying })); notifyForm.post('/admin/numbers/notify', { preserveScroll: true, onSuccess: () => { notifyForm.reset(); setNotifying(null); } }); }}>
                        <div className="flex flex-wrap gap-1.5">
                            {[[t('Please reconnect your WhatsApp number'), t('One of your numbers is disconnected. Open Numbers and scan the QR code again to resume sending.')], [t('Your number is at risk'), t('Many messages from your number failed or were reported. Slow down sending and message only people who opted in.')]].map(([title, msg]) => (
                                <Button key={title} type="button" size="sm" variant="outline" onClick={() => notifyForm.setData({ title, message: msg })}>{title}</Button>
                            ))}
                        </div>
                        <Input value={notifyForm.data.title} onChange={(e) => notifyForm.setData('title', e.target.value)} placeholder={t('Title')} aria-label={t('Title')} />
                        <Textarea rows={4} value={notifyForm.data.message} onChange={(e) => notifyForm.setData('message', e.target.value)} placeholder={t('Message')} aria-label={t('Message')} />
                        <DialogFooter><Button type="submit" disabled={notifyForm.processing || !notifyForm.data.title.trim() || !notifyForm.data.message.trim()}>{t('Send')}</Button></DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}

AdminNumbers.layout = { breadcrumbs: [{ title: 'Numbers', href: '/admin/numbers' }] };
