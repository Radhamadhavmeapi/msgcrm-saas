import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2 } from 'lucide-react';
import { PageBody, PageHeader } from '@/components/page-header';
import { PRIORITY_VARIANT, ReplyBox, STATUS_LABEL, STATUS_VARIANT, Thread } from '@/components/support/ticket-parts';
import type { Ticket, TicketMessage } from '@/components/support/ticket-parts';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/hooks/use-trans';


export default function SupportTicketPage({ ticket, messages }: { ticket: Ticket; messages: TicketMessage[] }) {
    const { t } = useTrans();
    const close = () => {
        if (window.confirm(t('Close this ticket? You can open a new one any time.'))) router.post(`/support/${ticket.id}/close`, {}, { preserveScroll: true });
    };

    return (
        <>
            <Head title={ticket.subject} />
            <PageBody>
                <Link href="/support" className="flex w-fit items-center gap-1 text-sm text-muted-foreground hover:text-foreground"><ArrowLeft className="size-4" />{t('Contact support')}</Link>
                <PageHeader title={ticket.subject} description={<span className="flex flex-wrap items-center gap-2"><span className="font-mono">{ticket.ref}</span><Badge variant={STATUS_VARIANT[ticket.status]}>{t(STATUS_LABEL[ticket.status])}</Badge><Badge variant={PRIORITY_VARIANT[ticket.priority]}>{t(ticket.priority)}</Badge>{ticket.reseller && !ticket.escalated && <span className="text-xs">{t('Handled by :name', { name: ticket.reseller.name })}</span>}</span>}
                    actions={ticket.status !== 'closed' && <Button variant="outline" onClick={close}><CheckCircle2 />{t('Close ticket')}</Button>} />
                <Thread messages={messages} staffView={false} />
                <ReplyBox url={`/support/${ticket.id}/reply`} disabled={ticket.status === 'closed' ? t('This ticket is closed. Open a new one if you need more help.') : null} />
            </PageBody>
        </>
    );
}

SupportTicketPage.layout = ({ ticket }: { ticket: Ticket }) => ({ breadcrumbs: [{ title: 'Contact support', href: '/support' }, { title: ticket.ref, href: `/support/${ticket.id}`, raw: true }] });
