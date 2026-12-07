import { Badge } from '@/components/ui/badge';
import { LiveDot } from '@/components/ui/live-dot';
import { useTrans } from '@/hooks/use-trans';
import type { NumberStatus } from '@/types';

const variant: Record<NumberStatus, 'success' | 'warning' | 'danger' | 'muted' | 'brand'> = {
    connected: 'success',
    connecting: 'warning',
    qr: 'brand',
    pairing: 'brand',
    pending: 'muted',
    disconnected: 'danger',
    logged_out: 'muted',
    waiting_qr: 'warning',
};

export function NumberStatusBadge({ status }: { status: NumberStatus }) {
    const { t } = useTrans();

    return (
        <Badge variant={variant[status]} className="gap-1.5">
            <LiveDot status={status} className="size-2 [&>span]:size-2" />
            {t(`status.${status}`)}
        </Badge>
    );
}
