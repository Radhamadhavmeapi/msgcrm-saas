import { Head, Link, router, useForm } from '@inertiajs/react';
import { BookOpen, Code2, Copy, KeyRound, Plus, RotateCcw, Send, Trash2, Webhook } from 'lucide-react';
import type { FormEvent } from 'react';
import { useMemo, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { relativeTime } from '@/components/numbers/number-card';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useClipboard } from '@/hooks/use-clipboard';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

type Key = { id: number; name: string; prefix: string; scopes: string[]; rate_limit: number; last_used_at: string | null; last_ip: string | null; revoked_at: string | null; created_at: string };
type Endpoint = { id: number; url: string; events: string[]; is_active: boolean; failures: number; last_success_at: string | null; last_failure_at: string | null };
type Delivery = { id: number; webhook_endpoint_id: number; event: string; status: string; attempts: number; response_code: number | null; response_body: string | null; created_at: string; payload: unknown };
type Props = {
    tab: 'keys' | 'webhooks' | 'docs';
    keys: Key[];
    scopes: string[];
    endpoints: Endpoint[];
    deliveries: Delivery[];
    events: string[];
    newKey: string | null;
    newSecret: string | null;
    apiBase: string;
    spec: Record<string, any> | null;
    usage: { calls_month: number; limit: number | null; allowed: boolean };
};

function Secret({ title, value, note }: { title: string; value: string; note: string }) {
    const { t } = useTrans();
    const [, copy] = useClipboard();

    return (
        <div className="grid gap-2 rounded-2xl border border-[color-mix(in_oklab,var(--primary)_45%,transparent)] bg-[color-mix(in_oklab,var(--primary)_8%,transparent)] p-4">
            <p className="text-sm font-medium">{title}</p>
            <div className="flex gap-2">
                <code className="flex-1 overflow-x-auto rounded-lg bg-card px-3 py-2 text-xs whitespace-nowrap">{value}</code>
                <Button size="icon" variant="outline" className="size-9 shrink-0" onClick={() => copy(value)} aria-label={t('Copy')}>
                    <Copy className="size-4" />
                </Button>
            </div>
            <p className="text-xs text-muted-foreground">{note}</p>
        </div>
    );
}

