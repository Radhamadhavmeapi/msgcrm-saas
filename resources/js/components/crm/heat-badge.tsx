import { Flame, Snowflake, Thermometer } from 'lucide-react';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

/** Lead score with a hot / warm / cold badge (thresholds from CRM settings; defaults 60 / 30). */
export function HeatBadge({ score, heat, className }: { score: number; heat?: 'hot' | 'warm' | 'cold'; className?: string }) {
    const { t } = useTrans();
    const h = heat ?? (score >= 60 ? 'hot' : score >= 30 ? 'warm' : 'cold');
    const Icon = h === 'hot' ? Flame : h === 'warm' ? Thermometer : Snowflake;
    const tone = h === 'hot' ? 'text-[var(--tile-rose)] bg-[color-mix(in_oklab,var(--tile-rose)_14%,transparent)]' : h === 'warm' ? 'text-[var(--tile-amber)] bg-[color-mix(in_oklab,var(--tile-amber)_16%,transparent)]' : 'text-[var(--tile-sky)] bg-[color-mix(in_oklab,var(--tile-sky)_14%,transparent)]';

    return (
        <span className={cn('inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-semibold', tone, className)} title={t('Lead score :n / 100', { n: score })}>
            <Icon className="size-3" />
            {h === 'hot' ? t('Hot') : h === 'warm' ? t('Warm') : t('Cold')} · {score}
        </span>
    );
}
