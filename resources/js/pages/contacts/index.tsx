import { Head, Link, router, useForm } from '@inertiajs/react';
import { BellOff, Bell, Download, Filter, PencilLine, ListPlus, Plus, Search, ShieldCheck, Tag as TagIcon, Trash2, Upload, UserRound, Users, X } from 'lucide-react';
import type { FormEvent } from 'react';
import { useEffect, useRef, useState } from 'react';
import { ContactFormDialog } from '@/components/contacts/contact-form-dialog';
import { useContactDrawer, withContactDrawer } from '@/components/contacts/contact-drawer';
import { ContactsNav } from '@/components/contacts/contacts-nav';
import { initials, StageDot, TagPill } from '@/components/contacts/tag-pill';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { relativeTime } from '@/components/numbers/number-card';
import { PageBody, PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
import { Checkbox } from '@/components/ui/checkbox';
import { Button } from '@/components/ui/button';
import type { Column } from '@/components/ui/data-table';
import { DataTable } from '@/components/ui/data-table';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { FilterChips } from '@/components/ui/filter-chips';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTableLabels } from '@/hooks/use-table-labels';
import { useTrans } from '@/hooks/use-trans';
import { formatPhone } from '@/lib/phone';
import type { Paginated } from '@/types';
import type { ContactFilters, ContactLookups, ContactRow } from '@/types/contacts';
import { HeatBadge } from '@/components/crm/heat-badge';
import type { SavedViewRow } from '@/components/crm/saved-views';
import { SavedViews } from '@/components/crm/saved-views';
import { SOURCE_LABELS } from '@/components/crm/types';
import { AddToPipelineDialog } from '@/components/crm/add-to-pipeline';
import { DealBadges } from '@/components/crm/deal-badges';

type Props = ContactLookups & {
    contacts: Paginated<ContactRow>;
    filters: ContactFilters;
    counts: Record<string, number>;
    savedViews: SavedViewRow[];
    scoreRules: { hot: number; warm: number };
    sources: string[];
    companies: { id: number; name: string }[];
    exportColumns: string[];
    canPipeline: boolean;
};

const FILTER_KEYS = ['search', 'tags', 'stage', 'owner', 'status', 'whatsapp', 'last_message', 'replied', 'segment', 'not_replied_days', 'heat', 'no_deal', 'has_open_deal', 'overdue_tasks', 'source', 'company_id', 'sort', 'dir'] as const;

function visit(next: Partial<ContactFilters>, current: ContactFilters) {
    const merged: Record<string, unknown> = { ...current, ...next };
    const query = Object.fromEntries(
        Object.entries(merged).filter(([k, v]) => (FILTER_KEYS as readonly string[]).includes(k) && v !== null && v !== undefined && v !== '' && !(Array.isArray(v) && v.length === 0)),
    );
    router.get('/contacts', query as Record<string, string>, { preserveState: true, preserveScroll: true, replace: true });
}

