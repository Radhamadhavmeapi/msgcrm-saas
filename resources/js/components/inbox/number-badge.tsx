import { formatPhone } from '@/lib/phone';
import { cn } from '@/lib/utils';

export type NumberBadgeData = { id: number; nickname: string; last4: string; color: string; phone: string | null };

/** The 8 preset number colours (wa_numbers.color keys), readable in light and dark. */
export const NUMBER_COLORS: Record<string, string> = {
    emerald: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200',
    sky: 'bg-sky-100 text-sky-800 dark:bg-sky-900/50 dark:text-sky-200',
    violet: 'bg-violet-100 text-violet-800 dark:bg-violet-900/50 dark:text-violet-200',
    amber: 'bg-amber-100 text-amber-900 dark:bg-amber-900/50 dark:text-amber-200',
    rose: 'bg-rose-100 text-rose-800 dark:bg-rose-900/50 dark:text-rose-200',
    teal: 'bg-teal-100 text-teal-800 dark:bg-teal-900/50 dark:text-teal-200',
    orange: 'bg-orange-100 text-orange-800 dark:bg-orange-900/50 dark:text-orange-200',
    indigo: 'bg-indigo-100 text-indigo-800 dark:bg-indigo-900/50 dark:text-indigo-200',
};

export const NUMBER_DOT: Record<string, string> = {
    emerald: 'bg-emerald-500', sky: 'bg-sky-500', violet: 'bg-violet-500', amber: 'bg-amber-500',
    rose: 'bg-rose-500', teal: 'bg-teal-500', orange: 'bg-orange-500', indigo: 'bg-indigo-500',
};

/** "Sales ·5202" */
export function numberTag(n: NumberBadgeData): string {
    return n.last4 ? `${n.nickname} ·${n.last4}` : n.nickname;
}

/** Small coloured chip naming a WhatsApp number: "Sales ·5202", or "via Sales (+91 …)" with `via`. */
export function NumberBadge({ n, via, className }: { n: NumberBadgeData | null | undefined; via?: string; className?: string }) {
    if (!n) return null;

    return (
        <span className={cn('inline-flex max-w-full shrink-0 items-center truncate rounded-full px-1.5 py-px text-[10.5px] leading-4 font-medium', NUMBER_COLORS[n.color] ?? NUMBER_COLORS.emerald, className)} data-test="number-badge">
            {via !== undefined ? `${via} ${n.nickname}${n.phone ? ` (${formatPhone(n.phone)})` : ''}` : numberTag(n)}
        </span>
    );
}
