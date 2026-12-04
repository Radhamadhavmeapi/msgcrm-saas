import { AlarmClock, CalendarRange, Clock3, MessageCircleMore, X } from 'lucide-react';
import type { ReactNode } from 'react';
import { SearchInput } from '@/components/search-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { Select, SelectContent, SelectGroup, SelectItem, SelectLabel, SelectSeparator, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

type Opt = { value: string; label: string };
type Pick = { value?: string; onChange: (v: string | undefined) => void };

/**
 * Filter bar shared by the Contact stages and Deals boards: search (name, phone, business, deal title), owner, tag,
 * source (deal / contact source, plus "ad name / organic / partner" for marketing leads), pipeline, created date
 * range, and quick toggles (unread chat, overdue task, no activity in 7 days). The boards save filters per user on
 * the server; "Clear" resets them.
 */
export function BoardFilters({
    search,
    owner,
    members,
    tag,
    tags,
    source,
    sources,
    leadSources = [],
    pipeline,
    pipelines,
    dates,
    toggles,
    onClear,
    active,
    extra,
}: {
    search: { value: string; onSearch: (q: string) => void; placeholder: string };
    owner: Pick;
    members: { id: number; name: string }[];
    tag?: Pick;
    tags: { id: number; name: string }[];
    source?: Pick & { lead?: string; onLead?: (v: string | undefined) => void };
    sources: Opt[];
    leadSources?: Opt[];
    pipeline?: Pick;
    pipelines?: { id: number; name: string }[];
    dates: { from?: string; to?: string; onChange: (from?: string, to?: string) => void };
    toggles: { key: string; label: string; on: boolean; onChange: (on: boolean) => void }[];
    onClear: () => void;
    active: boolean;
    extra?: ReactNode;
}) {
    const { t } = useTrans();
    const icons: Record<string, typeof AlarmClock> = { unread: MessageCircleMore, overdue: AlarmClock, stale: Clock3 };
    const sourceValue = source?.lead ? `lead:${source.lead}` : source?.value ? `src:${source.value}` : 'all';

    return (
        <div className="grid gap-2" data-test="board-filters">
            <div className="flex flex-wrap items-center gap-2">
                <SearchInput value={search.value} onSearch={search.onSearch} placeholder={search.placeholder} className="w-full sm:w-64" />
                <Select value={owner.value ?? 'all'} onValueChange={(v) => owner.onChange(v === 'all' ? undefined : v)}>
                    <SelectTrigger className="h-9 w-36" aria-label={t('Owner')} data-test="filter-owner">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">{t('All owners')}</SelectItem>
                        <SelectItem value="me">{t('Mine')}</SelectItem>
                        <SelectItem value="none">{t('No owner')}</SelectItem>
                        {members.map((m) => (
                            <SelectItem key={m.id} value={String(m.id)}>
                                {m.name}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                {tag && tags.length > 0 && (
                    <Select value={tag.value ?? 'all'} onValueChange={(v) => tag.onChange(v === 'all' ? undefined : v)}>
                        <SelectTrigger className="h-9 w-32" aria-label={t('Tag')}>
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">{t('All tags')}</SelectItem>
                            {tags.map((tg) => (
                                <SelectItem key={tg.id} value={String(tg.id)}>
                                    {tg.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                )}
                {source && (
                    <Select
                        value={sourceValue}
                        onValueChange={(v) => {
                            if (v === 'all') {
                                source.onChange(undefined);
                                source.onLead?.(undefined);
                            } else if (v.startsWith('lead:')) source.onLead?.(v.slice(5));
                            else source.onChange(v.slice(4));
                        }}
                    >
                        <SelectTrigger className="h-9 w-40" aria-label={t('Source')} data-test="filter-source">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">{t('All sources')}</SelectItem>
                            {leadSources.length > 0 && (
                                <>
                                    <SelectGroup>
                                        <SelectLabel className="text-xs">{t('Marketing leads')}</SelectLabel>
                                        {leadSources.map((s) => (
                                            <SelectItem key={s.value} value={`lead:${s.value}`}>
                                                {t(s.label)}
                                            </SelectItem>
                                        ))}
                                    </SelectGroup>
                                    <SelectSeparator />
                                </>
                            )}
                            {sources.map((s) => (
                                <SelectItem key={s.value} value={`src:${s.value}`}>
                                    {t(s.label)}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                )}
                {pipeline && pipelines && pipelines.length > 0 && (
                    <Select value={pipeline.value ?? 'all'} onValueChange={(v) => pipeline.onChange(v === 'all' ? undefined : v)}>
                        <SelectTrigger className="h-9 w-40" aria-label={t('In pipeline')} data-test="filter-pipeline">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">{t('Any pipeline')}</SelectItem>
                            {pipelines.map((p) => (
                                <SelectItem key={p.id} value={String(p.id)}>
                                    {t('In :name', { name: p.name })}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                )}
                <Popover>
                    <PopoverTrigger asChild>
                        <Button variant="outline" size="sm" className={cn('h-9', (dates.from || dates.to) && 'border-[color-mix(in_oklab,var(--primary)_50%,transparent)]')} data-test="filter-dates">
                            <CalendarRange className="size-4" />
                            {dates.from || dates.to ? `${dates.from ?? '…'} → ${dates.to ?? '…'}` : t('Created')}
                        </Button>
                    </PopoverTrigger>
                    <PopoverContent align="start" className="grid w-64 gap-2">
                        <label className="grid gap-1 text-xs">
                            {t('From')}
                            <Input type="date" defaultValue={dates.from ?? ''} onChange={(e) => dates.onChange(e.target.value || undefined, dates.to)} />
                        </label>
                        <label className="grid gap-1 text-xs">
                            {t('To')}
                            <Input type="date" defaultValue={dates.to ?? ''} onChange={(e) => dates.onChange(dates.from, e.target.value || undefined)} />
                        </label>
                        {(dates.from || dates.to) && (
                            <Button size="sm" variant="ghost" onClick={() => dates.onChange(undefined, undefined)}>
                                {t('Any date')}
                            </Button>
                        )}
                    </PopoverContent>
                </Popover>
                {extra}
            </div>
            <div className="flex flex-wrap items-center gap-1.5">
                {toggles.map((x) => {
                    const Icon = icons[x.key] ?? Clock3;

                    return (
                        <button
                            key={x.key}
                            type="button"
                            aria-pressed={x.on}
                            onClick={() => x.onChange(!x.on)}
                            data-test={`filter-${x.key}`}
                            className={cn('inline-flex h-7 items-center gap-1 rounded-full border px-2.5 text-xs text-muted-foreground transition-colors hover:bg-accent', x.on && 'border-[color-mix(in_oklab,var(--primary)_55%,transparent)] bg-[color-mix(in_oklab,var(--primary)_10%,transparent)] font-medium text-foreground')}
                        >
                            <Icon className="size-3.5" />
                            {x.label}
                        </button>
                    );
                })}
                {active && (
                    <button type="button" onClick={onClear} className="inline-flex h-7 items-center gap-1 rounded-full px-2 text-xs text-muted-foreground hover:text-foreground" data-test="filter-clear">
                        <X className="size-3.5" />
                        {t('Clear filters')}
                    </button>
                )}
            </div>
        </div>
    );
}