function samples(lang: string, base: string, method: string, path: string, body: Record<string, unknown> | null): string {
    const url = base + path.replace('{number}', '1').replace('{contact}', '42').replace('{message}', '1001').replace('{campaign}', '7').replace('{flow}', '3').replace('{group}', '5').replace('{tag}', 'vip');
    const json = body ? JSON.stringify(body, null, 2) : null;
    const key = 'msk_your_key_here';

    switch (lang) {
        case 'php':
            return `<?php\n$ch = curl_init('${url}');\ncurl_setopt_array($ch, [\n    CURLOPT_CUSTOMREQUEST => '${method}',\n    CURLOPT_RETURNTRANSFER => true,\n    CURLOPT_HTTPHEADER => [\n        'Authorization: Bearer ${key}',\n        'Content-Type: application/json',\n        'Idempotency-Key: ' . bin2hex(random_bytes(8)),\n    ],${json ? `\n    CURLOPT_POSTFIELDS => json_encode(${json.replace(/"([^"]+)":/g, "'$1' =>").replace(/\{/g, '[').replace(/\}/g, ']')}),` : ''}\n]);\n$response = json_decode(curl_exec($ch), true);`;
        case 'node':
            return `const res = await fetch('${url}', {\n  method: '${method}',\n  headers: {\n    Authorization: 'Bearer ${key}',\n    'Content-Type': 'application/json',\n    'Idempotency-Key': crypto.randomUUID(),\n  },${json ? `\n  body: JSON.stringify(${json}),` : ''}\n});\nconst data = await res.json();`;
        case 'python':
            return `import requests, uuid\n\nres = requests.${method.toLowerCase()}(\n    "${url}",\n    headers={"Authorization": "Bearer ${key}", "Idempotency-Key": str(uuid.uuid4())},${json ? `\n    json=${json.replace(/true/g, 'True').replace(/false/g, 'False').replace(/null/g, 'None')},` : ''}\n)\nprint(res.json())`;
        default:
            return `curl -X ${method} '${url}' \\\n  -H 'Authorization: Bearer ${key}' \\\n  -H 'Content-Type: application/json'${json ? ` \\\n  -d '${json.replace(/\n\s*/g, ' ')}'` : ''}`;
    }
}

const EXAMPLES: Record<string, Record<string, unknown>> = {
    'POST /messages': { number_id: 1, to: '+919876543210', type: 'text', text: 'Hi {{first_name|there}}, your order is ready!' },
    'POST /messages/bulk': { number_ids: [1], to: ['+919876543210', '+919812345678'], template_id: 12, min_delay: 10, max_delay: 30 },
    'POST /contacts': { phone: '+919876543210', name: 'Asha Rao', tags: ['vip'], custom_fields: { city: 'Pune' } },
    'PATCH /contacts/{contact}': { name: 'Asha R.', tags: ['vip', 'wholesale'] },
    'POST /contacts/{contact}/tags': { tags: ['diwali'] },
    'POST /groups/{group}/messages': { text: '{Good morning|Hello} everyone!' },
    'POST /campaigns': { name: 'Diwali offer', number_ids: [1, 2], template_id: 12, segment_id: 4 },
    'POST /flows/{flow}/trigger': { phone: '+919876543210', vars: { order: 'A123' } },
};

function Docs({ spec, base }: { spec: Record<string, any>; base: string }) {
    const { t } = useTrans();
    const [, copy] = useClipboard();
    const [lang, setLang] = useState('curl');
    const ops = useMemo(() => Object.entries(spec.paths as Record<string, Record<string, any>>).flatMap(([path, methods]) => Object.entries(methods).map(([m, op]) => ({ path, method: m.toUpperCase(), op }))), [spec]);
    const [sel, setSel] = useState(ops.findIndex((o) => o.path === '/messages'));
    const cur = ops[sel] ?? ops[0];
    const example = EXAMPLES[`${cur.method} ${cur.path}`] ?? null;
    const code = samples(lang, base, cur.method, cur.path, example);
    const props = cur.op.requestBody?.content?.['application/json']?.schema?.properties as Record<string, { type: string; description?: string }> | undefined;
    const required: string[] = cur.op.requestBody?.content?.['application/json']?.schema?.required ?? [];

    return (
        <div className="grid gap-6 lg:grid-cols-[280px_1fr]">
            <nav className="grid h-fit gap-0.5 rounded-2xl border bg-card/80 p-2" aria-label={t('Endpoints')}>
                {ops.map((o, i) => (
                    <button key={o.method + o.path} type="button" onClick={() => setSel(i)} className={cn('flex items-center gap-2 rounded-lg px-2 py-1.5 text-left text-xs', i === sel ? 'bg-accent font-medium' : 'hover:bg-accent/60')}>
                        <span className={cn('w-12 shrink-0 font-mono text-[10px] font-semibold', o.method === 'GET' ? 'text-[var(--tile-sky)]' : o.method === 'DELETE' ? 'text-destructive-foreground' : 'text-brand')}>{o.method}</span>
                        <span className="truncate font-mono">{o.path}</span>
                    </button>
                ))}
                <a href="/api/v1/openapi.json" target="_blank" rel="noreferrer" className="mt-2 px-2 text-xs text-brand underline">
                    openapi.json
                </a>
            </nav>
            <section className="grid content-start gap-4">
                <div>
                    <p className="font-mono text-sm">
                        <span className="font-semibold">{cur.method}</span> {base}
                        {cur.path}
                    </p>
                    <h2 className="mt-1 text-lg font-semibold">{cur.op.summary}</h2>
                    {cur.op['x-scope'] && <Badge variant="outline">{t('scope: :s', { s: cur.op['x-scope'] })}</Badge>}
                    {cur.op.description && <p className="mt-2 text-sm text-muted-foreground">{cur.op.description}</p>}
                </div>
                {props && (
                    <table className="w-full text-sm">
                        <thead className="text-xs text-muted-foreground">
                            <tr>
                                <th className="pb-1 text-left font-medium">{t('Field')}</th>
                                <th className="pb-1 text-left font-medium">{t('Type')}</th>
                                <th className="pb-1 text-left font-medium">{t('Description')}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {Object.entries(props).map(([k, v]) => (
                                <tr key={k} className="border-t align-top">
                                    <td className="py-1.5 pr-3 font-mono text-xs">
                                        {k}
                                        {required.includes(k) && <span className="text-destructive-foreground">*</span>}
                                    </td>
                                    <td className="py-1.5 pr-3 text-xs text-muted-foreground">{v.type}</td>
                                    <td className="py-1.5 text-xs">{v.description}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
                <div className="overflow-hidden rounded-2xl border bg-zinc-950 text-zinc-100">
                    <div className="flex items-center gap-1 border-b border-zinc-800 px-2 py-1.5">
                        {['curl', 'php', 'node', 'python'].map((l) => (
                            <button key={l} type="button" onClick={() => setLang(l)} className={cn('rounded-md px-2 py-0.5 text-xs', lang === l ? 'bg-zinc-800 font-medium' : 'text-zinc-400 hover:text-zinc-100')}>
                                {l === 'curl' ? 'cURL' : l === 'node' ? 'Node.js' : l === 'php' ? 'PHP' : 'Python'}
                            </button>
                        ))}
                        <Button size="icon" variant="ghost" className="ml-auto size-7 text-zinc-300 hover:bg-zinc-800" onClick={() => copy(code)} aria-label={t('Copy')}>
                            <Copy className="size-3.5" />
                        </Button>
                    </div>
                    <pre className="overflow-x-auto p-4 text-xs leading-relaxed">
                        <code>{code}</code>
                    </pre>
                </div>
                <div className="rounded-2xl border bg-card/80 p-4 text-sm">
                    <p className="font-medium">{t('Errors')}</p>
                    <pre className="mt-2 overflow-x-auto rounded-lg bg-muted p-3 text-xs">{'{ "error": { "code": "opted_out", "message": "This contact opted out of messages." } }'}</pre>
                    <p className="mt-2 text-xs text-muted-foreground">{t('Retries: send the same Idempotency-Key and you get the first response back instead of a duplicate message.')}</p>
                </div>
            </section>
        </div>
    );
}

export default function Developer(p: Props) {
    const { t, locale } = useTrans();
    const [creating, setCreating] = useState(false);
    const [hooking, setHooking] = useState(false);
    const keyForm = useForm({ name: '', scopes: ['messages.send', 'messages.read', 'numbers.read'] as string[], rate_limit: 60 });
    const hookForm = useForm({ url: '', events: ['message.incoming', 'message.status'] as string[], is_active: true });
    const tabs = [
        { id: 'keys', label: t('API keys'), icon: KeyRound },
        { id: 'webhooks', label: t('Webhooks'), icon: Webhook },
        { id: 'docs', label: t('API docs'), icon: BookOpen },
    ];

    return (
        <>
            <Head title={t('Developer')} />
            <PageBody>
                <PageHeader
                    icon={Code2}
                    tone="indigo"
                    title={t('Developer')}
                    description={t('Connect your own software: REST API with scoped keys, and signed webhooks for events.')}
                    stats={[
                        { label: t('API calls this month'), value: p.usage.calls_month.toLocaleString(), hint: p.usage.limit !== null ? t('of :limit', { limit: p.usage.limit.toLocaleString() }) : undefined },
                        { label: t('Active keys'), value: p.keys.filter((k) => !k.revoked_at).length },
                        { label: t('Webhooks'), value: p.endpoints.length },
                        { label: t('Failed deliveries'), value: p.deliveries.filter((d) => d.status === 'failed').length },
                    ]}
                />
                {!p.usage.allowed && <p className="rounded-xl bg-[color-mix(in_oklab,var(--tile-amber)_12%,transparent)] px-4 py-3 text-sm">{t('Your plan does not include API access. Keys can be created but requests are refused until you upgrade.')}</p>}
                <nav role="tablist" className="flex gap-1">
                    {tabs.map((x) => (
                        <Link key={x.id} href={`/developer/${x.id}`} role="tab" aria-selected={p.tab === x.id} preserveScroll className={cn('inline-flex h-9 items-center gap-2 rounded-xl px-3 text-sm', p.tab === x.id ? 'bg-[color-mix(in_oklab,var(--primary)_12%,transparent)] font-medium text-brand' : 'text-muted-foreground hover:bg-accent')}>
                            <x.icon className="size-4" />
                            {x.label}
                        </Link>
                    ))}
                </nav>

                {p.tab === 'keys' && (
                    <section className="grid gap-3">
                        {p.newKey && <Secret title={t('Your new API key')} value={p.newKey} note={t('Copy it now — it is shown only once. Store it like a password.')} />}
                        <div className="flex items-center justify-between gap-2">
                            <p className="text-sm text-muted-foreground">
                                {t('Base URL')}: <code className="rounded bg-muted px-1.5 py-0.5 text-xs">{p.apiBase}</code>
                            </p>
                            <Button variant="gradient" onClick={() => setCreating(true)}>
                                <Plus />
                                {t('New key')}
                            </Button>
                        </div>
                        {p.keys.length === 0 ? (
                            <EmptyState icon={KeyRound} title={t('No API keys yet')} description={t('Create a key with only the scopes your integration needs.')} />
                        ) : (
                            <ul className="grid gap-2">
                                {p.keys.map((k) => (
                                    <li key={k.id} className={cn('flex flex-wrap items-center gap-3 rounded-2xl border bg-card/80 p-4 shadow-soft', k.revoked_at && 'opacity-60')}>
                                        <div className="min-w-0 flex-1">
                                            <p className="flex items-center gap-2 font-medium">
                                                {k.name}
                                                <code className="text-xs text-muted-foreground">msk_{k.prefix}_…</code>
                                                {k.revoked_at && <Badge variant="destructive">{t('Revoked')}</Badge>}
                                            </p>
                                            <p className="mt-1 flex flex-wrap gap-1">
                                                {k.scopes.map((s) => (
                                                    <Badge key={s} variant="outline" className="font-mono text-[10px]">
                                                        {s}
                                                    </Badge>
                                                ))}
                                            </p>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                {t(':n requests/min', { n: k.rate_limit })} · {k.last_used_at ? t('last used :when from :ip', { when: relativeTime(k.last_used_at, locale) ?? '', ip: k.last_ip ?? '—' }) : t('never used')}
                                            </p>
                                        </div>
                                        {!k.revoked_at && (
                                            <Button variant="outline" size="sm" onClick={() => confirm(t('Revoke ":name"? Apps using it stop working immediately.', { name: k.name })) && router.post(`/developer/keys/${k.id}/revoke`, {}, { preserveScroll: true })}>
                                                {t('Revoke')}
                                            </Button>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                )}

                {p.tab === 'webhooks' && (
                    <section className="grid gap-3">
                        {p.newSecret && <Secret title={t('Signing secret')} value={p.newSecret} note={t('Verify X-MsgCRM-Signature: t=<time>,v1=HMAC-SHA256(secret, "<time>.<raw body>"). Shown once.')} />}
                        <div className="flex justify-end">
                            <Button variant="gradient" onClick={() => setHooking(true)}>
                                <Plus />
                                {t('New webhook')}
                            </Button>
                        </div>
                        {p.endpoints.length === 0 ? (
                            <EmptyState icon={Webhook} title={t('No webhooks yet')} description={t('Get incoming messages, delivery receipts and more pushed to your server in real time.')} />
                        ) : (
                            p.endpoints.map((e) => (
                                <div key={e.id} className="flex flex-wrap items-center gap-3 rounded-2xl border bg-card/80 p-4 shadow-soft">
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate font-mono text-sm">{e.url}</p>
                                        <p className="mt-1 flex flex-wrap gap-1">
                                            {e.events.map((ev) => (
                                                <Badge key={ev} variant="outline" className="font-mono text-[10px]">
                                                    {ev}
                                                </Badge>
                                            ))}
                                        </p>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {e.last_success_at ? t('last success :when', { when: relativeTime(e.last_success_at, locale) ?? '' }) : t('no successful delivery yet')}
                                            {e.failures > 0 && ` · ${t(':n failures in a row', { n: e.failures })}`}
                                        </p>
                                    </div>
                                    <Button variant="outline" size="sm" onClick={() => router.post(`/developer/webhooks/${e.id}/ping`, {}, { preserveScroll: true })}>
                                        <Send className="size-3.5" />
                                        {t('Send test')}
                                    </Button>
                                    <Button variant="ghost" size="icon" className="size-8" onClick={() => confirm(t('Delete this webhook?')) && router.delete(`/developer/webhooks/${e.id}`, { preserveScroll: true })} aria-label={t('Delete')}>
                                        <Trash2 className="size-4" />
                                    </Button>
                                </div>
                            ))
                        )}
                        {p.deliveries.length > 0 && (
                            <div className="overflow-hidden rounded-2xl border bg-card/80">
                                <table className="w-full text-sm">
                                    <thead className="bg-surface-2/80 text-xs text-muted-foreground">
                                        <tr>
                                            <th className="px-3 py-2 text-left font-medium">{t('Event')}</th>
                                            <th className="px-3 py-2 text-left font-medium">{t('Status')}</th>
                                            <th className="px-3 py-2 text-left font-medium">{t('Response')}</th>
                                            <th className="px-3 py-2 text-left font-medium">{t('When')}</th>
                                            <th />
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {p.deliveries.map((d) => (
                                            <tr key={d.id} className="border-t">
                                                <td className="px-3 py-2 font-mono text-xs">{d.event}</td>
                                                <td className="px-3 py-2">
                                                    <Badge variant={d.status === 'success' ? 'brand' : d.status === 'failed' ? 'destructive' : 'outline'}>{d.status}</Badge>
                                                    {d.attempts > 1 && <span className="ml-1 text-xs text-muted-foreground">×{d.attempts}</span>}
                                                </td>
                                                <td className="max-w-56 truncate px-3 py-2 text-xs text-muted-foreground" title={d.response_body ?? ''}>
                                                    {d.response_code ?? '—'} {d.response_body}
                                                </td>
                                                <td className="px-3 py-2 text-xs text-muted-foreground">{relativeTime(d.created_at, locale)}</td>
                                                <td className="px-3 py-2 text-right">
                                                    <Button size="sm" variant="ghost" onClick={() => router.post(`/developer/deliveries/${d.id}/replay`, {}, { preserveScroll: true })}>
                                                        <RotateCcw className="size-3.5" />
                                                        {t('Replay')}
                                                    </Button>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </section>
                )}

                {p.tab === 'docs' && p.spec && <Docs spec={p.spec} base={p.apiBase} />}
            </PageBody>

            <Dialog open={creating} onOpenChange={setCreating}>
                <DialogContent className="rounded-2xl sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>{t('New API key')}</DialogTitle>
                        <DialogDescription>{t('Give it only what it needs. You can revoke it anytime.')}</DialogDescription>
                    </DialogHeader>
                    <form
                        className="grid gap-4"
                        onSubmit={(e: FormEvent) => {
                            e.preventDefault();
                            keyForm.post('/developer/keys', { preserveScroll: true, onSuccess: () => { keyForm.reset(); setCreating(false); } });
                        }}
                    >
                        <div className="grid gap-1.5">
                            <Label htmlFor="k-name">{t('Name')}</Label>
                            <Input id="k-name" value={keyForm.data.name} onChange={(e) => keyForm.setData('name', e.target.value)} placeholder={t('e.g. Website orders')} required />
                            <InputError message={keyForm.errors.name} />
                        </div>
                        <fieldset className="grid grid-cols-2 gap-2">
                            <legend className="mb-1 text-sm font-medium">{t('Scopes')}</legend>
                            {p.scopes.map((s) => (
                                <label key={s} className="flex items-center gap-2 font-mono text-xs">
                                    <Checkbox checked={keyForm.data.scopes.includes(s)} onCheckedChange={(v) => keyForm.setData('scopes', v ? [...keyForm.data.scopes, s] : keyForm.data.scopes.filter((x) => x !== s))} />
                                    {s}
                                </label>
                            ))}
                        </fieldset>
                        <div className="grid gap-1.5">
                            <Label htmlFor="k-rl">{t('Requests per minute')}</Label>
                            <Input id="k-rl" type="number" min={1} max={600} value={keyForm.data.rate_limit} onChange={(e) => keyForm.setData('rate_limit', Number(e.target.value))} />
                        </div>
                        <DialogFooter>
                            <Button type="submit" variant="gradient" disabled={keyForm.processing || !keyForm.data.scopes.length}>
                                {t('Create key')}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={hooking} onOpenChange={setHooking}>
                <DialogContent className="rounded-2xl sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>{t('New webhook')}</DialogTitle>
                        <DialogDescription>{t('We POST JSON to your URL and retry failures for about 14 hours.')}</DialogDescription>
                    </DialogHeader>
                    <form
                        className="grid gap-4"
                        onSubmit={(e: FormEvent) => {
                            e.preventDefault();
                            hookForm.post('/developer/webhooks', { preserveScroll: true, onSuccess: () => { hookForm.reset(); setHooking(false); } });
                        }}
                    >
                        <div className="grid gap-1.5">
                            <Label htmlFor="h-url">{t('URL (https)')}</Label>
                            <Input id="h-url" type="url" value={hookForm.data.url} onChange={(e) => hookForm.setData('url', e.target.value)} placeholder="https://example.com/hooks/whatsapp" required />
                            <InputError message={hookForm.errors.url} />
                        </div>
                        <fieldset className="grid grid-cols-2 gap-2">
                            <legend className="mb-1 text-sm font-medium">{t('Events')}</legend>
                            {p.events.map((ev) => (
                                <label key={ev} className="flex items-center gap-2 font-mono text-xs">
                                    <Checkbox checked={hookForm.data.events.includes(ev)} onCheckedChange={(v) => hookForm.setData('events', v ? [...hookForm.data.events, ev] : hookForm.data.events.filter((x) => x !== ev))} />
                                    {ev}
                                </label>
                            ))}
                        </fieldset>
                        <DialogFooter>
                            <Button type="submit" variant="gradient" disabled={hookForm.processing || !hookForm.data.events.length}>
                                {t('Create webhook')}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}

Developer.layout = { breadcrumbs: [{ title: 'Developer', href: '/developer' }] };
