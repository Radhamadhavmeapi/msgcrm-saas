import { Link } from '@inertiajs/react';
import { QrCode } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/hooks/use-trans';

/** A number that was never linked and whose QR / pairing code ran out: ask for a new one (no auto-retry). */
export function QrExpiredBanner({ onConnect, href, className }: { onConnect?: () => void; href?: string; className?: string }) {
    const { t } = useTrans();

    return (
        <div data-test="qr-expired" className={`relative z-10 flex flex-wrap items-center gap-2 rounded-xl border border-[color-mix(in_oklab,var(--warning)_40%,transparent)] bg-[color-mix(in_oklab,var(--warning)_10%,transparent)] p-3 text-sm ${className ?? ''}`}>
            <p className="min-w-0 flex-1">
                {t('QR code expired – press Connect to get a new one.')}{' '}
                <a href="/docs/connect-qr" target="_blank" rel="noreferrer" className="font-medium underline underline-offset-2">
                    {t('How to scan the QR code')}
                </a>
            </p>
            {onConnect ? (
                <Button size="sm" variant="gradient" onClick={onConnect}>
                    <QrCode />
                    {t('Connect')}
                </Button>
            ) : href ? (
                <Button size="sm" variant="gradient" asChild>
                    <Link href={href}>
                        <QrCode />
                        {t('Connect')}
                    </Link>
                </Button>
            ) : null}
        </div>
    );
}
