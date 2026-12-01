import { useId } from 'react';
import { cn } from '@/lib/utils';

export type IllustrationName =
    | 'numbers'
    | 'contacts'
    | 'campaigns'
    | 'chat'
    | 'automation'
    | 'developer'
    | 'billing'
    | 'empty';

/**
 * On-brand line illustrations for empty states and "coming soon" pages. Colours come from CSS
 * tokens, so they follow light/dark mode and reseller branding.
 */
export function Illustration({ name, className }: { name: IllustrationName; className?: string }) {
    const uid = useId().replace(/:/g, '');
    const g = `g${uid}`;
    const ai = `a${uid}`;
    const soft = `s${uid}`;
    const ink = 'var(--muted-foreground)';
    const line = { fill: 'none', stroke: ink, strokeWidth: 1.5, strokeLinecap: 'round' as const, strokeLinejoin: 'round' as const, opacity: 0.55 };
    const card = { fill: 'var(--surface-2)', stroke: 'var(--border-strong)', strokeWidth: 1 };

    const scenes: Record<IllustrationName, React.ReactNode> = {
        numbers: (
            <>
                <rect x="60" y="14" width="56" height="96" rx="12" {...card} />
                <rect x="66" y="24" width="44" height="76" rx="6" fill="var(--background)" stroke="var(--border)" />
                {[0, 1, 2].map((r) =>
                    [0, 1, 2].map((c) =>
                        (r + c) % 2 === 0 || (r === 1 && c === 1) ? (
                            <rect key={`${r}${c}`} x={74 + c * 10} y={42 + r * 10} width="8" height="8" rx="1.5" fill={`url(#${g})`} />
                        ) : null,
                    ),
                )}
                <rect x="78" y="80" width="20" height="4" rx="2" fill="var(--border-strong)" />
                <circle cx="124" cy="22" r="10" fill={`url(#${g})`} />
                <path d="M119.5 22.5l3 3 5.5-6" fill="none" stroke="var(--primary-foreground)" strokeWidth="2" strokeLinecap="round" />
                <path d="M30 70c8-10 18-12 26-8" {...line} strokeDasharray="3 4" />
                <path d="M146 80c-6 10-14 14-26 12" {...line} strokeDasharray="3 4" />
            </>
        ),
        contacts: (
            <>
                <rect x="34" y="36" width="80" height="58" rx="10" {...card} opacity="0.6" transform="rotate(-8 74 65)" />
                <rect x="58" y="26" width="86" height="64" rx="10" {...card} />
                <circle cx="80" cy="50" r="10" fill={`url(#${g})`} />
                <rect x="96" y="44" width="36" height="5" rx="2.5" fill="var(--border-strong)" />
                <rect x="96" y="53" width="24" height="4" rx="2" fill="var(--border)" />
                <rect x="70" y="70" width="62" height="4" rx="2" fill="var(--border)" />
                <rect x="70" y="78" width="40" height="4" rx="2" fill="var(--border)" />
                <circle cx="146" cy="96" r="9" fill="var(--surface)" stroke={`url(#${g})`} strokeWidth="2" />
                <path d="M146 92v8M142 96h8" stroke="var(--brand-text)" strokeWidth="2" strokeLinecap="round" />
            </>
        ),
        campaigns: (
            <>
                <path d="M40 66l44-22v52L40 74z" fill={`url(#${soft})`} stroke={`url(#${g})`} strokeWidth="2" strokeLinejoin="round" />
                <rect x="30" y="62" width="12" height="16" rx="3" fill="var(--surface-2)" stroke="var(--border-strong)" />
                <path d="M46 76l6 20h8l-4-18" {...line} />
                <rect x="98" y="28" width="52" height="20" rx="10" {...card} />
                <rect x="106" y="36" width="30" height="4" rx="2" fill="var(--border-strong)" />
                <rect x="104" y="56" width="46" height="20" rx="10" fill={`url(#${soft})`} stroke="var(--border)" />
                <rect x="112" y="64" width="22" height="4" rx="2" fill="var(--brand-text)" opacity="0.6" />
                <rect x="98" y="84" width="40" height="20" rx="10" {...card} />
                <path d="M88 52l6-3M88 70h8M88 88l6 3" stroke="var(--brand-text)" strokeWidth="2" strokeLinecap="round" />
            </>
        ),
        chat: (
            <>
                <rect x="28" y="26" width="84" height="40" rx="14" {...card} />
                <rect x="40" y="38" width="52" height="5" rx="2.5" fill="var(--border-strong)" />
                <rect x="40" y="48" width="34" height="5" rx="2.5" fill="var(--border)" />
                <path d="M40 66l-6 12 16-12" fill="var(--surface-2)" stroke="var(--border-strong)" />
                <rect x="66" y="74" width="88" height="36" rx="14" fill={`url(#${g})`} />
                <rect x="78" y="86" width="56" height="5" rx="2.5" fill="var(--primary-foreground)" opacity="0.6" />
                <rect x="78" y="95" width="30" height="5" rx="2.5" fill="var(--primary-foreground)" opacity="0.35" />
                <path d="M132 94l2 2 4-4M138 94l2 2 4-4" fill="none" stroke="var(--primary-foreground)" strokeWidth="1.5" strokeLinecap="round" />
            </>
        ),
        automation: (
            <>
                <rect x="66" y="22" width="48" height="40" rx="12" fill="var(--surface-2)" stroke={`url(#${ai})`} strokeWidth="2" />
                <circle cx="82" cy="42" r="4" fill={`url(#${ai})`} />
                <circle cx="98" cy="42" r="4" fill={`url(#${ai})`} />
                <path d="M84 52h12" stroke="var(--ai-text)" strokeWidth="2" strokeLinecap="round" />
                <path d="M90 22v-8" stroke="var(--ai-text)" strokeWidth="2" strokeLinecap="round" />
                <circle cx="90" cy="12" r="3" fill={`url(#${ai})`} />
                <path d="M90 62v12M90 74H46v12M90 74h44v12" {...line} />
                <rect x="26" y="86" width="40" height="22" rx="8" {...card} />
                <rect x="34" y="95" width="24" height="4" rx="2" fill="var(--border-strong)" />
                <rect x="114" y="86" width="40" height="22" rx="8" fill={`url(#${soft})`} stroke="var(--border)" />
                <rect x="122" y="95" width="24" height="4" rx="2" fill="var(--brand-text)" opacity="0.6" />
            </>
        ),
        developer: (
            <>
                <rect x="28" y="22" width="124" height="82" rx="12" {...card} />
                <path d="M28 40h124" stroke="var(--border)" />
                <circle cx="40" cy="31" r="3" fill="var(--destructive)" opacity="0.6" />
                <circle cx="50" cy="31" r="3" fill="var(--warning)" opacity="0.6" />
                <circle cx="60" cy="31" r="3" fill="var(--success)" opacity="0.6" />
                <path d="M54 62l-10 10 10 10M78 62l10 10-10 10" fill="none" stroke={`url(#${g})`} strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round" />
                <rect x="98" y="58" width="40" height="5" rx="2.5" fill="var(--border-strong)" />
                <rect x="98" y="68" width="28" height="5" rx="2.5" fill={`url(#${ai})`} opacity="0.8" />
                <rect x="98" y="78" width="34" height="5" rx="2.5" fill="var(--border)" />
            </>
        ),
        billing: (
            <>
                <rect x="34" y="30" width="96" height="60" rx="12" fill={`url(#${g})`} />
                <rect x="34" y="46" width="96" height="10" fill="var(--primary-foreground)" opacity="0.25" />
                <rect x="46" y="68" width="30" height="6" rx="3" fill="var(--primary-foreground)" opacity="0.5" />
                <rect x="104" y="66" width="16" height="10" rx="3" fill="var(--primary-foreground)" opacity="0.4" />
                <circle cx="132" cy="92" r="16" fill="var(--surface-2)" stroke="var(--border-strong)" />
                <path d="M126 86h12M126 91h12M130 86c6 0 6 10 0 10l8 6" fill="none" stroke="var(--brand-text)" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" />
            </>
        ),
        empty: (
            <>
                <path d="M36 70l18-34h72l18 34v30a8 8 0 01-8 8H44a8 8 0 01-8-8z" {...card} />
                <path d="M36 70h34l6 10h28l6-10h34" fill="none" stroke="var(--border-strong)" />
                <circle cx="90" cy="48" r="6" fill={`url(#${g})`} opacity="0.8" />
            </>
        ),
    };

    return (
        <svg viewBox="0 0 180 120" className={cn('h-auto w-44', className)} aria-hidden>
            <defs>
                <linearGradient id={g} x1="0" x2="1" y1="0" y2="1">
                    <stop offset="0%" stopColor="var(--brand-from)" />
                    <stop offset="100%" stopColor="var(--brand-teal)" />
                </linearGradient>
                <linearGradient id={ai} x1="0" x2="1" y1="0" y2="1">
                    <stop offset="0%" stopColor="var(--ai-from)" />
                    <stop offset="100%" stopColor="var(--ai-to)" />
                </linearGradient>
                <linearGradient id={soft} x1="0" x2="1">
                    <stop offset="0%" stopColor="var(--brand-from)" stopOpacity="0.18" />
                    <stop offset="100%" stopColor="var(--brand-teal)" stopOpacity="0.08" />
                </linearGradient>
                <radialGradient id={`r${uid}`}>
                    <stop offset="0%" stopColor={name === 'automation' ? 'var(--ai-to)' : 'var(--brand-from)'} stopOpacity="0.22" />
                    <stop offset="100%" stopColor="var(--brand-from)" stopOpacity="0" />
                </radialGradient>
            </defs>
            <ellipse cx="90" cy="64" rx="86" ry="58" fill={`url(#r${uid})`} />
            {scenes[name]}
        </svg>
    );
}
