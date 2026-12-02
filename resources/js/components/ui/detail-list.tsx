import type { ReactNode } from 'react';
import { useRef, useState } from 'react';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';

export type DetailItem = {
    label: ReactNode;
    value: ReactNode;
    /** Full text for the tooltip when the value is cut off (defaults to the value when it is a string). */
    full?: string;
    /** Let long values wrap over several lines instead of truncating (e.g. a message preview). */
    wrap?: boolean;
    key?: string | number;
};

/**
 * Label / value rows for detail cards. Sized by its own container, not the viewport: in a narrow
 * card the label sits above the value; from ~18rem wide they share a row (label 40%, value right
 * aligned). Values never push the card wider: they truncate with a tooltip showing the full text,
 * or wrap when `wrap` is set.
 */
export function DetailList({ items, className, divided = false }: { items: DetailItem[]; className?: string; divided?: boolean }) {
    return (
        <dl className={cn('@container grid min-w-0 gap-2 text-sm', className)}>
            {items.map((item, i) => (
                <div
                    key={item.key ?? (typeof item.label === 'string' ? item.label : i)}
                    className={cn('grid min-w-0 gap-x-3 gap-y-0.5 @[18rem]:grid-cols-[minmax(0,40%)_minmax(0,1fr)] @[18rem]:items-baseline', divided && 'border-b pb-2 last:border-0 last:pb-0')}
                >
                    <dt className="min-w-0 truncate text-xs text-muted-foreground @[18rem]:text-sm">{item.label}</dt>
                    <dd className={cn('min-w-0 @[18rem]:text-right', item.wrap ? 'line-clamp-3 break-words' : '')}>
                        {item.wrap ? item.value : <Truncate full={item.full ?? (typeof item.value === 'string' ? item.value : undefined)}>{item.value}</Truncate>}
                    </dd>
                </div>
            ))}
        </dl>
    );
}

/** One-line text that shows its full content in a tooltip, only when it is actually cut off. */
export function Truncate({ children, full, className }: { children: ReactNode; full?: string; className?: string }) {
    const ref = useRef<HTMLSpanElement>(null);
    const [clipped, setClipped] = useState(false);
    const measure = () => setClipped(!!ref.current && ref.current.scrollWidth > ref.current.clientWidth + 1);
    const text = (
        <span ref={ref} onPointerEnter={measure} className={cn('block min-w-0 truncate outline-none', className)}>
            {children}
        </span>
    );

    if (!full) {
        return text;
    }

    return (
        <Tooltip open={clipped ? undefined : false}>
            <TooltipTrigger asChild>{text}</TooltipTrigger>
            <TooltipContent className="max-w-xs break-words">{full}</TooltipContent>
        </Tooltip>
    );
}
