/** Human label for a flow trigger. */
export function triggerLabel(tr: Record<string, any>, t: (k: string, r?: Record<string, string | number>) => string): string {
    switch (tr.type) {
        case 'keyword':
            return t('Keyword: :k', { k: (tr.keywords ?? []).join(', ') || '—' });
        case 'first_message':
            return t('First message from a new contact');
        case 'any_message':
            return t('Any message');
        case 'campaign_reply':
            return t('Reply to a campaign');
        case 'button_reply':
            return t('Button / list reply');
        case 'webhook':
            return t('Webhook');
        default:
            return '—';
    }
}
