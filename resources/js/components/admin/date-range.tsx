import { router, usePage } from '@inertiajs/react';
import { CalendarRange } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/hooks/use-trans';

const iso = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

/** One date range for a whole admin page: presets + custom from/to, kept in the URL (?from=&to=). */
export function DateRange({ from, to, only }: { from: string; to: string; only?: string[] }) {
    const { t } = useTrans();
    const { url } = usePage();
    const go = (f: string, tt: string) => {
        const params = Object.fromEntries(new URLSearchParams(url.split('?')[1] ?? ''));
        router.get(url.split('?')[0], { ...params, from: f, to: tt }, { preserveState: true, preserveScroll: true, replace: true, only });
    };
    const today = new Date();
    const back = (days: number) => iso(new Date(today.getFullYear(), today.getMonth(), today.getDate() - days + 1));
    const presets: [string, string, string][] = [
        [t('Last 7 days'), back(7), iso(today)],
        [t('Last 30 days'), back(30), iso(today)],
        [t('Last 90 days'), back(90), iso(today)],
        [t('This month'), iso(new Date(today.getFullYear(), today.getMonth(), 1)), iso(today)],
        [t('Last month'), iso(new Date(today.getFullYear(), today.getMonth() - 1, 1)), iso(new Date(today.getFullYear(), today.getMonth(), 0))],
        [t('Last 12 months'), iso(new Date(today.getFullYear() - 1, today.getMonth(), today.getDate() + 1)), iso(today)],
    ];

    return (
        <div className="flex flex-wrap items-center gap-1.5" data-test="date-range">
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button variant="outline" size="sm"><CalendarRange className="size-3.5" />{t('Range')}</Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                    {presets.map(([label, f, tt]) => <DropdownMenuItem key={label} onSelect={() => go(f, tt)}>{label}</DropdownMenuItem>)}
                </DropdownMenuContent>
            </DropdownMenu>
            <Input type="date" value={from} max={to} onChange={(e) => e.target.value && go(e.target.value, to)} className="h-8 w-36 text-xs" aria-label={t('From')} />
            <span className="text-xs text-muted-foreground">–</span>
            <Input type="date" value={to} min={from} max={iso(today)} onChange={(e) => e.target.value && go(from, e.target.value)} className="h-8 w-36 text-xs" aria-label={t('To')} />
        </div>
    );
}
