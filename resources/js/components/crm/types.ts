export type StageRef = { id: number; name: string; color: string; probability: number; type: 'open' | 'won' | 'lost' };
export type Member = { id: number; name: string };
export type TagRef = { id: number; name: string; color: string };
export type DealCard = {
    id: number;
    title: string;
    value: number;
    weighted: number;
    currency: string;
    pipeline_id: number;
    stage_id: number;
    stage: { id: number; name: string; color: string; type: string } | null;
    status: 'open' | 'won' | 'lost';
    probability: number;
    expected_close_on: string | null;
    owner: Member | null;
    source: string | null;
    close_reason: string | null;
    contact: { id: number; name: string | null; phone: string; score: number; last_message_at: string | null } | null;
    tags: TagRef[];
    overdue_tasks: number;
    open_tasks: number;
    created_at: string | null;
    closed_at: string | null;
};
export type PipelineShared = {
    pipelines: { id: number; name: string; is_default: boolean }[];
    pipeline: { id: number; name: string; stages: StageRef[] };
    members: Member[];
    tags: TagRef[];
    sources: string[];
    currency: string;
    reasons: { won: string[]; lost: string[] };
    products: { id: number; name: string; sku: string | null; price: number; tax_rate: number }[];
    templates: { id: number; name: string; type: string }[];
    numbers: { id: number; name: string | null; phone: string | null; status: string }[];
};
export type TaskCard = { id: number; title: string; notes: string | null; due_at: string | null; done: boolean; overdue: boolean; assignee: Member | null; contact_id: number | null; deal_id: number | null; contact?: { id: number; name: string | null; phone: string } | null; deal?: { id: number; title: string } | null };

/** ₹1,23,456 (Indian grouping for INR), compact for big numbers when asked. */
export function money(value: number, currency = 'INR', compact = false): string {
    try {
        return new Intl.NumberFormat(currency === 'INR' ? 'en-IN' : 'en', { style: 'currency', currency, maximumFractionDigits: compact || Number.isInteger(value) ? 0 : 2, notation: compact && Math.abs(value) >= 100000 ? 'compact' : 'standard' }).format(value || 0);
    } catch {
        return `${currency} ${Math.round(value || 0).toLocaleString()}`;
    }
}

export const SOURCE_LABELS: Record<string, string> = {
    whatsapp: 'WhatsApp', link: 'Click-to-chat link', qr: 'QR code', widget: 'Website widget', form: 'Chat form', campaign: 'Campaign', api: 'API',
    import: 'Import', group: 'WhatsApp group', manual: 'Added by hand', referral: 'Referral', website: 'Website', other: 'Other', incoming: 'WhatsApp',
};
