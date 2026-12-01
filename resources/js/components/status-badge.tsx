import { Badge } from '@/components/ui/badge';
import { useTrans } from '@/hooks/use-trans';

const variants: Record<string, 'success' | 'danger' | 'warning' | 'muted' | 'brand'> = {
    active: 'success',
    verified: 'success',
    suspended: 'danger',
    failed: 'danger',
    pending: 'warning',
    issuing: 'warning',
};

const labels: Record<string, string> = {
    active: 'Active',
    verified: 'Verified',
    suspended: 'Suspended',
    failed: 'Failed',
    pending: 'Pending',
    issuing: 'Issuing',
};

export function StatusBadge({ status, className }: { status: string; className?: string }) {
    const { t } = useTrans();

    return (
        <Badge variant={variants[status] ?? 'muted'} className={className}>
            <span className="size-1.5 rounded-full bg-current" />
            {t(labels[status] ?? status)}
        </Badge>
    );
}
