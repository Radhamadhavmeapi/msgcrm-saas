import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, ArrowUpRight } from 'lucide-react';
import { useConfirm } from '@/components/admin/confirm-dialog';
import { PageBody, PageHeader } from '@/components/page-header';
import { PRIORITY_VARIANT, ReplyBox, SlaChip, STATUS_LABEL, STATUS_VARIANT, Thread } from '@/components/support/ticket-parts';
import type { Canned, Ticket, TicketMessage } from '@/components/support/ticket-parts';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/hooks/use-trans';

export default function ResellerTicket({ ticket, messages, canned }: { ticket: Ticket; messages: TicketMessage[]; canned: Canned[] }) {
    const { t } = useTrans();
    const confirm = useConfirm();
    const escalate = async () => {
        const r = await confirm({ title: t('Escalate to the platform team?'), description: t('The platform team takes over and replies to your customer. You can still read the ticket.'), confirmLabel: t('Escalate'), reason: { label: t('Note for the platform team (optional)') } });
        if (r.ok) router.post(`/reseller/tickets/${ticket.id}/escalate`, { note: r.reason }, { preserveScroll: true });
    };

    return (
        <>
            <Head title={ticket.subject} />
            <PageBody>
                <Link href="/reseller/tickets" className="flex w-fit items-center gap-1 text-sm text-muted-foreground hover:text-foreground"><ArrowLeft className="size-4" />{t('Support tickets')}</Link>
                <PageHeader title={ticket.subject} description={<span className="flex flex-wrap items-center gap-2"><span className="font-mono">{ticket.ref}</span><Badge variant={STATUS_VARIANT[ticket.status]}>{t(STATUS_LABEL[ticket.status])}</Badge><Badge variant={PRIORITY_VARIANT[ticket.priority]}>{t(ticket.priority)}</Badge><SlaChip t={ticket} /><span className="text-xs">{ticket.workspace?.name} · {ticket.user?.email}</span></span>}
                    actions={!ticket.escalated && ticket.status !== 'closed' && <Button variant="outline" onClick={escalate} data-test="escalate"><ArrowUpRight />{t('Escalate to platform')}</Button>} />
                <Thread messages={messages} staffView />
                <ReplyBox url={`/reseller/tickets/${ticket.id}/reply`} staff canned={canned} statuses={['replied', 'pending', 'open', 'resolved', 'closed']} cannedUrl="/reseller/canned-replies" disabled={ticket.escalated ? t('Escalated: the platform team is handling this ticket now.') : null} />
            </PageBody>
        </>
    );
}

ResellerTicket.layout = ({ ticket }: { ticket: Ticket }) => ({ breadcrumbs: [{ title: 'Support tickets', href: '/reseller/tickets' }, { title: ticket.ref, href: `/reseller/tickets/${ticket.id}`, raw: true }] });
