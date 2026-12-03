import { Head, Link, router, usePage } from '@inertiajs/react';
import { CheckCircle2, CircleSlash, RotateCcw, Target, UserRound } from 'lucide-react';
import type { ReactNode } from 'react';
import { DetailDrawer } from '@/components/admin/detail-drawer';
import { useContactDrawer, withContactDrawer } from '@/components/contacts/contact-drawer';
import { KpiTile } from '@/components/admin/kpi-tile';
import { EmptyState } from '@/components/empty-state';
import { ExportMenu } from '@/components/export-menu';
import { PageBody, PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { SearchInput } from '@/components/search-input';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';
import type { Paginated } from '@/types';

type Filters = Partial<Record<'status' | 'form' | 'ad' | 'business_type' | 'from' | 'to' | 'search', string>>;
type Lead = { id: number; form: string; status: 'qualified' | 'not_fit'; reasons: string[] | null; name: string; business_name: string; email: string; phone: string; business_type: string; city: string | null; ad_name: string | null; contact_id: number | null; deal_id: number | null; workspace_id: number | null; created_at: string; signed_up: boolean; paid: boolean };
type Ad = { ad: string | null; leads: number; qualified: number; qualified_pct: number; signups: number; paid: number; revenue: number };
type Event = { id: number; marketing_lead_id: number | null; event_name: string; event_id: string; status: 'pending' | 'sent' | 'failed' | 'skipped'; attempts: number; http_status: number | null; events_received: number | null; fbtrace_id: string | null; error: string | null; test_event_code: string | null; created_at: string; sent_at: string | null };
type Detail = Record<string, unknown> & { id: number; events: Event[]; user: { id: number; name: string; email: string } | null };
type Props = {
    filters: Filters;
    tab: 'leads' | 'ads' | 'events';
    kpis: { leads: number; qualified: number; not_fit: number; qualified_pct: number; signups: number; paid: number; revenue: number };
    leads: Paginated<Lead>;
    ads: Ad[];
    options: { ads: string[]; business_types: string[] };
    events: Event[];
    capi: { configured: boolean };
    detail: Detail | null;
};

const inr = (n: number) => `₹${n.toLocaleString('en-IN', { maximumFractionDigits: 0 })}`;

function MarketingLeads({ filters, tab, kpis, leads, ads, options, events, capi, detail }: Props) {
    const { t } = useTrans();
    const drawer = useContactDrawer();
    const current = usePage<{ workspace?: { id: number } | null }>().props.workspace?.id;
    // The contact lives in the lead's workspace: if that isn't the current one, switch to it first (server checks membership).
    const contactLink = (leadId: number, contactId: number, workspaceId: number | null | undefined) => {
        const link = drawer.link(contactId);

        return {
            href: link.href,
            onClick: (e: React.MouseEvent) => {
                if (!workspaceId || workspaceId === current || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) return link.onClick(e);
                e.preventDefault();
                router.post(`/admin/marketing-leads/${leadId}/use-workspace`, {}, {
                    preserveScroll: true,
                    preserveState: true,
                    onSuccess: (page) => {
                        if ((page.props as { workspace?: { id: number } | null }).workspace?.id === workspaceId) drawer.open(contactId);
                    },
                });
            },
        };
    };
    const go = (next: Record<string, string | undefined>) => {
        const q = Object.fromEntries(Object.entries({ ...filters, tab, ...next }).filter(([, v]) => v !== undefined && v !== '' && v !== 'all')) as Record<string, string>;
        router.get('/admin/marketing-leads', q, { preserveState: true, preserveScroll: true, replace: true });
    };
    const exportQuery = new URLSearchParams(Object.entries(filters).filter(([, v]) => v) as [string, string][]).toString();
    const pick = (key: keyof Filters, placeholder: string, items: [string, string][]) => (
        <Select value={filters[key] || 'all'} onValueChange={(v) => go({ [key]: v, page: undefined })}>
            <SelectTrigger className="w-full sm:w-44" aria-label={placeholder}><SelectValue /></SelectTrigger>
            <SelectContent className="max-h-72">
                <SelectItem value="all">{placeholder}</SelectItem>
                {items.map(([v, l]) => <SelectItem key={v} value={v}>{l}</SelectItem>)}
            </SelectContent>
        </Select>
    );

    return (
        <>
            <Head title={t('Marketing leads')} />
            <PageBody>
                <PageHeader
                    icon={Target}
                    tone="emerald"
                    title={t('Marketing leads')}
                    description={t('Demo and partner requests from the marketing site, which ads bring them, and the events sent to Meta.')}
                    actions={<ExportMenu href={`/admin/marketing-leads/export?${exportQuery}`} testId="leads-export" />}
                />

                <div className="grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
                    <KpiTile label={t('Leads')} value={kpis.leads} />
                    <KpiTile label={t('Qualified')} value={`${kpis.qualified} (${kpis.qualified_pct}%)`} />
                    <KpiTile label={t('Not a fit')} value={kpis.not_fit} />
                    <KpiTile label={t('Signed up')} value={kpis.signups} />
                    <KpiTile label={t('Paying')} value={kpis.paid} />
                    <KpiTile label={t('Revenue')} value={inr(kpis.revenue)} />
                </div>

                <div className="flex flex-col flex-wrap gap-2 sm:flex-row">
                    <SearchInput value={filters.search ?? ''} placeholder={t('Name, business, e-mail or phone')} onSearch={(q) => go({ search: q, page: undefined })} className="sm:w-64" />
                    {pick('status', t('Qualified + not a fit'), [['qualified', t('Qualified')], ['not_fit', t('Not a fit')]])}
                    {pick('form', t('Demo + partner'), [['demo', t('Demo requests')], ['partner', t('Partner leads')]])}
                    {pick('ad', t('All ads'), [['(none)', t('No ad (direct / organic)')], ...options.ads.map((a) => [a, a] as [string, string])])}
                    {pick('business_type', t('All business types'), options.business_types.map((b) => [b, b.replaceAll('_', ' ')] as [string, string]))}
                    <Input type="date" value={filters.from ?? ''} onChange={(e) => go({ from: e.target.value, page: undefined })} className="w-full sm:w-40" aria-label={t('From')} />
                    <Input type="date" value={filters.to ?? ''} onChange={(e) => go({ to: e.target.value, page: undefined })} className="w-full sm:w-40" aria-label={t('To')} />
                </div>

                <div className="flex gap-1" role="tablist">
                    {(['leads', 'ads', 'events'] as const).map((k) => (
                        <button key={k} type="button" role="tab" aria-selected={tab === k} onClick={() => go({ tab: k, page: undefined })} className={cn('rounded-full px-4 py-1.5 text-sm', tab === k ? 'bg-accent font-medium' : 'text-muted-foreground hover:text-foreground')}>
                            {{ leads: t('Leads'), ads: t('By ad'), events: t('Meta events') }[k]}
                        </button>
                    ))}
                </div>

                {tab === 'leads' && (leads.data.length === 0 ? (
                    <EmptyState icon={Target} title={t('No leads yet')} description={t('Leads appear here when someone sends the demo or partner form on the website.')} />
                ) : (
                    <>
                        <Table head={[t('Received'), t('Lead'), t('Business type'), t('Ad'), t('Status'), t('Funnel')]}>
                            {leads.data.map((l) => (
                                <tr key={l.id} className="cursor-pointer border-t hover:bg-accent/40" onClick={() => go({ lead: String(l.id) })}>
                                    <td className="px-3 py-2 whitespace-nowrap text-muted-foreground">{new Date(l.created_at).toLocaleString()}</td>
                                    <td className="px-3 py-2">
                                        <p className="font-medium">{l.business_name}</p>
                                        <p className="text-xs text-muted-foreground">{l.name} · {l.phone} · {l.email}{l.city ? ` · ${l.city}` : ''}</p>
                                        {l.contact_id && <ContactLink {...contactLink(l.id, l.contact_id, l.workspace_id)} />}
                                    </td>
                                    <td className="px-3 py-2">{l.business_type.replaceAll('_', ' ')}<p className="text-xs text-muted-foreground">{l.form === 'partner' ? t('Partner') : t('Demo')}</p></td>
                                    <td className="max-w-48 truncate px-3 py-2 text-muted-foreground" title={l.ad_name ?? ''}>{l.ad_name ?? '—'}</td>
                                    <td className="px-3 py-2"><Status lead={l} /></td>
                                    <td className="px-3 py-2 whitespace-nowrap text-xs">{l.paid ? <Badge variant="outline" className="border-emerald-500/40 text-emerald-700 dark:text-emerald-300">{t('Paid')}</Badge> : l.signed_up ? <Badge variant="outline">{t('Signed up')}</Badge> : <span className="text-muted-foreground">—</span>}</td>
                                </tr>
                            ))}
                        </Table>
                        <Pagination page={leads} />
                    </>
                ))}

                {tab === 'ads' && (ads.length === 0 ? <EmptyState icon={Target} title={t('No leads yet')} description={t('Leads appear here when someone sends the demo or partner form on the website.')} /> : (
                    <Table head={[t('Ad (utm_content, else utm_campaign)'), t('Leads'), t('Qualified'), t('Signed up'), t('Paying'), t('Revenue')]}>
                        {ads.map((a) => (
                            <tr key={a.ad ?? '(none)'} className="cursor-pointer border-t hover:bg-accent/40" onClick={() => go({ ad: a.ad ?? '(none)', tab: 'leads' })}>
                                <td className="max-w-80 truncate px-3 py-2 font-medium">{a.ad ?? t('No ad (direct / organic)')}</td>
                                <td className="px-3 py-2 tabular-nums">{a.leads}</td>
                                <td className="px-3 py-2 tabular-nums">{a.qualified} <span className="text-muted-foreground">({a.qualified_pct}%)</span></td>
                                <td className="px-3 py-2 tabular-nums">{a.signups}</td>
                                <td className="px-3 py-2 tabular-nums">{a.paid}</td>
                                <td className="px-3 py-2 tabular-nums">{inr(a.revenue)}</td>
                            </tr>
                        ))}
                    </Table>
                ))}

                {tab === 'events' && (
                    <>
                        {!capi.configured && <p className="rounded-xl border border-amber-500/40 bg-amber-500/5 p-3 text-sm">{t('The Conversions API is off or not set up, so events are logged as "skipped". Set it up in')} <Link href="/admin/settings/marketing" className="font-medium text-brand underline">{t('Admin → Settings → Marketing leads')}</Link>.</p>}
                        {events.length === 0 ? <EmptyState icon={Target} title={t('No events yet')} description={t('Every lead sends a Lead event; qualified leads also send QualifiedLead.')} /> : <Events events={events} onOpenLead={(id) => go({ lead: String(id) })} />}
                    </>
                )}

                <DetailDrawer open={!!detail} onClose={() => go({ lead: undefined })} title={detail ? String(detail.business_name) : ''} description={detail ? `${detail.name} · ${detail.phone} · ${detail.email}` : ''}>
                    {detail && <LeadDetail d={detail} contactLink={detail.contact_id ? contactLink(Number(detail.id), Number(detail.contact_id), detail.workspace_id ? Number(detail.workspace_id) : null) : null} />}
                </DetailDrawer>
            </PageBody>
        </>
    );
}

function Status({ lead }: { lead: { status: string; reasons: string[] | null } }) {
    const { t } = useTrans();

    return lead.status === 'qualified' ? (
        <span className="inline-flex items-center gap-1 text-emerald-700 dark:text-emerald-300"><CheckCircle2 className="size-4" />{t('Qualified')}</span>
    ) : (
        <span className="inline-flex items-center gap-1 text-muted-foreground" title={(lead.reasons ?? []).join(', ')}><CircleSlash className="size-4" />{t('Not a fit')}</span>
    );
}

function Table({ head, children }: { head: string[]; children: ReactNode }) {
    return (
        <div className="overflow-x-auto rounded-2xl border bg-card">
            <table className="w-full text-sm">
                <thead className="bg-muted/50 text-left text-xs text-muted-foreground"><tr>{head.map((h) => <th key={h} className="px-3 py-2 font-medium">{h}</th>)}</tr></thead>
                <tbody>{children}</tbody>
            </table>
        </div>
    );
}

function Events({ events, onOpenLead }: { events: Event[]; onOpenLead?: (id: number) => void }) {
    const { t } = useTrans();
    const tone = { sent: 'text-emerald-700 dark:text-emerald-300', failed: 'text-rose-600', pending: 'text-amber-600', skipped: 'text-muted-foreground' };

    return (
        <Table head={[t('Time'), t('Event'), t('Status'), t('Details'), '']}>
            {events.map((e) => (
                <tr key={e.id} className="border-t align-top">
                    <td className="px-3 py-2 whitespace-nowrap text-muted-foreground">{new Date(e.created_at).toLocaleString()}</td>
                    <td className="px-3 py-2"><p className="font-medium">{e.event_name}</p><p className="font-mono text-xs text-muted-foreground">{e.event_id}</p>{e.marketing_lead_id && onOpenLead && <button type="button" className="text-xs text-brand hover:underline" onClick={() => onOpenLead(e.marketing_lead_id!)}>{t('Lead #:id', { id: e.marketing_lead_id })}</button>}</td>
                    <td className={cn('px-3 py-2 font-medium', tone[e.status])}>{t(e.status)}{e.test_event_code && <Badge variant="outline" className="ml-1">{t('test')}</Badge>}</td>
                    <td className="max-w-72 px-3 py-2 text-xs text-muted-foreground">{[e.http_status && `HTTP ${e.http_status}`, e.events_received != null && t(':n received', { n: e.events_received }), e.attempts > 1 && t(':n tries', { n: e.attempts }), e.error].filter(Boolean).join(' · ')}</td>
                    <td className="px-3 py-2 text-right">{(e.status === 'failed' || e.status === 'skipped') && <Button size="sm" variant="outline" onClick={() => router.post(`/admin/marketing-leads/events/${e.id}/retry`, {}, { preserveScroll: true })}><RotateCcw />{t('Retry')}</Button>}</td>
                </tr>
            ))}
        </Table>
    );
}

/** "Open contact" for a lead pushed to the CRM: opens the contact drawer (the contact lives in the marketing workspace). */
function ContactLink({ href, onClick }: { href: string; onClick: (e: React.MouseEvent) => void }) {
    const { t } = useTrans();

    return (
        <a href={href} onClick={(e) => { e.stopPropagation(); onClick(e); }} className="mt-0.5 inline-flex items-center gap-1 text-xs text-brand hover:underline" data-test="lead-contact">
            <UserRound className="size-3" />
            {t('Open contact')}
        </a>
    );
}

function LeadDetail({ d, contactLink }: { d: Detail; contactLink: { href: string; onClick: (e: React.MouseEvent) => void } | null }) {
    const { t } = useTrans();
    const rows: [string, unknown][] = [
        [t('Status'), d.status === 'qualified' ? t('Qualified') : `${t('Not a fit')}: ${((d.reasons as string[] | null) ?? []).join(', ')}`],
        [t('Form'), d.form === 'partner' ? t('Partner') : t('Demo')],
        [t('Received'), new Date(String(d.created_at)).toLocaleString()],
        [t('Business type'), d.business_type], [t('Team size'), d.team_size], [t('Customers per month'), d.monthly_customers], [t('City'), d.city],
        [t('Interests'), ((d.interests as string[] | null) ?? []).join(', ')], [t('Message'), d.message],
        [t('Website'), d.website], [t('Clients'), d.clients_count], [t('Services'), ((d.services as string[] | null) ?? []).join(', ')],
        [t('Ad'), d.ad_name], ['UTM', [d.utm_source, d.utm_medium, d.utm_campaign, d.utm_content, d.utm_term].filter(Boolean).join(' / ')],
        [t('Page'), d.page_url], ['fbclid / fbc / fbp', [d.fbclid, d.fbc, d.fbp].filter(Boolean).join(' · ')], [t('Event ID'), d.event_id],
        [t('IP'), d.ip], [t('Spam checks'), JSON.stringify(d.checks ?? {})],
        [t('CRM'), d.contact_id ? t('Contact #:c, deal #:d (workspace #:w)', { c: String(d.contact_id), d: String(d.deal_id ?? '—'), w: String(d.workspace_id ?? '—') }) : '—'],
        [t('Signed up'), d.user ? `${d.user.name} (${d.user.email}) · ${new Date(String(d.signed_up_at)).toLocaleDateString()}` : '—'],
        [t('First payment'), d.paid_at ? `${inr(Number(d.paid_amount))} · ${new Date(String(d.paid_at)).toLocaleDateString()}` : '—'],
    ];

    return (
        <div className="grid gap-4">
            {contactLink && <ContactLink {...contactLink} />}
            <dl className="grid gap-2 text-sm">
                {rows.filter(([, v]) => v !== null && v !== undefined && v !== '').map(([k, v]) => (
                    <div key={k} className="grid grid-cols-[9rem_1fr] gap-2"><dt className="text-muted-foreground">{k}</dt><dd className="break-words">{String(v)}</dd></div>
                ))}
            </dl>
            <div className="grid gap-2">
                <h3 className="text-sm font-medium">{t('Meta events')}</h3>
                {d.events.length ? <Events events={d.events} /> : <p className="text-sm text-muted-foreground">{t('No events yet')}</p>}
            </div>
        </div>
    );
}

MarketingLeads.layout = { breadcrumbs: [{ title: 'Marketing leads', href: '/admin/marketing-leads' }] };

export default withContactDrawer(MarketingLeads, (p, target) => {
    const list = p.leads.data.filter((l) => l.contact_id).map((l) => ({ kind: 'contact' as const, id: l.contact_id! }));

    return list.some((x) => x.id === target.id) ? list : [];
});
