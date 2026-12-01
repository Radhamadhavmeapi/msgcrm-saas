import { Link } from '@inertiajs/react';
import { Clock, Link2, Smartphone } from 'lucide-react';
import { NumberStatusBadge } from '@/components/numbers/number-status';
import { useTrans } from '@/hooks/use-trans';
import { formatPhone } from '@/lib/phone';
import { cn } from '@/lib/utils';
import type { WaNumberCard } from '@/types';

export function relativeTime(iso: string | null, locale: string): string | null {
    if (!iso) {
        return null;
    }

    const diff = (new Date(iso).getTime() - Date.now()) / 1000;
    const rtf = new Intl.RelativeTimeFormat(locale === 'hi' ? 'hi' : 'en', { numeric: 'auto' });
    const units: [Intl.RelativeTimeFormatUnit, number][] = [
        ['day', 86400],
        ['hour', 3600],
        ['minute', 60],
    ];

    for (const [unit, sec] of units) {
        if (Math.abs(diff) >= sec) {
            return rtf.format(Math.round(diff / sec), unit);
        }
    }

    return rtf.format(0, 'second');
}

export function NumberCard({ number }: { number: WaNumberCard }) {
    const { t, locale } = useTrans();
    const connected = number.status === 'connected';

    return (
        <Link
            href={`/numbers/${number.id}`}
            className={cn(
                'group relative flex h-full flex-col gap-4 overflow-hidden rounded-2xl border bg-card/80 p-5 shadow-soft backdrop-blur-sm hover-lift',
                connected && 'border-gradient',
            )}
        >
            {connected && <div className="pointer-events-none absolute -top-12 -right-12 size-32 rounded-full bg-brand-gradient opacity-15 blur-2xl" />}
            <div className="flex items-start justify-between gap-3">
                <div className={cn('flex size-11 items-center justify-center rounded-2xl', connected ? 'bg-brand-gradient text-primary-foreground' : 'bg-muted text-muted-foreground')}>
                    <Smartphone className="size-5" />
                </div>
                <NumberStatusBadge status={number.status} />
            </div>
            <div className="min-w-0">
                <p className="truncate font-semibold">{number.name || t('New number')}</p>
                <p className="truncate text-sm text-muted-foreground tabular">{number.phone ? formatPhone(number.phone) : t(number.connect_method === 'qr' ? 'Linked by QR code' : 'Linked by pairing code')}</p>
            </div>
            <dl className="mt-auto grid grid-cols-2 gap-3 border-t pt-4 text-xs">
                <div className="grid gap-0.5">
                    <dt className="flex items-center gap-1 text-muted-foreground">
                        <Clock className="size-3" />
                        {t('Last seen')}
                    </dt>
                    <dd className="font-medium">{relativeTime(number.last_seen_at, locale) ?? '—'}</dd>
                </div>
                <div className="grid gap-0.5">
                    <dt className="flex items-center gap-1 text-muted-foreground">
                        <Link2 className="size-3" />
                        {t('Connected since')}
                    </dt>
                    <dd className="font-medium">{connected ? (relativeTime(number.connected_at, locale) ?? '—') : '—'}</dd>
                </div>
            </dl>
        </Link>
    );
}
