import { useId } from 'react';
import { cn } from '@/lib/utils';

/** Tiny area sparkline (pure SVG). Flat line when all values are equal. */
function Sparkline({ data, className, tone = 'brand' }: { data: number[]; className?: string; tone?: 'brand' | 'ai' }) {
    const id = useId().replace(/:/g, '');
    const w = 120;
    const h = 36;
    const max = Math.max(...data, 1);
    const min = Math.min(...data, 0);
    const span = max - min || 1;
    const step = data.length > 1 ? w / (data.length - 1) : w;
    const pts = data.map((v, i) => [i * step, h - 4 - ((v - min) / span) * (h - 8)] as const);
    const line = pts.map(([x, y], i) => `${i ? 'L' : 'M'}${x.toFixed(1)},${y.toFixed(1)}`).join(' ');
    const from = tone === 'ai' ? 'var(--ai-from)' : 'var(--brand-from)';
    const to = tone === 'ai' ? 'var(--ai-to)' : 'var(--brand-teal)';

    return (
        <svg viewBox={`0 0 ${w} ${h}`} preserveAspectRatio="none" className={cn('h-9 w-full', className)} aria-hidden>
            <defs>
                <linearGradient id={`s${id}`} x1="0" x2="1">
                    <stop offset="0%" stopColor={from} />
                    <stop offset="100%" stopColor={to} />
                </linearGradient>
                <linearGradient id={`f${id}`} x1="0" x2="0" y1="0" y2="1">
                    <stop offset="0%" stopColor={from} stopOpacity="0.25" />
                    <stop offset="100%" stopColor={from} stopOpacity="0" />
                </linearGradient>
            </defs>
            <path d={`${line} L${w},${h} L0,${h} Z`} fill={`url(#f${id})`} />
            <path d={line} fill="none" stroke={`url(#s${id})`} strokeWidth="2" strokeLinejoin="round" strokeLinecap="round" vectorEffect="non-scaling-stroke" />
        </svg>
    );
}

export { Sparkline };
