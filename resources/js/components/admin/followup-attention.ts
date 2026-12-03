/** "Needs attention · Follow-ups" lines, shared by the admin dashboard card and the Follow-ups page header. */
export type FollowupAttention = {
    trials_ending: number;
    not_connected: number;
    trial_ended: number;
    payment_pending: number;
    renewal_due: number;
    leads_uncontacted: number;
    due_today: number;
};

type T = (key: string, replace?: Record<string, string | number>) => string;

export type AttentionLine = {
    key: keyof FollowupAttention;
    count: number;
    text: string;
    /** Query for /admin/followups that shows these people. */
    query: Record<string, string | string[]>;
};

/** Query string for a line's query (stages as stages[]=…, the way Laravel reads arrays). */
export function attentionHref(query: AttentionLine['query']): string {
    const q = new URLSearchParams();
    for (const [k, v] of Object.entries(query)) {
        for (const item of Array.isArray(v) ? v : [v]) {
            q.append(Array.isArray(v) ? `${k}[]` : k, item);
        }
    }

    return `/admin/followups?${q.toString()}`;
}

/** Only the non-zero lines, in the order a salesperson should work them. */
export function attentionLines(a: FollowupAttention, t: T): AttentionLine[] {
    const lines: AttentionLine[] = [
        {
            key: 'trials_ending',
            count: a.trials_ending,
            text: t(':n trials ending in 2 days', { n: a.trials_ending }),
            query: { stages: ['trial_active'] },
        },
        {
            key: 'payment_pending',
            count: a.payment_pending,
            text: t(':n payments pending or failed', { n: a.payment_pending }),
            query: { stages: ['payment_pending'] },
        },
        {
            key: 'trial_ended',
            count: a.trial_ended,
            text: t(':n trials ended without a plan', { n: a.trial_ended }),
            query: { stages: ['trial_ended'] },
        },
        {
            key: 'renewal_due',
            count: a.renewal_due,
            text: t(':n renewals due in 7 days', { n: a.renewal_due }),
            query: { stages: ['renewal_due'] },
        },
        {
            key: 'not_connected',
            count: a.not_connected,
            text: t(':n never connected WhatsApp', { n: a.not_connected }),
            query: { stages: ['wa_not_connected'] },
        },
        {
            key: 'leads_uncontacted',
            count: a.leads_uncontacted,
            text: t(':n new leads not contacted yet', {
                n: a.leads_uncontacted,
            }),
            query: { contacted: 'never', stages: ['lead_new'] },
        },
        {
            key: 'due_today',
            count: a.due_today,
            text: t(':n due a follow-up today', { n: a.due_today }),
            query: { contacted: '3d' },
        },
    ];

    return lines.filter((l) => l.count > 0);
}
