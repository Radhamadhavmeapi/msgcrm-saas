import { Check, ChevronDown, Copy, Megaphone } from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { useClipboard } from '@/hooks/use-clipboard';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

/** A marketing-site lead as the back end describes it (App\Support\Marketing\LeadDetails::of). */
export type LeadDetails = {
    id?: number | null;
    form: string | null;
    business: string | null;
    business_type: string | null;
    city: string | null;
    clients: string | null;
    team_size?: string | null;
    monthly_customers?: string | null;
    website?: string | null;
    partner_plan?: string | null;
    services: string[];
    interests?: string[];
    message?: string | null;
    ad: string | null;
    campaign: string | null;
    page: string | null;
    tracking: Record<string, string>;
};

const NOTE_PREFIX = /^Marketing site lead #(\d+)\s*\n/;

/** Is this note the automatic lead summary (LeadCrm::summary)? */
export const isLeadNote = (body: string | null | undefined) => !!body && NOTE_PREFIX.test(body);

const words = (v: string) => v.replace(/[_+]+/g, ' ').replace(/\s+/g, ' ').trim();
const list = (v: string | undefined) => (v ? v.split(',').map((x) => words(x)).filter(Boolean) : []);
const pageLabel = (url: string | undefined) => {
    if (!url) return null;
    try {
        const u = new URL(url);

        return (u.hostname.replace(/^www\./, '') + u.pathname.replace(/\/$/, '')).slice(0, 60);
    } catch {
        return url.slice(0, 60);
    }
};

/** Read the plain-text lead note ("Marketing site lead #12\nForm: …\nServices: a, b\nUTM: fb / cpc / …\nPage: https://…"). */
export function parseLeadNote(body: string): LeadDetails | null {
    const m = body.match(NOTE_PREFIX);
    if (!m) return null;
    const rows: Record<string, string> = {};
    for (const line of body.slice(m[0].length).split('\n')) {
        const i = line.indexOf(':');
        if (i > 0) rows[line.slice(0, i).trim()] = line.slice(i + 1).trim();
    }
    const utm = (rows['UTM'] ?? '').split(' / ').map((x) => x.trim()).filter(Boolean);
    const meta = /^(fb|facebook|ig|instagram|meta)$/i.test(utm[0] ?? '') || /fbclid=/.test(rows['Page'] ?? '');
    const tracking: Record<string, string> = {};
    if (rows['UTM']) tracking.utm = rows['UTM'];
    if (rows['Page']) tracking.page_url = rows['Page'];

    return {
        id: Number(m[1]),
        form: rows['Form'] ?? null,
        business: rows['Business'] ?? null,
        business_type: rows['Business type'] ? words(rows['Business type']).replace(/\b\w/g, (c) => c.toUpperCase()) : null,
        city: rows['City'] ?? null,
        clients: rows['Clients'] ?? null,
        team_size: rows['Team size'] ?? null,
        monthly_customers: rows['Customers per month'] ?? null,
        website: rows['Website'] ?? null,
        services: list(rows['Services']),
        interests: list(rows['Interests']),
        message: rows['Message'] ?? null,
        ad: rows['Ad'] ? `${meta ? 'Meta ad' : 'Ad'} · ${rows['Ad']}` : null,
        campaign: utm.length >= 3 ? words(utm[2]) : null,
        page: pageLabel(rows['Page']),
        tracking,
    };
}

const TRACKING_LABELS: Record<string, string> = {
    utm_source: 'UTM source', utm_medium: 'UTM medium', utm_campaign: 'UTM campaign', utm_content: 'UTM content', utm_term: 'UTM term', utm: 'UTM', fbclid: 'fbclid', page_url: 'Page URL',
};

/**
 * Lead details as a tidy key–value card: Form, Business, Business type, City, Clients, Services (chips), short Ad /
 * Campaign / Page labels, and the full UTM / URL values in a "Show tracking details" expander with copy buttons.
 * Long values always wrap inside the card (never widen the drawer).
 */
