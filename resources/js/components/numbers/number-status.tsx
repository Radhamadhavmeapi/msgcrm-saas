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

/**
 * Status badge. `reason` (the number's last_error) refines two states: a linked device WhatsApp dropped
 * ("Re-link needed": scan a new QR) and a number the health check found not receiving (reconnecting).
 */
export function NumberStatusBadge({ status, reason }: { status: NumberStatus; reason?: string | null }) {
    const { t } = useTrans();
    const relink = status === 'logged_out' && reason === 'relink_needed';
    const notReceiving = status === 'connecting' && reason === 'not_receiving';

    return (
        <Badge variant={relink ? 'danger' : variant[status]} className="gap-1.5">
            <LiveDot status={status} className="size-2 [&>span]:size-2" />
            {relink ? t('Re-link needed') : notReceiving ? t('Not receiving – reconnect needed') : t(`status.${status}`)}
        </Badge>
    );
}
