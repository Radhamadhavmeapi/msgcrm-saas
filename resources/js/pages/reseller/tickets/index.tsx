import { Head, Link } from '@inertiajs/react';
import { LifeBuoy } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { relativeTime } from '@/components/numbers/number-card';
import { PageBody, PageHeader } from '@/components/page-header';
import { PRIORITY_VARIANT, SlaChip, STATUS_LABEL, STATUS_VARIANT } from '@/components/support/ticket-parts';
import type { Ticket } from '@/components/support/ticket-parts';
import { Badge } from '@/components/ui/badge';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

export default function ResellerTickets({ tickets, view, counts }: { tickets: Ticket[]; view: string; counts: Record<string, number> }) {
    const { t, locale } = useTrans();
    const views: [string, string][] = [['open', t('Open')], ['pending', t('Waiting on customer')], ['escalated', t('Escalated')], ['resolved', t('Resolved')], ['all', t('All')]];

    return (
        <>
            <Head title={t('Support tickets')} />
            <PageBody>
                <PageHeader icon={LifeBuoy} tone="amber" title={t('Support tickets')} description={t('Your customers come to you first. Escalate anything you need the platform team for.')}
                    stats={[{ label: t('Open'), value: counts.open ?? 0 }, { label: t('Waiting on customer'), value: counts.pending ?? 0 }, { label: t('Escalated'), value: counts.escalated ?? 0 }]} />
                <nav className="flex flex-wrap gap-1" aria-label={t('View')}>
                    {views.map(([k, label]) => <Link key={k} href={`/reseller/tickets?view=${k}`} className={cn('rounded-xl px-3 py-1.5 text-sm', view === k ? 'bg-[color-mix(in_oklab,var(--primary)_12%,transparent)] font-medium text-brand' : 'text-muted-foreground hover:bg-accent')}>{label}{counts[k] ? ` (${counts[k]})` : ''}</Link>)}
                </nav>
                {tickets.length === 0 ? <EmptyState icon={LifeBuoy} title={t('No tickets here')} /> : (
                    <ul className="grid gap-2" data-test="reseller-tickets">
                        {tickets.map((x) => (
                            <li key={x.id}>
                                <Link href={`/reseller/tickets/${x.id}`} className="flex flex-wrap items-center gap-3 rounded-2xl border bg-card/80 p-4 shadow-soft hover:bg-accent/50">
                                    <span className="grid min-w-0 flex-1 gap-0.5"><span className="truncate font-medium">{x.subject}</span><span className="text-xs text-muted-foreground">{x.ref} · {x.workspace?.name} · {x.user?.email} · {relativeTime(x.updated_at, locale)}</span></span>
                                    <Badge variant={PRIORITY_VARIANT[x.priority]}>{t(x.priority)}</Badge>
                                    <Badge variant={STATUS_VARIANT[x.status]}>{t(STATUS_LABEL[x.status])}</Badge>
                                    {x.escalated && <Badge variant="admin">{t('with platform')}</Badge>}
                                    <SlaChip t={x} />
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </PageBody>
        </>
    );
}

ResellerTickets.layout = { breadcrumbs: [{ title: 'Support tickets', href: '/reseller/tickets' }] };