export function LeadDetailsCard({ lead, className, compact = false }: { lead: LeadDetails; className?: string; compact?: boolean }) {
    const { t } = useTrans();
    const [open, setOpen] = useState(false);
    const [copied, copy] = useClipboard();
    const rows: [string, React.ReactNode][] = (
        [
            [t('Form'), lead.form],
            [t('Business'), lead.business],
            [t('Business type'), lead.business_type],
            [t('City'), lead.city],
            [t('Clients'), lead.clients],
            [t('Team size'), lead.team_size],
            [t('Customers per month'), lead.monthly_customers],
            [t('Partner plan'), lead.partner_plan],
            [t('Website'), lead.website],
            [t('Services'), lead.services.length ? <span className="flex min-w-0 flex-wrap gap-1">{lead.services.map((s) => <Badge key={s} variant="secondary" className="h-auto max-w-full shrink text-left font-normal whitespace-normal [overflow-wrap:anywhere]">{s}</Badge>)}</span> : null],
            [t('Interests'), lead.interests?.length ? lead.interests.join(', ') : null],
            [t('Ad'), lead.ad],
            [t('Campaign'), lead.campaign],
            [t('Page'), lead.page],
            [t('Message'), lead.message],
        ] as [string, React.ReactNode][]
    ).filter(([, v]) => v !== null && v !== undefined && v !== '');
    const tracking = Object.entries(lead.tracking ?? {}).filter(([, v]) => v);

    return (
        <section data-test="lead-details" className={cn('grid min-w-0 gap-2 rounded-xl border bg-card/80 text-sm', compact ? 'p-3' : 'p-4 shadow-soft', className)}>
            <h3 className="flex items-center gap-1.5 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                <Megaphone className="size-3.5" />
                {t('Lead details')}
                {lead.id ? <span className="font-normal normal-case">#{lead.id}</span> : null}
            </h3>
            <dl className="grid min-w-0 grid-cols-[minmax(0,7.5rem)_minmax(0,1fr)] gap-x-3 gap-y-1.5">
                {rows.map(([k, v]) => (
                    <div key={k} className="contents" data-test="lead-row">
                        <dt className="text-muted-foreground">{k}</dt>
                        <dd className="min-w-0 [overflow-wrap:anywhere]">{v}</dd>
                    </div>
                ))}
            </dl>
            {tracking.length > 0 && (
                <div className="grid min-w-0 gap-1.5 border-t pt-2">
                    <button type="button" onClick={() => setOpen((o) => !o)} aria-expanded={open} className="inline-flex w-fit items-center gap-1 text-xs text-brand hover:underline" data-test="lead-tracking-toggle">
                        <ChevronDown className={cn('size-3.5 transition-transform', open && 'rotate-180')} />
                        {open ? t('Hide tracking details') : t('Show tracking details')}
                    </button>
                    {open && (
                        <ul className="grid min-w-0 gap-1.5" data-test="lead-tracking">
                            {tracking.map(([k, v]) => (
                                <li key={k} className="grid min-w-0 grid-cols-[minmax(0,1fr)_auto] items-start gap-2 rounded-lg bg-muted/50 px-2 py-1.5">
                                    <div className="min-w-0">
                                        <p className="text-[11px] text-muted-foreground">{t(TRACKING_LABELS[k] ?? k)}</p>
                                        <p className="font-mono text-xs [overflow-wrap:anywhere] break-all">{v}</p>
                                    </div>
                                    <button type="button" onClick={() => copy(v)} className="rounded p-1 text-muted-foreground hover:bg-accent hover:text-foreground" aria-label={t('Copy :what', { what: t(TRACKING_LABELS[k] ?? k) })}>
                                        {copied === v ? <Check className="size-3.5 text-brand" /> : <Copy className="size-3.5" />}
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            )}
        </section>
    );
}
