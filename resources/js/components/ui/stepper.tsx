import { Check } from 'lucide-react';
import { cn } from '@/lib/utils';

/** Horizontal wizard steps (keyboard reachable when onSelect is given). */
function Stepper({ steps, current, onSelect }: { steps: string[]; current: number; onSelect?: (i: number) => void }) {
    return (
        <ol className="flex w-full items-center gap-2 overflow-x-auto" aria-label="Progress">
            {steps.map((label, i) => {
                const done = i < current;
                const active = i === current;
                const Tag = onSelect && i <= current ? 'button' : 'span';

                return (
                    <li key={label} className="flex min-w-0 flex-1 items-center gap-2">
                        <Tag
                            {...(Tag === 'button' ? { type: 'button' as const, onClick: () => onSelect?.(i) } : {})}
                            aria-current={active ? 'step' : undefined}
                            className="flex min-w-0 items-center gap-2"
                        >
                            <span
                                className={cn(
                                    'flex size-7 shrink-0 items-center justify-center rounded-full border text-xs font-semibold',
                                    done && 'border-transparent bg-brand-gradient text-primary-foreground',
                                    active && 'border-[color-mix(in_oklab,var(--primary)_60%,transparent)] text-brand ring-4 ring-[color-mix(in_oklab,var(--primary)_15%,transparent)]',
                                    !done && !active && 'text-muted-foreground',
                                )}
                            >
                                {done ? <Check className="size-3.5" /> : i + 1}
                            </span>
                            <span className={cn('truncate text-sm', active ? 'font-medium' : 'text-muted-foreground')}>{label}</span>
                        </Tag>
                        {i < steps.length - 1 && <span className={cn('h-px min-w-4 flex-1', done ? 'bg-brand-gradient' : 'bg-border')} />}
                    </li>
                );
            })}
        </ol>
    );
}

export { Stepper };
