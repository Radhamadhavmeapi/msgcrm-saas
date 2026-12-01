import { cn } from '@/lib/utils';
import type { TagRef } from '@/types/contacts';

export function TagPill({ tag, className }: { tag: Pick<TagRef, 'name' | 'color'>; className?: string }) {
    return (
        <span
            className={cn('inline-flex h-5 max-w-36 items-center gap-1 truncate rounded-full border px-2 text-[11px] font-medium', className)}
            style={{ borderColor: `color-mix(in oklab, ${tag.color} 45%, transparent)`, background: `color-mix(in oklab, ${tag.color} 14%, transparent)`, color: `color-mix(in oklab, ${tag.color} 70%, var(--foreground))` }}
        >
            {tag.name}
        </span>
    );
}

export function StageDot({ color }: { color: string }) {
    return <span className="inline-block size-2 shrink-0 rounded-full" style={{ background: color }} />;
}

export function initials(name: string | null, phone: string): string {
    const src = (name || '').trim();

    if (!src) {
        return phone.slice(-2);
    }

    return src
        .split(/\s+/)
        .slice(0, 2)
        .map((w) => w[0])
        .join('')
        .toUpperCase();
}
