import { Link, router } from '@inertiajs/react';
import { ArrowDownLeft, ArrowUpRight, Clock, Copy, ExternalLink, LogOut, MoreHorizontal, RefreshCw } from 'lucide-react';
import { NumberStatusBadge } from '@/components/numbers/number-status';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { ProgressRing } from '@/components/ui/progress-ring';
import { useClipboard } from '@/hooks/use-clipboard';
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

export function NumberCard({ number, canManage = false }: { number: WaNumberCard; canManage?: boolean }) {
    const { t, locale } = useTrans();
    const [, copy] = useClipboard();
    const connected = number.status === 'connected';
    const health = number.health ?? number.health_score;
    const initials = (number.name || number.phone || '#').replace(/[^\p{L}\d]/gu, '').slice(0, 2).toUpperCase();

    return (
        <div className={cn('group relative flex h-full flex-col gap-4 overflow-hidden rounded-2xl border bg-card/80 p-5 shadow-soft backdrop-blur-sm hover-lift', connected && 'border-gradient')}>
            {connected && <div className="pointer-events-none absolute -top-12 -right-12 size-32 rounded-full bg-brand-gradient opacity-15 blur-2xl" />}
            <div className="flex items-start gap-3">
                <div className="relative">
                    <Avatar className="size-12 rounded-2xl">
                        {number.avatar_url && <AvatarImage src={number.avatar_url} alt="" className="object-cover" />}
                        <AvatarFallback className={cn('rounded-2xl text-sm font-semibold', connected ? 'bg-brand-gradient text-primary-foreground' : 'bg-muted text-muted-foreground')}>{initials}</AvatarFallback>
                    </Avatar>
                </div>
                <Link href={`/numbers/${number.id}`} className="min-w-0 flex-1 after:absolute after:inset-0">
                    <p className="truncate font-semibold">{number.name || t('New number')}</p>
                    <p className="truncate text-sm text-muted-foreground tabular">{number.phone ? formatPhone(number.phone) : t(number.connect_method === 'qr' ? 'Linked by QR code' : 'Linked by pairing code')}</p>
                    <div className="mt-1.5">
                        <NumberStatusBadge status={number.status} />
                    </div>
                </Link>
                <div className="relative z-10 flex items-start gap-1">
                    <ProgressRing value={health / 100} size={46} stroke={4} label={String(health)} className="text-xs" />
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button variant="ghost" size="icon" className="size-8" aria-label={t('Actions')}>
                                <MoreHorizontal className="size-4" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            <DropdownMenuItem asChild>
                                <Link href={`/numbers/${number.id}`}>
                                    <ExternalLink className="mr-2" />
                                    {t('Open')}
                                </Link>
                            </DropdownMenuItem>
                            {number.phone && (
                                <DropdownMenuItem onSelect={() => copy('+' + number.phone)}>
                                    <Copy className="mr-2" />
                                    {t('Copy number')}
                                </DropdownMenuItem>
                            )}
                            {canManage && (number.status === 'disconnected' || number.status === 'connecting') && (
                                <DropdownMenuItem onSelect={() => router.post(`/numbers/${number.id}/reconnect`, {}, { preserveScroll: true })}>
                                    <RefreshCw className="mr-2" />
                                    {t('Reconnect')}
                                </DropdownMenuItem>
                            )}
                            {canManage && connected && (
                                <>
                                    <DropdownMenuSeparator />
                                    <DropdownMenuItem asChild className="text-destructive-foreground">
                                        <Link href={`/numbers/${number.id}`}>
                                            <LogOut className="mr-2" />
                                            {t('Log out…')}
                                        </Link>
                                    </DropdownMenuItem>
                                </>
                            )}
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
            </div>
            <dl className="mt-auto grid grid-cols-3 gap-2 border-t pt-4 text-xs">
                <div className="grid gap-0.5">
                    <dt className="flex items-center gap-1 text-muted-foreground">
                        <ArrowUpRight className="size-3" />
                        {t('Sent today')}
                    </dt>
                    <dd className="text-base font-semibold tabular">{number.sent_today ?? 0}</dd>
                </div>
                <div className="grid gap-0.5">
                    <dt className="flex items-center gap-1 text-muted-foreground">
                        <ArrowDownLeft className="size-3" />
                        {t('Received today')}
                    </dt>
                    <dd className="text-base font-semibold tabular">{number.received_today ?? 0}</dd>
                </div>
                <div className="grid gap-0.5">
                    <dt className="flex items-center gap-1 text-muted-foreground">
                        <Clock className="size-3" />
                        {t('Last seen')}
                    </dt>
                    <dd className="truncate font-medium">{relativeTime(number.last_seen_at, locale) ?? '—'}</dd>
                </div>
            </dl>
        </div>
    );
}
