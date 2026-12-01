import { router } from '@inertiajs/react';
import { SearchInput } from '@/components/search-input';
import { FilterChips } from '@/components/ui/filter-chips';
import { useTrans } from '@/hooks/use-trans';

/** Search box + status chips that reload the current list with query params. */
export function ListToolbar({
    path,
    filters,
    counts,
    chips,
    searchPlaceholder,
}: {
    path: string;
    filters: { search: string; status?: string | null };
    counts: Record<string, number>;
    chips: { value: string | null; label: string; countKey: string }[];
    searchPlaceholder: string;
}) {
    const { t } = useTrans();

    return (
        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <SearchInput value={filters.search} placeholder={searchPlaceholder} />
            <FilterChips
                label={t('Filter by status')}
                value={filters.status ?? null}
                onChange={(status) =>
                    router.get(path, { ...(filters.search ? { search: filters.search } : {}), ...(status ? { status } : {}) }, { preserveState: true, preserveScroll: true, replace: true })
                }
                chips={chips.map((c) => ({ value: c.value, label: t(c.label), count: counts[c.countKey] }))}
            />
        </div>
    );
}
