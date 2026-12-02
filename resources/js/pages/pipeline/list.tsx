import { Head, Link, router } from '@inertiajs/react';
import { Download, List, Plus, X } from 'lucide-react';
import { useState } from 'react';
import { DealDialog } from '@/components/crm/deal-dialog';
import { PipelineNav } from '@/components/crm/pipeline-nav';
import type { SavedViewRow } from '@/components/crm/saved-views';
import { SavedViews } from '@/components/crm/saved-views';
import type { DealCard, PipelineShared } from '@/components/crm/types';
import { money, SOURCE_LABELS } from '@/components/crm/types';
import { EmptyState } from '@/components/empty-state';
import { PageBody, PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { SearchInput } from '@/components/search-input';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTrans } from '@/hooks/use-trans';
import { formatPhone } from '@/lib/phone';
import type { Paginated } from '@/types';

type Filters = { owner?: string; stage?: string; status?: string; value_min?: string; value_max?: string; close_from?: string; close_to?: string; tag?: string; source?: string; q?: string; overdue?: string };
type Props = PipelineShared & { deals: Paginated<DealCard>; filters: Filters; totals: { count: number; value: number }; sort: { key: string; dir: 'asc' | 'desc' }; savedViews: SavedViewRow[] };

export default function PipelineList(p: Props) {
    const { t, locale } = useTrans();
    const [selected, setSelected] = useState<number[]>([]);
    const [creating, setCreating] = useState(false);
    const [bulk, setBulk] = useState<{ action: string; value: string }>({ action: '', value: '' });
    const f = p.filters;
    const base = { pipeline: String(p.pipeline.id), sort: p.sort.key, dir: p.sort.dir };
    const go = (next: Record<string, unknown>) =>
        router.get('/pipeline/list', Object.fromEntries(Object.entries({ ...base, ...f, ...next }).filter(([, v]) => v !== undefined && v !== null && v !== '')) as Record<string, string>, { preserveState: true, replace: true, preserveScroll: true });
    const sortBy = (key: string) => go({ sort: key, dir: p.sort.key === key && p.sort.dir === 'desc' ? 'asc' : 'desc' });
    const exportUrl = `/pipeline/export?${new URLSearchParams(Object.fromEntries(Object.entries({ pipeline: String(p.pipeline.id), ...f }).filter(([, v]) => v)) as Record<string, string>).toString()}`;
    const ids = p.deals.data.map((d) => d.id);
    const allOn = ids.length > 0 && ids.every((id) => selected.includes(id));
    const date = (iso: string | null) => (iso ? new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { dateStyle: 'medium' }).format(new Date(iso)) : '—');
    const active = Object.values(f).some(Boolean);
    const sel = (key: keyof Filters, label: string, options: [string, string][], width = 'w-40') => (
        <Select value={f[key] ?? 'all'} onValueChange={(v) => go({ [key]: v === 'all' ? undefined : v })}>
            <SelectTrigger className={`h-9 ${width}`} aria-label={label}>
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                <SelectItem value="all">{label}</SelectItem>
                {options.map(([v, l]) => (
                    <SelectItem key={v} value={v}>
                        {l}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
    const th = (key: string, label: string, right = false) => (
        <th className={`px-3 py-2 font-medium ${right ? 'text-right' : 'text-left'}`} aria-sort={p.sort.key === key ? (p.sort.dir === 'asc' ? 'ascending' : 'descending') : undefined}>
            <button type="button" onClick={() => sortBy(key)} className="hover:text-foreground">
                {label} {p.sort.key === key ? (p.sort.dir === 'asc' ? '↑' : '↓') : ''}
            </button>
        </th>
    );
    const runBulk = () =>
        bulk.action &&
        (bulk.action !== 'delete' || confirm(t('Delete :n deals?', { n: selected.length }))) &&
        router.post('/deals/bulk', { ids: selected, action: bulk.action, value: bulk.value || null }, { preserveScroll: true, onSuccess: () => { setSelected([]); setBulk({ action: '', value: '' }); } });

    return (
        <>
            <Head title={t('Deals')} />
            <PageBody>
                <PageHeader
                    icon={List}
                    tone="violet"
                    title={t('Deals')}
                    description={p.pipeline.name}
                    stats={[{ label: t('Deals'), value: p.totals.count.toLocaleString() }, { label: t('Total value'), value: money(p.totals.value, p.currency, true) }]}
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <a href={exportUrl}>
                                    <Download />
                                    {t('Export CSV')}
                                </a>
                            </Button>
                            <Button variant="gradient" onClick={() => setCreating(true)}>
                                <Plus />
                                {t('New deal')}
                            </Button>
                        </>
                    }
                />
                <PipelineNav current="list" pipelines={p.pipelines} pipelineId={p.pipeline.id} />
                <div className="flex flex-wrap items-center gap-2">
                    <SearchInput value={f.q ?? ''} onSearch={(q: string) => go({ q: q || undefined })} placeholder={t('Search deals or contacts')} className="w-60" />
                    {sel('owner', t('All owners'), [['me', t('My deals')], ['none', t('No owner')], ...p.members.map((m) => [String(m.id), m.name] as [string, string])])}
                    {sel('stage', t('All stages'), p.pipeline.stages.map((s) => [String(s.id), s.name]))}
                    {sel('status', t('Any status'), [['open', t('Open')], ['won', t('Won')], ['lost', t('Lost')]], 'w-32')}
                    {sel('source', t('All sources'), p.sources.map((s) => [s, t(SOURCE_LABELS[s] ?? s)]))}
                    {p.tags.length > 0 && sel('tag', t('All tags'), p.tags.map((tg) => [String(tg.id), tg.name]), 'w-32')}
                    <div className="flex items-center gap-1">
                        <Input type="number" min="0" className="h-9 w-28" placeholder={t('Min value')} defaultValue={f.value_min} onBlur={(e) => e.target.value !== (f.value_min ?? '') && go({ value_min: e.target.value || undefined })} aria-label={t('Min value')} />
                        <Input type="number" min="0" className="h-9 w-28" placeholder={t('Max value')} defaultValue={f.value_max} onBlur={(e) => e.target.value !== (f.value_max ?? '') && go({ value_max: e.target.value || undefined })} aria-label={t('Max value')} />
                    </div>
                    <div className="flex items-center gap-1 text-xs text-muted-foreground">
                        {t('Closes')}
                        <Input type="date" className="h-9 w-36" defaultValue={f.close_from} onChange={(e) => go({ close_from: e.target.value || undefined })} aria-label={t('Close from')} />
                        –
                        <Input type="date" className="h-9 w-36" defaultValue={f.close_to} onChange={(e) => go({ close_to: e.target.value || undefined })} aria-label={t('Close to')} />
                    </div>
                    <label className="flex items-center gap-1.5 text-sm">
                        <Checkbox checked={!!f.overdue} onCheckedChange={(c) => go({ overdue: c ? '1' : undefined })} />
                        {t('Overdue tasks')}
                    </label>
                    {active && (
                        <Button variant="ghost" size="sm" onClick={() => router.get('/pipeline/list', { pipeline: p.pipeline.id })}>
                            <X className="size-3.5" />
                            {t('Clear')}
                        </Button>
                    )}
                    <div className="ml-auto">
                        <SavedViews page="deals" views={p.savedViews} filters={f} onApply={(v) => router.get('/pipeline/list', { pipeline: p.pipeline.id, ...(v as Record<string, string>) })} />
                    </div>
                </div>

                {selected.length > 0 && (
                    <div className="sticky top-16 z-10 flex flex-wrap items-center gap-2 rounded-xl border bg-card p-2 shadow-soft">
                        <span className="px-2 text-sm font-medium">{t(':n selected', { n: selected.length })}</span>
                        <Select value={bulk.action} onValueChange={(v) => setBulk({ action: v, value: '' })}>
                            <SelectTrigger className="h-8 w-40" aria-label={t('Bulk action')}>
                                <SelectValue placeholder={t('Choose action')} />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="owner">{t('Change owner')}</SelectItem>
                                <SelectItem value="stage">{t('Move to stage')}</SelectItem>
                                {p.tags.length > 0 && <SelectItem value="tag">{t('Add tag')}</SelectItem>}
                                <SelectItem value="delete">{t('Delete')}</SelectItem>
                            </SelectContent>
                        </Select>
                        {bulk.action && bulk.action !== 'delete' && (
                            <Select value={bulk.value} onValueChange={(v) => setBulk((b) => ({ ...b, value: v }))}>
                                <SelectTrigger className="h-8 w-44" aria-label={t('Value')}>
                                    <SelectValue placeholder={t('Choose…')} />
                                </SelectTrigger>
                                <SelectContent>
                                    {(bulk.action === 'owner' ? p.members.map((m) => [String(m.id), m.name]) : bulk.action === 'stage' ? p.pipeline.stages.filter((s) => s.type === 'open').map((s) => [String(s.id), s.name]) : p.tags.map((tg) => [String(tg.id), tg.name])).map(([v, l]) => (
                                        <SelectItem key={v} value={v}>
                                            {l}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        )}
                        <Button size="sm" variant={bulk.action === 'delete' ? 'destructive' : 'gradient'} disabled={!bulk.action || (bulk.action !== 'delete' && !bulk.value)} onClick={runBulk}>
                            {t('Apply')}
                        </Button>
                        <Button size="sm" variant="ghost" onClick={() => setSelected([])}>
                            {t('Cancel')}
                        </Button>
                    </div>
                )}

                {p.deals.data.length === 0 ? (
                    <EmptyState icon={List} title={active ? t('No deals match these filters') : t('No deals yet')} description={t('Create a deal from here, from the board, a contact or a chat.')} />
                ) : (
                    <div className="overflow-x-auto rounded-2xl border bg-card/80 shadow-soft">
                        <table className="w-full min-w-[60rem] text-sm">
                            <thead className="text-xs text-muted-foreground">
                                <tr className="border-b">
                                    <th className="w-10 px-3 py-2">
                                        <Checkbox checked={allOn} onCheckedChange={(c) => setSelected(c ? ids : [])} aria-label={t('Select all')} />
                                    </th>
                                    {th('title', t('Deal'))}
                                    <th className="px-3 py-2 text-left font-medium">{t('Contact')}</th>
                                    <th className="px-3 py-2 text-left font-medium">{t('Stage')}</th>
                                    {th('value', t('Value'), true)}
                                    <th className="px-3 py-2 text-right font-medium">{t('Weighted')}</th>
                                    {th('expected_close_on', t('Expected close'))}
                                    <th className="px-3 py-2 text-left font-medium">{t('Owner')}</th>
                                    <th className="px-3 py-2 text-left font-medium">{t('Source')}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {p.deals.data.map((d) => (
                                    <tr key={d.id} className="border-t hover:bg-muted/40">
                                        <td className="px-3 py-2">
                                            <Checkbox checked={selected.includes(d.id)} onCheckedChange={(c) => setSelected((s) => (c ? [...s, d.id] : s.filter((x) => x !== d.id)))} aria-label={t('Select :name', { name: d.title })} />
                                        </td>
                                        <td className="max-w-64 px-3 py-2">
                                            <Link href={`/deals/${d.id}`} className="block truncate font-medium hover:underline">
                                                {d.title}
                                            </Link>
                                            <span className="flex flex-wrap gap-1">
                                                {d.tags.map((tg) => (
                                                    <span key={tg.id} className="text-[10px]" style={{ color: tg.color }}>
                                                        #{tg.name}
                                                    </span>
                                                ))}
                                                {d.overdue_tasks > 0 && <Badge variant="danger">{t(':n overdue', { n: d.overdue_tasks })}</Badge>}
                                            </span>
                                        </td>
                                        <td className="max-w-48 truncate px-3 py-2">{d.contact ? <Link href={`/contacts/${d.contact.id}`} className="hover:underline">{d.contact.name || formatPhone(d.contact.phone)}</Link> : '—'}</td>
                                        <td className="px-3 py-2">
                                            <span className="inline-flex items-center gap-1.5">
                                                <span className="size-2 rounded-full" style={{ background: d.stage?.color }} />
                                                {d.stage?.name}
                                                {d.status !== 'open' && <Badge variant={d.status === 'won' ? 'success' : 'muted'}>{d.status === 'won' ? t('Won') : t('Lost')}</Badge>}
                                            </span>
                                        </td>
                                        <td className="px-3 py-2 text-right font-medium tabular">{money(d.value, d.currency)}</td>
                                        <td className="px-3 py-2 text-right text-muted-foreground tabular">{money(d.weighted, d.currency)}</td>
                                        <td className="px-3 py-2 whitespace-nowrap">{date(d.expected_close_on)}</td>
                                        <td className="max-w-32 truncate px-3 py-2">{d.owner?.name ?? '—'}</td>
                                        <td className="px-3 py-2 text-muted-foreground">{d.source ? t(SOURCE_LABELS[d.source] ?? d.source) : '—'}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <Pagination page={p.deals} />
            </PageBody>
            {creating && <DealDialog open onClose={() => setCreating(false)} stages={p.pipeline.stages} members={p.members} tags={p.tags} sources={p.sources} currency={p.currency} />}
        </>
    );
}

PipelineList.layout = { breadcrumbs: [{ title: 'Pipeline', href: '/pipeline' }, { title: 'Deals', href: '/pipeline/list' }] };
