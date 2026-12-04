import { useContactDrawer } from '@/components/contacts/contact-drawer';
import { money } from '@/components/crm/types';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';
import type { DealBadge } from '@/types/contacts';

/**
 * Open deals on a contact card: "pipeline · stage · ₹value" for the newest, then "+N". A click opens that deal in the
 * drawer (Ctrl/Cmd-click: the deal page). The "+N" lists the others in its tooltip.
 */
export function DealBadges({ deals, className }: { deals: DealBadge[]; className?: string }) {
    const { t } = useTrans();
    const drawer = useContactDrawer();
    if (deals.length === 0) return null;
    const [first, ...rest] = deals;

    return (
        <span className={cn('flex min-w-0 items-center gap-1', className)} data-test="deal-badges">
            <a
                {...drawer.link({ kind: 'deal', id: first.id })}
                draggable={false}
                className="inline-flex min-w-0 items-center gap-1 rounded-full border bg-background/60 px-2 py-0.5 text-[11px] hover:bg-accent"
                title={`${first.title} · ${first.pipeline} · ${first.stage} · ${money(first.value, first.currency)}`}
                data-test="deal-badge"
                data-deal={first.id}
            >
                <span className="size-1.5 shrink-0 rounded-full" style={{ background: first.color }} />
                <span className="truncate">
                    {first.pipeline} · {first.stage}
                </span>
                <span className="shrink-0 font-medium tabular">· {money(first.value, first.currency, true)}</span>
            </a>
            {rest.length > 0 && (
                <span className="shrink-0 rounded-full bg-muted px-1.5 text-[11px] text-muted-foreground tabular" title={rest.map((d) => `${d.pipeline} · ${d.stage} · ${money(d.value, d.currency)}`).join('\n')} aria-label={t(':n more deals', { n: rest.length })}>
                    +{rest.length}
                </span>
            )}
        </span>
    );
}
