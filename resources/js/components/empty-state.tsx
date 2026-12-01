import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import type { IllustrationName } from '@/components/illustrations';
import { Illustration } from '@/components/illustrations';
import { cn } from '@/lib/utils';

export function EmptyState({
    icon: Icon,
    illustration,
    title,
    description,
    action,
    className,
}: {
    icon?: LucideIcon;
    illustration?: IllustrationName;
    title: string;
    description?: string;
    action?: ReactNode;
    className?: string;
}) {
    return (
        <div className={cn('flex flex-col items-center justify-center gap-3 rounded-2xl border border-dashed bg-surface/40 px-6 py-12 text-center', className)}>
            {illustration ? (
                <Illustration name={illustration} className="w-40" />
            ) : (
                Icon && (
                    <div className="flex size-12 items-center justify-center rounded-2xl bg-[color-mix(in_oklab,var(--primary)_12%,transparent)] text-brand">
                        <Icon className="size-6" />
                    </div>
                )
            )}
            <div className="space-y-1">
                <p className="font-medium">{title}</p>
                {description && <p className="mx-auto max-w-sm text-sm text-muted-foreground">{description}</p>}
            </div>
            {action}
        </div>
    );
}