function SelectFilter({ label, value, onChange, options, anyLabel }: { label: string; value?: string | null; onChange: (v: string | null) => void; options: { value: string; label: string }[]; anyLabel: string }) {
    return (
        <div className="grid gap-1">
            <Label className="text-xs text-muted-foreground">{label}</Label>
            <Select value={value ?? 'any'} onValueChange={(v) => onChange(v === 'any' ? null : v)}>
                <SelectTrigger className="h-9 w-full sm:w-40" aria-label={label}>
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="any">{anyLabel}</SelectItem>
                    {options.map((o) => (
                        <SelectItem key={o.value} value={o.value}>
                            {o.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </div>
    );
}

function SaveSegmentDialog({ open, onOpenChange, filters }: { open: boolean; onOpenChange: (o: boolean) => void; filters: ContactFilters }) {
    const { t } = useTrans();
    const form = useForm({ name: '', type: 'dynamic' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        const { segment: _s, sort: _o, dir: _d, ...rest } = filters;
        form.transform((d) => ({ ...d, filters: rest }) as typeof d);
        form.post('/contacts/segments', { preserveScroll: true, onSuccess: () => onOpenChange(false) });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="rounded-2xl sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{t('Save as segment')}</DialogTitle>
                    <DialogDescription>{t('A dynamic segment re-applies these filters every time it is used, so new matching contacts join automatically.')}</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4">
                    <div className="grid gap-2">
                        <Label htmlFor="seg-name">{t('Name')}</Label>
                        <Input id="seg-name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} required autoFocus />
                        <InputError message={form.errors.name} />
                    </div>
                    <DialogFooter>
                        <Button type="submit" variant="gradient" disabled={form.processing}>
                            {t('Save segment')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function ContactsIndex(props: Props) {
    const { contacts, filters, counts, tags, stages, members, segments, canManage, limit } = props;
    const { t, locale } = useTrans();
    const drawer = useContactDrawer();
    const tableLabels = useTableLabels();
    const [adding, setAdding] = useState(false);
    const [saving, setSaving] = useState(false);
    const [showFilters, setShowFilters] = useState(new URLSearchParams(window.location.search).has('filters') || Boolean(filters.tags?.length || filters.stage || filters.owner || filters.whatsapp || filters.last_message || filters.replied));
    const [allMatching, setAllMatching] = useState(false);
    const [q, setQ] = useState(filters.search ?? '');
    const first = useRef(true);

    useEffect(() => {
        if (first.current) {
            first.current = false;

            return;
        }

        const id = setTimeout(() => visit({ search: q || undefined }, filters), 300);

        return () => clearTimeout(id);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [q]);

    const active = Object.entries(filters).some(([k, v]) => !['sort', 'dir'].includes(k) && v !== null && v !== undefined && v !== '' && !(Array.isArray(v) && v.length === 0));
    const date = (iso: string | null) => (iso ? new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { dateStyle: 'medium' }).format(new Date(iso)) : '—');
    const bulk = (ids: number[], action: string, clear: () => void, value?: string | number | null) => {
        const { sort: _s, dir: _d, ...f } = filters;
        router.post('/contacts/bulk', allMatching ? { action, all: true, filters: f, value } : { action, ids, value }, { preserveScroll: true, onSuccess: () => { clear(); setAllMatching(false); } });
    };
    const [exporting, setExporting] = useState(false);
    const [settingField, setSettingField] = useState<{ ids: number[]; clear: () => void } | null>(null);
    const [toPipeline, setToPipeline] = useState<{ ids: number[]; clear: () => void } | null>(null);

    const columns: Column<ContactRow>[] = [
        {
            key: 'name',
            label: t('Contact'),
            header: t('Contact'),
            sortable: true,
            value: (c) => c.name ?? c.phone,
            cell: (c) => (
                <a {...drawer.link(c.id)} className="flex min-w-0 items-center gap-3 rounded-lg focus-visible:ring-2" data-test="contact-row-link" data-contact={c.id}>
                    <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-[color-mix(in_oklab,var(--tile-sky)_18%,transparent)] text-xs font-semibold text-[color-mix(in_oklab,var(--tile-sky)_80%,var(--foreground))]">
                        {initials(c.name, c.phone)}
                    </span>
                    <span className="grid min-w-0">
                        <span className="truncate font-medium">{c.name || t('Unnamed')}</span>
                        <span className="truncate text-xs text-muted-foreground tabular">{formatPhone(c.phone)}</span>
                    </span>
                </a>
            ),
        },
        {
            key: 'tags',
            label: t('Tags'),
            header: t('Tags'),
            value: (c) => c.tags.map((x) => x.name).join('; '),
            cell: (c) => (
                <div className="flex max-w-56 flex-wrap gap-1">
                    {c.tags.slice(0, 3).map((tag) => (
                        <TagPill key={tag.id} tag={tag} />
                    ))}
                    {c.tags.length > 3 && <span className="text-[11px] text-muted-foreground">+{c.tags.length - 3}</span>}
                </div>
            ),
        },
        {
            key: 'stage',
            label: t('Stage'),
            header: t('Stage'),
            value: (c) => c.stage?.name ?? '',
            cell: (c) =>
                c.stage ? (
                    <span className="inline-flex items-center gap-1.5 text-sm">
                        <StageDot color={c.stage.color} />
                        {c.stage.name}
                    </span>
                ) : (
                    <span className="text-muted-foreground">—</span>
                ),
        },
        ...(props.canPipeline
            ? [{ key: 'deals', label: t('Deals'), header: t('Deals'), value: (c: ContactRow) => c.deals?.length ?? 0, cell: (c: ContactRow) => (c.deals?.length ? <DealBadges deals={c.deals} className="max-w-64" /> : <span className="text-muted-foreground">—</span>) } as Column<ContactRow>]
            : []),
        { key: 'owner', label: t('Owner'), header: t('Owner'), value: (c) => c.owner?.name ?? '', cell: (c) => c.owner?.name ?? <span className="text-muted-foreground">—</span> },
        {
            key: 'status',
            label: t('Status'),
            header: t('Status'),
            value: (c) => (c.opted_out ? 'opted out' : 'subscribed'),
            cell: (c) => (
                <div className="flex flex-wrap gap-1">
                    {c.opted_out ? <Badge variant="destructive">{t('Opted out')}</Badge> : <Badge variant="brand">{t('Subscribed')}</Badge>}
                    {c.on_whatsapp === false && <Badge variant="outline">{t('Not on WhatsApp')}</Badge>}
                </div>
            ),
        },
        { key: 'score', label: t('Lead score'), header: t('Score'), sortable: true, value: (c) => c.score ?? 0, cell: (c) => <HeatBadge score={c.score ?? 0} heat={(c.score ?? 0) >= props.scoreRules.hot ? 'hot' : (c.score ?? 0) >= props.scoreRules.warm ? 'warm' : 'cold'} /> },
        { key: 'last_message_at', label: t('Last message'), header: t('Last message'), sortable: true, value: (c) => c.last_message_at ?? '', cell: (c) => <span className="text-sm text-muted-foreground">{relativeTime(c.last_message_at, locale) ?? '—'}</span> },
        { key: 'created_at', label: t('Added'), header: t('Added'), sortable: true, value: (c) => c.created_at ?? '', cell: (c) => <span className="text-sm whitespace-nowrap text-muted-foreground">{date(c.created_at)}</span> },
    ];

    return (
        <>
            <Head title={t('Contacts')} />
            <PageBody>
                <PageHeader
                    icon={Users}
                    tone="sky"
                    title={t('Contacts')}
                    description={t('Everyone you talk to on WhatsApp, with tags, stages, notes and opt-out status.')}
                    stats={[
                        { label: t('Contacts'), value: counts.all, hint: limit !== null ? t('plan allows :limit', { limit }) : undefined },
                        { label: t('Subscribed'), value: counts.subscribed },
                        { label: t('Opted out'), value: counts.opted_out },
                        { label: t('Showing'), value: contacts.total },
                    ]}
                    actions={
                        <>
                            {canManage && (
                                <>
                                    <Button variant="outline" asChild>
                                        <Link href="/contacts/import">
                                            <Upload />
                                            {t('Import')}
                                        </Link>
                                    </Button>
                                    <Button variant="outline" onClick={() => setExporting(true)}>
                                        <Download />
                                        {t('Export')}
                                    </Button>
                                </>
                            )}
                            <Button variant="gradient" onClick={() => setAdding(true)}>
                                <Plus />
                                {t('Add contact')}
                            </Button>
                        </>
                    }
                />
                <ContactsNav canManage={canManage} />
                <div className="grid gap-3">
                    <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                        <div className="flex flex-1 gap-2">
                            <div className="relative w-full sm:w-80">
                                <Search className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
                                <Input type="search" value={q} onChange={(e) => setQ(e.target.value)} placeholder={t('Search name, phone, email or company')} className="pl-8" aria-label={t('Search contacts')} />
                            </div>
                            <Button variant={showFilters ? 'secondary' : 'outline'} onClick={() => setShowFilters((v) => !v)} aria-expanded={showFilters}>
                                <Filter />
                                <span className="hidden sm:inline">{t('Filters')}</span>
                            </Button>
                        </div>
                        <FilterChips
                            label={t('Filter by status')}
                            value={filters.status ?? null}
                            onChange={(status) => visit({ status: status ?? undefined }, filters)}
                            chips={[
                                { value: null, label: t('All'), count: counts.all },
                                { value: 'subscribed', label: t('Subscribed'), count: counts.subscribed },
                                { value: 'opted_out', label: t('Opted out'), count: counts.opted_out },
                            ]}
                        />
                    </div>
                    <div className="flex flex-wrap items-center gap-1.5" role="group" aria-label={t('Smart filters')}>
                        {(
                            [
                                ['heat', 'hot', t('🔥 Hot leads')],
                                ['heat', 'warm', t('Warm leads')],
                                ['not_replied_days', '7', t('No reply in 7 days')],
                                ['not_replied_days', '30', t('No reply in 30 days')],
                                ['no_deal', '1', t('No deal')],
                                ['has_open_deal', '1', t('Open deal')],
                                ['overdue_tasks', '1', t('Overdue tasks')],
                                ['status', 'opted_out', t('Opted out')],
                            ] as const
                        ).map(([key, value, label]) => {
                            const on = String(filters[key as keyof ContactFilters] ?? '') === value;

                            return (
                                <button key={key + value} type="button" aria-pressed={on} aria-current={on ? 'page' : undefined} onClick={() => visit({ [key]: on ? undefined : value }, filters)} className="nav-item rounded-full border px-3 py-1 text-xs text-muted-foreground">
                                    {label}
                                </button>
                            );
                        })}
                        <Select value={filters.source ?? 'any'} onValueChange={(v) => visit({ source: v === 'any' ? undefined : v }, filters)}>
                            <SelectTrigger className="h-7 w-40 text-xs" aria-label={t('Source')}>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="any">{t('Any source')}</SelectItem>
                                {props.sources.map((src) => (
                                    <SelectItem key={src} value={src}>
                                        {t(SOURCE_LABELS[src] ?? src)}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        {props.companies.length > 0 && (
                            <Select value={filters.company_id ?? 'any'} onValueChange={(v) => visit({ company_id: v === 'any' ? undefined : v }, filters)}>
                                <SelectTrigger className="h-7 w-40 text-xs" aria-label={t('Company')}>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="any">{t('Any company')}</SelectItem>
                                    {props.companies.map((c) => (
                                        <SelectItem key={c.id} value={String(c.id)}>
                                            {c.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        )}
                        <div className="ml-auto">
                            <SavedViews page="contacts" views={props.savedViews} filters={Object.fromEntries(Object.entries(filters).filter(([k]) => !['sort', 'dir'].includes(k)))} onApply={(v) => router.get('/contacts', v as Record<string, string>)} />
                        </div>
                    </div>
                    {showFilters && (
                        <div className="grid grid-cols-2 gap-3 rounded-2xl border bg-card/60 p-4 backdrop-blur-sm sm:flex sm:flex-wrap sm:items-end">
                            <SelectFilter label={t('Tag')} anyLabel={t('Any')} value={filters.tags?.[0] ?? null} onChange={(v) => visit({ tags: v ? [v] : [] }, filters)} options={tags.map((x) => ({ value: String(x.id), label: x.name }))} />
                            <SelectFilter label={t('Stage')} anyLabel={t('Any')} value={filters.stage} onChange={(v) => visit({ stage: v ?? undefined }, filters)} options={[{ value: 'none', label: t('No stage') }, ...stages.map((s) => ({ value: String(s.id), label: s.name }))]} />
                            <SelectFilter label={t('Owner')} anyLabel={t('Anyone')} value={filters.owner} onChange={(v) => visit({ owner: v ?? undefined }, filters)} options={[{ value: 'none', label: t('Unassigned') }, ...members.map((m) => ({ value: String(m.id), label: m.name }))]} />
                            <SelectFilter label={t('WhatsApp')} anyLabel={t('Any')} value={filters.whatsapp} onChange={(v) => visit({ whatsapp: v ?? undefined }, filters)} options={[{ value: 'yes', label: t('On WhatsApp') }, { value: 'no', label: t('Not on WhatsApp') }, { value: 'unknown', label: t('Not checked') }]} />
                            <SelectFilter
                                label={t('Last message')}
                                anyLabel={t('Any time')}
                                value={filters.last_message}
                                onChange={(v) => visit({ last_message: v ?? undefined }, filters)}
                                options={[
                                    { value: 'within:7', label: t('In the last 7 days') },
                                    { value: 'within:30', label: t('In the last 30 days') },
                                    { value: 'older:30', label: t('Over 30 days ago') },
                                    { value: 'older:90', label: t('Over 90 days ago') },
                                    { value: 'never', label: t('Never') },
                                ]}
                            />
                            <SelectFilter label={t('Replied')} anyLabel={t('Any')} value={filters.replied} onChange={(v) => visit({ replied: v ?? undefined }, filters)} options={[{ value: 'yes', label: t('Has replied') }, { value: 'no', label: t('Never replied') }]} />
                            <SelectFilter label={t('Segment')} anyLabel={t('All contacts')} value={filters.segment ? String(filters.segment) : null} onChange={(v) => visit({ segment: v ? Number(v) : null }, filters)} options={segments.map((s) => ({ value: String(s.id), label: s.name }))} />
                            <div className="col-span-2 flex gap-2 sm:ml-auto">
                                {active && (
                                    <Button variant="ghost" size="sm" onClick={() => router.get('/contacts')}>
                                        <X className="size-3.5" />
                                        {t('Clear')}
                                    </Button>
                                )}
                                {canManage && active && (
                                    <Button variant="outline" size="sm" onClick={() => setSaving(true)}>
                                        <ListPlus className="size-3.5" />
                                        {t('Save as segment')}
                                    </Button>
                                )}
                            </div>
                        </div>
                    )}
                </div>
                <DataTable
                    id="contacts"
                    exportName="contacts"
                    labels={tableLabels.labels}
                    toolbar={false}
                    label={t('Contacts')}
                    rows={contacts.data}
                    columns={columns}
                    onRowOpen={(c) => drawer.open(c.id)}
                    selectable
                    selectLabel={tableLabels.selectLabel}
                    selectAllLabel={tableLabels.selectAllLabel}
                    selectedLabel={(n) => (allMatching ? t('All :count matching contacts', { count: contacts.total }) : t(':count selected', { count: n }))}
                    sort={filters.sort ? { key: filters.sort, dir: filters.dir ?? 'desc' } : null}
                    onSort={(s) => visit({ sort: s.key, dir: s.dir }, filters)}
                    empty={
                        active ? (
                            <EmptyState icon={Search} title={t('No contacts match these filters')} action={<Button variant="outline" onClick={() => router.get('/contacts')}>{t('Clear filters')}</Button>} />
                        ) : (
                            <EmptyState
                                illustration="contacts"
                                title={t('No contacts yet')}
                                description={t('Add contacts one by one, import a CSV or Excel file, or they appear automatically when someone messages your number.')}
                                action={
                                    <div className="flex gap-2">
                                        {canManage && (
                                            <Button variant="outline" asChild>
                                                <Link href="/contacts/import">{t('Import')}</Link>
                                            </Button>
                                        )}
                                        <Button variant="gradient" onClick={() => setAdding(true)}>
                                            {t('Add contact')}
                                        </Button>
                                    </div>
                                }
                            />
                        )
                    }
                    bulkActions={(ids, clear) => (
                        <>
                            {contacts.total > contacts.data.length && ids.length === contacts.data.length && (
                                <Button size="sm" variant={allMatching ? 'secondary' : 'ghost'} onClick={() => setAllMatching((v) => !v)}>
                                    {allMatching ? t('Only this page') : t('Select all :count', { count: contacts.total })}
                                </Button>
                            )}
                            {props.canPipeline && (
                                <Button size="sm" variant="outline" onClick={() => setToPipeline({ ids, clear })} data-test="bulk-add-to-pipeline" title={allMatching ? t('Adds the contacts on this page') : undefined}>
                                    <Plus className="size-3.5" />
                                    {t('Add to pipeline…')}
                                </Button>
                            )}
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button size="sm" variant="outline">
                                        <TagIcon className="size-3.5" />
                                        {t('Tag')}
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent>
                                    {tags.length === 0 && <p className="px-2 py-1.5 text-xs text-muted-foreground">{t('Create tags under Fields & tags.')}</p>}
                                    {tags.map((tag) => (
                                        <DropdownMenuItem key={tag.id} onSelect={() => bulk(ids, 'tag', clear, tag.id)}>
                                            <TagPill tag={tag} />
                                        </DropdownMenuItem>
                                    ))}
                                    {tags.length > 0 && <DropdownMenuLabel className="text-xs text-muted-foreground">{t('Remove tag')}</DropdownMenuLabel>}
                                    {tags.map((tag) => (
                                        <DropdownMenuItem key={`u${tag.id}`} onSelect={() => bulk(ids, 'untag', clear, tag.id)} className="text-muted-foreground">
                                            − {tag.name}
                                        </DropdownMenuItem>
                                    ))}
                                </DropdownMenuContent>
                            </DropdownMenu>
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button size="sm" variant="outline">
                                        {t('Stage')}
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent>
                                    {stages.map((s) => (
                                        <DropdownMenuItem key={s.id} onSelect={() => bulk(ids, 'stage', clear, s.id)}>
                                            <StageDot color={s.color} />
                                            {s.name}
                                        </DropdownMenuItem>
                                    ))}
                                    <DropdownMenuItem onSelect={() => bulk(ids, 'stage', clear, 'none')}>{t('No stage')}</DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button size="sm" variant="outline">
                                        <UserRound className="size-3.5" />
                                        {t('Owner')}
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent>
                                    {members.map((m) => (
                                        <DropdownMenuItem key={m.id} onSelect={() => bulk(ids, 'owner', clear, m.id)}>
                                            {m.name}
                                        </DropdownMenuItem>
                                    ))}
                                    <DropdownMenuItem onSelect={() => bulk(ids, 'owner', clear, 'none')}>{t('Unassigned')}</DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button size="sm" variant="outline">
                                        {t('More')}
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    {segments
                                        .filter((s) => s.type === 'static')
                                        .map((s) => (
                                            <DropdownMenuItem key={s.id} onSelect={() => bulk(ids, 'segment', clear, s.id)}>
                                                <ListPlus className="mr-2" />
                                                {t('Add to :name', { name: s.name })}
                                            </DropdownMenuItem>
                                        ))}
                                    <DropdownMenuItem onSelect={() => setSettingField({ ids, clear })}>
                                        <PencilLine className="mr-2" />
                                        {t('Edit a field…')}
                                    </DropdownMenuItem>
                                    <DropdownMenuItem onSelect={() => bulk(ids, 'check_whatsapp', clear)}>
                                        <ShieldCheck className="mr-2" />
                                        {t('Check WhatsApp')}
                                    </DropdownMenuItem>
                                    <DropdownMenuItem onSelect={() => bulk(ids, 'opt_in', clear)}>
                                        <Bell className="mr-2" />
                                        {t('Mark opted in')}
                                    </DropdownMenuItem>
                                    <DropdownMenuItem onSelect={() => bulk(ids, 'opt_out', clear)}>
                                        <BellOff className="mr-2" />
                                        {t('Opt out')}
                                    </DropdownMenuItem>
                                    {canManage && (
                                        <DropdownMenuItem
                                            className="text-destructive-foreground"
                                            onSelect={() => confirm(t('Delete :count contacts?', { count: allMatching ? contacts.total : ids.length })) && bulk(ids, 'delete', clear)}
                                        >
                                            <Trash2 className="mr-2" />
                                            {t('Delete')}
                                        </DropdownMenuItem>
                                    )}
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </>
                    )}
                />
                <Pagination page={contacts} />
            </PageBody>
            <ContactFormDialog open={adding} onOpenChange={setAdding} lookups={props} />
            <SaveSegmentDialog open={saving} onOpenChange={setSaving} filters={filters} />
            <AddToPipelineDialog ids={toPipeline?.ids ?? []} open={!!toPipeline} onClose={() => setToPipeline(null)} onDone={() => { toPipeline?.clear(); setToPipeline(null); }} />
            {exporting && <ExportDialog columns={props.exportColumns} fields={props.fields} onClose={() => setExporting(false)} />}
            {settingField && (
                <BulkFieldDialog
                    count={allMatching ? contacts.total : settingField.ids.length}
                    fields={props.fields}
                    companies={props.companies}
                    sources={props.sources}
                    onClose={() => setSettingField(null)}
                    onApply={(field, value) => {
                        const { sort: _s, dir: _d, ...f } = filters;
                        router.post('/contacts/bulk', allMatching ? { action: 'set_field', all: true, filters: f, field, value } : { action: 'set_field', ids: settingField.ids, field, value }, {
                            preserveScroll: true,
                            onSuccess: () => {
                                settingField.clear();
                                setAllMatching(false);
                                setSettingField(null);
                            },
                        });
                    }}
                />
            )}
        </>
    );
}

/** Export with a column picker, as CSV or Excel (current filters apply). */
function ExportDialog({ columns, fields, onClose }: { columns: string[]; fields: ContactLookups['fields']; onClose: () => void }) {
    const { t } = useTrans();
    const all = [...columns, ...fields.map((f) => `custom.${f.key}`)];
    const [picked, setPicked] = useState<string[]>(all);
    const [format, setFormat] = useState<'csv' | 'xlsx'>('xlsx');
    const label = (c: string) => (c.startsWith('custom.') ? (fields.find((f) => `custom.${f.key}` === c)?.label ?? c) : t(`col.${c}`));
    const href = () => {
        const q = new URLSearchParams(window.location.search);
        q.delete('columns[]');
        picked.forEach((c) => q.append('columns[]', c));
        q.set('format', format);

        return `/contacts/export?${q.toString()}`;
    };

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto rounded-2xl sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{t('Export contacts')}</DialogTitle>
                    <DialogDescription>{t('Exports the contacts matching the current filters.')}</DialogDescription>
                </DialogHeader>
                <div className="flex gap-2">
                    {(['xlsx', 'csv'] as const).map((f) => (
                        <button key={f} type="button" aria-pressed={format === f} aria-current={format === f ? 'page' : undefined} onClick={() => setFormat(f)} className="nav-item rounded-lg border px-3 py-1.5 text-sm">
                            {f === 'xlsx' ? t('Excel (.xlsx)') : 'CSV'}
                        </button>
                    ))}
                </div>
                <div className="flex gap-2 text-xs">
                    <button type="button" className="text-brand underline" onClick={() => setPicked(all)}>{t('Select all')}</button>
                    <button type="button" className="text-brand underline" onClick={() => setPicked(['phone', 'name'])}>{t('Only phone and name')}</button>
                </div>
                <div className="grid grid-cols-2 gap-2">
                    {all.map((c) => (
                        <label key={c} className="flex items-center gap-2 text-sm">
                            <Checkbox checked={picked.includes(c)} onCheckedChange={(on) => setPicked((p) => (on ? [...p, c] : p.filter((x) => x !== c)))} />
                            <span className="truncate">{label(c)}</span>
                        </label>
                    ))}
                </div>
                <DialogFooter>
                    <Button variant="gradient" disabled={picked.length === 0} asChild>
                        <a href={href()} onClick={() => setTimeout(onClose, 300)}>
                            <Download className="size-4" />
                            {t('Download')}
                        </a>
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

/** Bulk edit one field for the selected contacts. */
function BulkFieldDialog({ count, fields, companies, sources, onClose, onApply }: { count: number; fields: ContactLookups['fields']; companies: { id: number; name: string }[]; sources: string[]; onClose: () => void; onApply: (field: string, value: string | null) => void }) {
    const { t } = useTrans();
    const [field, setField] = useState('company');
    const [value, setValue] = useState('');
    const custom = field.startsWith('custom.') ? fields.find((f) => `custom.${f.key}` === field) : null;

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="rounded-2xl sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{t('Edit a field')}</DialogTitle>
                    <DialogDescription>{t('Sets the same value for :n contacts. Leave empty to clear it.', { n: count })}</DialogDescription>
                </DialogHeader>
                <Select value={field} onValueChange={(v) => { setField(v); setValue(''); }}>
                    <SelectTrigger aria-label={t('Field')}>
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="company">{t('Company (text)')}</SelectItem>
                        {companies.length > 0 && <SelectItem value="company_id">{t('Company (linked)')}</SelectItem>}
                        <SelectItem value="source">{t('Lead source')}</SelectItem>
                        {fields.map((f) => (
                            <SelectItem key={f.key} value={`custom.${f.key}`}>
                                {f.label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                {field === 'company_id' ? (
                    <Select value={value} onValueChange={setValue}>
                        <SelectTrigger aria-label={t('Company')}><SelectValue placeholder={t('Choose company')} /></SelectTrigger>
                        <SelectContent>{companies.map((c) => <SelectItem key={c.id} value={String(c.id)}>{c.name}</SelectItem>)}</SelectContent>
                    </Select>
                ) : field === 'source' ? (
                    <Select value={value} onValueChange={setValue}>
                        <SelectTrigger aria-label={t('Lead source')}><SelectValue placeholder={t('Choose source')} /></SelectTrigger>
                        <SelectContent>{sources.map((src) => <SelectItem key={src} value={src}>{t(SOURCE_LABELS[src] ?? src)}</SelectItem>)}</SelectContent>
                    </Select>
                ) : custom?.type === 'dropdown' ? (
                    <Select value={value} onValueChange={setValue}>
                        <SelectTrigger aria-label={custom.label}><SelectValue placeholder={t('Choose')} /></SelectTrigger>
                        <SelectContent>{(custom.options ?? []).map((o) => <SelectItem key={o} value={o}>{o}</SelectItem>)}</SelectContent>
                    </Select>
                ) : custom?.type === 'checkbox' ? (
                    <label className="flex items-center gap-2 text-sm"><Checkbox checked={value === '1'} onCheckedChange={(c) => setValue(c ? '1' : '0')} />{custom.label}</label>
                ) : (
                    <Input type={custom?.type === 'number' ? 'number' : custom?.type === 'date' ? 'date' : 'text'} value={value} onChange={(e) => setValue(e.target.value)} aria-label={t('Value')} />
                )}
                <DialogFooter>
                    <Button variant="gradient" onClick={() => onApply(field, value === '' ? null : value)}>{t('Apply to :n contacts', { n: count })}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

ContactsIndex.layout = { breadcrumbs: [{ title: 'Contacts', href: '/contacts' }] };

export default withContactDrawer(ContactsIndex, (props, target) => (target.kind === 'contact' && props.contacts.data.some((c) => c.id === target.id) ? props.contacts.data.map((c) => ({ kind: 'contact' as const, id: c.id })) : []));
