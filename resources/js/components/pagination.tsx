import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/hooks/use-trans';
import type { Paginated } from '@/types';

export function Pagination<T>({ page }: { page: Paginated<T> }) {
    const { t } = useTrans();

    if (page.last_page <= 1) {
        return page.total > 0 ? (
            <p className="text-xs text-muted-foreground">{t(':count results', { count: page.total })}</p>
        ) : null;
    }

    const prev = page.links[0]?.url;
    const next = page.links[page.links.length - 1]?.url;

    return (
        <div className="flex items-center justify-between gap-2">
            <p className="text-xs text-muted-foreground">
                {t(':from–:to of :total', { from: page.from ?? 0, to: page.to ?? 0, total: page.total })}
            </p>
            <div className="flex gap-1">
                <Button variant="outline" size="icon" className="size-8" disabled={!prev} asChild={!!prev} aria-label={t('Previous')}>
                    {prev ? (
                        <Link href={prev} preserveScroll>
                            <ChevronLeft className="size-4" />
                        </Link>
                    ) : (
                        <ChevronLeft className="size-4" />
                    )}
                </Button>
                <Button variant="outline" size="icon" className="size-8" disabled={!next} asChild={!!next} aria-label={t('Next')}>
                    {next ? (
                        <Link href={next} preserveScroll>
                            <ChevronRight className="size-4" />
                        </Link>
                    ) : (
                        <ChevronRight className="size-4" />
                    )}
                </Button>
            </div>
        </div>
    );
}
