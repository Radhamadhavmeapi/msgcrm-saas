import { Link, usePage } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import { Dismissible } from '@/components/dismiss-button';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

/** Shown when the plan expired: grace period (warning) or sending paused (error). */
export function BillingBanner() {
    const { workspace } = usePage().props as { workspace?: { id?: number; billing?: { state: string; grace_ends_at: string | null }; sending?: { block: string | null; throttled: boolean }; can?: { billing?: boolean } } | null };
    const { t, locale } = useTrans();
    const b = workspace?.billing;

    // Read-only (the provider's bill for this account is overdue): view everything, change nothing.
    if (workspace?.sending?.block === 'read_only') {
        return (
            <div className="px-3 pt-3 md:px-4">
                <Dismissible id={`readonly:${workspace?.id}`}>
                <div role="alert" data-test="read-only" className="flex flex-wrap items-center gap-3 rounded-xl border border-destructive/40 bg-destructive/10 py-3 pr-10 pl-4 text-sm">
                    <TriangleAlert className="size-4 shrink-0" />
                    <span className="flex-1">{t('This account is read-only for now: you can see everything, but you cannot make changes or send messages. Your data is safe. Please contact your provider.')}</span>
                </div>
                </Dismissible>
            </div>
        );
    }

    // New account: the owner has not finished the security check yet (no numbers, sending or API until then).
    if (workspace?.sending?.block === 'unverified') {
        return (
            <div className="px-3 pt-3 md:px-4">
                <div role="alert" data-test="account-unverified" className="flex flex-wrap items-center gap-3 rounded-xl border border-[color-mix(in_oklab,var(--warning)_40%,transparent)] bg-[color-mix(in_oklab,var(--warning)_12%,transparent)] py-3 pl-4 pr-4 text-sm">
                    <TriangleAlert className="size-4 shrink-0" />
                    <span className="flex-1">{t('Finish a quick security check to connect numbers, send messages and use the API.')}</span>
                    <Link href="/security-check" className="font-medium text-brand underline">{t('Start the check')}</Link>
                </div>
            </div>
        );
    }

    // Suspended by the platform (abuse / support): takes priority over billing.
    if (workspace?.sending?.block === 'admin' || workspace?.sending?.throttled) {
        const suspended = workspace.sending.block === 'admin';

        return (
            <div className="px-3 pt-3 md:px-4">
                <Dismissible id={`sending:${workspace?.id}:${workspace?.sending?.block ?? 'throttled'}`}>
                <div role="alert" data-test="sending-suspended" className={cn('flex flex-wrap items-center gap-3 rounded-xl border py-3 pr-10 pl-4 text-sm', suspended ? 'border-destructive/40 bg-destructive/10' : 'border-[color-mix(in_oklab,var(--warning)_40%,transparent)] bg-[color-mix(in_oklab,var(--warning)_12%,transparent)]')}>
                    <TriangleAlert className="size-4 shrink-0" />
                    <span className="flex-1">{suspended ? t('Sending is suspended for this workspace by the platform. Everything else keeps working.') : t('Sending is temporarily limited for this workspace.')}</span>
                    <Link href="/support" className="font-medium text-brand underline">{t('Contact support')}</Link>
                </div>
                </Dismissible>
            </div>
        );
    }

    if (!b || b.state === 'active') {
        return null;
    }

    const until = b.grace_ends_at ? new Date(b.grace_ends_at).toLocaleDateString(locale === 'hi' ? 'hi-IN' : 'en-IN', { day: 'numeric', month: 'short' }) : '';

    return (
        <div className="px-3 pt-3 md:px-4">
                <Dismissible id={`billing:${workspace?.id}:${b.state}:${b.grace_ends_at ?? ''}`}>
            <div role="alert" className={cn('flex flex-wrap items-center gap-3 rounded-xl border py-3 pr-10 pl-4 text-sm', b.state === 'paused' ? 'border-destructive/40 bg-destructive/10' : 'border-[color-mix(in_oklab,var(--warning)_40%,transparent)] bg-[color-mix(in_oklab,var(--warning)_12%,transparent)]')}>
                <TriangleAlert className="size-4 shrink-0" />
                <span className="flex-1">{b.state === 'paused' ? t('Your plan expired and sending is paused. Your data is safe.') : t('Your plan expired. Sending continues until :date.', { date: until })}</span>
                {workspace?.can?.billing && (
                    <Link href="/billing" className="font-medium text-brand underline">
                        {t('Renew now')}
                    </Link>
                )}
            </div>
                </Dismissible>
        </div>
    );
}
