import { router, usePage } from '@inertiajs/react';
import { X } from 'lucide-react';
import { useState } from 'react';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

/**
 * Per-user banner dismissal. The id carries the incident (e.g. "numdown:12:2026-12-08T10:00"), so a new
 * incident of the same issue shows again; dismissing never turns off notices.
 */
export function useDismissed(id: string | null | undefined): [boolean, () => void] {
    const list = (usePage().props.dismissedBanners as string[] | undefined) ?? [];
    const [local, setLocal] = useState(false);
    const hidden = !!id && (local || list.includes(id));
    const dismiss = () => {
        if (!id) return;
        setLocal(true);
        router.post('/banners/dismiss', { id }, { preserveScroll: true, preserveState: true, only: ['dismissedBanners'] });
    };

    return [hidden, dismiss];
}

export function DismissButton({ onClick, className }: { onClick: () => void; className?: string }) {
    const { t } = useTrans();

    return (
        <button type="button" onClick={onClick} aria-label={t('Dismiss')} title={t('Dismiss')} data-test="dismiss-banner" className={cn('shrink-0 rounded-md p-1 text-muted-foreground transition-colors hover:bg-accent hover:text-foreground', className)}>
            <X className="size-4" />
        </button>
    );
}

/** Wraps any banner with a × (per user, until a new incident). */
export function Dismissible({ id, children, className }: { id: string; children: React.ReactNode; className?: string }) {
    const [hidden, dismiss] = useDismissed(id);
    if (hidden) return null;

    return (
        <div className={cn('relative', className)}>
            {children}
            <DismissButton onClick={dismiss} className="absolute top-2 right-2" />
        </div>
    );
}
