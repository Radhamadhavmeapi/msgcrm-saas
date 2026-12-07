import { cn } from '@/lib/utils';

export type LiveStatus = 'connected' | 'connecting' | 'qr' | 'pairing' | 'disconnected' | 'logged_out' | 'idle' | 'pending' | 'waiting_qr';

const colors: Record<LiveStatus, string> = {
    connected: 'bg-success',
    connecting: 'bg-warning',
    qr: 'bg-info',
    pairing: 'bg-info',
    disconnected: 'bg-destructive',
    logged_out: 'bg-muted-foreground',
    idle: 'bg-muted-foreground',
    pending: 'bg-muted-foreground',
    waiting_qr: 'bg-warning',
};

/** Status dot; pulses while the status is live or changing. */
function LiveDot({ status, className, label }: { status: LiveStatus; className?: string; label?: string }) {
    const pulsing = status === 'connected' || status === 'connecting' || status === 'qr' || status === 'pairing';

    return (
        <span className={cn('relative inline-flex size-2.5 shrink-0', className)} role={label ? 'img' : undefined} aria-label={label}>
            {pulsing && <span className={cn('absolute inset-0 rounded-full animate-pulse-ring', colors[status])} />}
            <span className={cn('relative inline-flex size-2.5 rounded-full', colors[status])} />
        </span>
    );
}

export { LiveDot };
