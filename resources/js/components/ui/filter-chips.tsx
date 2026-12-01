import { cn } from '@/lib/utils';

export type Chip<T extends string | null> = { value: T; label: string; count?: number };

/** Single-select filter chips (radio group semantics for keyboard + screen readers). */
function FilterChips<T extends string | null>({ chips, value, onChange, label }: { chips: Chip<T>[]; value: T; onChange: (v: T) => void; label: string }) {
    return (
        <div role="radiogroup" aria-label={label} className="flex flex-wrap gap-1.5">
            {chips.map((chip) => {
                const active = chip.value === value;

                return (
                    <button
                        key={String(chip.value)}
                        type="button"
                        role="radio"
                        aria-checked={active}
                        onClick={() => onChange(chip.value)}
                        className={cn(
                            'inline-flex h-8 items-center gap-1.5 rounded-full border px-3 text-xs font-medium transition-colors',
                            active
                                ? 'border-[color-mix(in_oklab,var(--primary)_45%,transparent)] bg-[color-mix(in_oklab,var(--primary)_14%,transparent)] text-brand'
                                : 'border-border bg-surface/50 text-muted-foreground hover:bg-accent hover:text-foreground',
                        )}
                    >
                        {chip.label}
                        {chip.count !== undefined && <span className="tabular opacity-70">{chip.count}</span>}
                    </button>
                );
            })}
        </div>
    );
}

export { FilterChips };
