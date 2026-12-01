import { Badge } from '@/components/ui/badge';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

const styles: Record<string, string> = {
    active: 'border-success/30 bg-success/10 text-success',
    verified: 'border-success/30 bg-success/10 text-success',
    suspended: 'border-destructive/30 bg-destructive/10 text-destructive',
    failed: 'border-destructive/30 bg-destructive/10 text-destructive',
    pending: 'border-warning/40 bg-warning/15 text-foreground',
    issuing: 'border-warning/40 bg-warning/15 text-foreground',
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
        <Badge variant="outline" className={cn('font-medium', styles[status], className)}>
            {t(labels[status] ?? status)}
        </Badge>
    );
}
