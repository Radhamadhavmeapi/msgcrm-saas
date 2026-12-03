import { ApiReference } from '@/components/developer/api-reference';
import { DocsShell } from '@/components/docs/docs-shell';
import { useTrans } from '@/hooks/use-trans';

type Props = { spec: Record<string, any>; apiBase: string; events: string[]; backoff: number[]; brandName: string; loggedIn: boolean };

const human = (s: number) => (s >= 3600 ? `${s / 3600}h` : s >= 60 ? `${s / 60}m` : `${s}s`);

/** Public API reference (/docs/api): endpoints with code samples, authentication, webhooks and rate limits. */
export default function ApiDocs({ spec, apiBase, events, backoff, brandName, loggedIn }: Props) {
    const { t } = useTrans();
    const code = (s: string) => <code className="rounded bg-muted px-1.5 py-0.5 font-mono text-xs">{s}</code>;

    return (
        <DocsShell title={t('API reference')} description={t(':app REST API: send WhatsApp messages, manage contacts, campaigns, groups and chatbot flows.', { app: brandName })} active="api" loggedIn={loggedIn}>
            <div className="grid gap-1">
                <h1 className="text-3xl font-semibold tracking-tight">{t('API reference')}</h1>
                <p className="max-w-3xl text-muted-foreground">{t('Send WhatsApp messages, manage contacts, campaigns, groups and chatbot flows from your own software.')}</p>
            </div>
            <div className="grid gap-4 md:grid-cols-3" data-test="api-basics">
                <section className="grid content-start gap-2 rounded-2xl border bg-card/80 p-5 text-sm shadow-soft">
                    <h2 className="font-semibold">{t('Authentication')}</h2>
                    <p>{t('Create an API key in the app under Developer → API keys, then send it with every request:')}</p>
                    <p>{code('Authorization: Bearer msk_…')}</p>
                    <p className="text-muted-foreground">{t('Base URL')}: {code(apiBase)}</p>
                    <p className="text-muted-foreground">{t('Add an Idempotency-Key header to POST requests so retries never send twice.')}</p>
                </section>
                <section className="grid content-start gap-2 rounded-2xl border bg-card/80 p-5 text-sm shadow-soft" id="rate-limits">
                    <h2 className="font-semibold">{t('Rate limits')}</h2>
                    <p>{t('Each key allows 60 requests per minute by default (set per key). Plans also include a monthly call allowance.')}</p>
                    <p className="text-muted-foreground">{t('Every response carries :a and :b. Over the limit you get HTTP 429 with a Retry-After header.', { a: 'X-RateLimit-Limit', b: 'X-RateLimit-Remaining' })}</p>
                    <p className="text-muted-foreground">{t('Errors always look like :shape.', { shape: '{"error": {"code", "message"}}' })}</p>
                </section>
                <section className="grid content-start gap-2 rounded-2xl border bg-card/80 p-5 text-sm shadow-soft" id="webhooks">
                    <h2 className="font-semibold">{t('Webhooks')}</h2>
                    <p>{t('Add an endpoint under Developer → Webhooks and choose the events. We POST JSON and sign it:')}</p>
                    <p>{code('X-Webhook-Signature: t=<unix>,v1=<HMAC-SHA256(secret, "<t>.<body>")>')}</p>
                    <p className="text-muted-foreground">{t('Failed deliveries are retried after :times.', { times: backoff.map(human).join(', ') })}</p>
                    <div className="flex flex-wrap gap-1">{events.map((e) => <span key={e} className="rounded-full border px-2 py-0.5 font-mono text-[11px]">{e}</span>)}</div>
                </section>
            </div>
            <section className="grid gap-3">
                <h2 className="text-lg font-semibold">{t('Endpoints')}</h2>
                <ApiReference spec={spec} base={apiBase} />
            </section>
        </DocsShell>
    );
}
