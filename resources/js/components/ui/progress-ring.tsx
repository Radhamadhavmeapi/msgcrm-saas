import { cn } from '@/lib/utils';

/** Circular progress with gradient stroke; value 0..1. */
function ProgressRing({ value, size = 64, stroke = 6, label, className }: { value: number; size?: number; stroke?: number; label?: string; className?: string }) {
    const r = (size - stroke) / 2;
    const c = 2 * Math.PI * r;
    const pct = Math.max(0, Math.min(1, value));
    const id = `ring-${size}-${stroke}`;

    return (
        <div className={cn('relative inline-flex items-center justify-center', className)} style={{ width: size, height: size }}>
            <svg width={size} height={size} className="-rotate-90" aria-hidden>
                <defs>
                    <linearGradient id={id} x1="0" x2="1" y1="0" y2="1">
                        <stop offset="0%" stopColor="var(--brand-from)" />
                        <stop offset="100%" stopColor="var(--brand-teal)" />
                    </linearGradient>
                </defs>
                <circle cx={size / 2} cy={size / 2} r={r} fill="none" stroke="var(--muted)" strokeWidth={stroke} />
                <circle
                    cx={size / 2}
                    cy={size / 2}
                    r={r}
                    fill="none"
                    stroke={`url(#${id})`}
                    strokeWidth={stroke}
                    strokeLinecap="round"
                    strokeDasharray={c}
                    strokeDashoffset={c * (1 - pct)}
                    style={{ transition: 'stroke-dashoffset 700ms cubic-bezier(.2,.7,.3,1)' }}
                />
            </svg>
            <span className="absolute text-sm font-semibold tabular">{label ?? `${Math.round(pct * 100)}%`}</span>
        </div>
    );
}

export { ProgressRing };
