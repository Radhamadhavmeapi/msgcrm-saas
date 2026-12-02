import { router } from '@inertiajs/react';
import { AlertTriangle, Copy, Loader2, Play, Send } from 'lucide-react';
import { useMemo, useState } from 'react';
import { EXAMPLES, samples } from '@/components/developer/samples';
import { EmptyState } from '@/components/empty-state';
import { relativeTime } from '@/components/numbers/number-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useClipboard } from '@/hooks/use-clipboard';
import { useTrans } from '@/hooks/use-trans';
import { postJson } from '@/lib/http';
import { cn } from '@/lib/utils';

export type ApiKeyRow = { id: number; name: string; prefix: string; scopes: string[]; revoked_at: string | null };
type Num = { id: number; name: string | null; phone: string | null; status: string };
type Op = { path: string; method: string; op: Record<string, any> };

const methodTone = (m: string) => (m === 'GET' ? 'text-[var(--tile-sky)]' : m === 'DELETE' ? 'text-destructive-foreground' : 'text-brand');
const statusTone = (s: number) => (s >= 500 || s === 0 ? 'danger' : s >= 400 ? 'warning' : 'success');

function CodeBlock({ code }: { code: string }) {
    const { t } = useTrans();
    const [, copy] = useClipboard();

    return (
        <div className="relative">
            <pre className="max-h-80 overflow-auto rounded-xl bg-[#0b1220] p-4 text-xs leading-relaxed text-slate-100">{code}</pre>
            <Button size="icon" variant="ghost" className="absolute top-2 right-2 size-7 text-slate-300 hover:text-white" onClick={() => copy(code)} aria-label={t('Copy')}>
                <Copy className="size-3.5" />
            </Button>
        </div>
    );
}

/** API Playground: pick an endpoint, key and number, send a real request, see status/JSON/timing + code. */
export function Playground({ spec, keys, numbers, base }: { spec: Record<string, any>; keys: ApiKeyRow[]; numbers: Num[]; base: string }) {
    const { t } = useTrans();
    const ops: Op[] = useMemo(() => Object.entries(spec.paths as Record<string, Record<string, any>>).flatMap(([path, methods]) => Object.entries(methods).map(([m, op]) => ({ path, method: m.toUpperCase(), op }))), [spec]);
    const active = keys.filter((k) => !k.revoked_at);
    const [sel, setSel] = useState(Math.max(0, ops.findIndex((o) => o.path === '/me')));
    const [keyId, setKeyId] = useState(active[0] ? String(active[0].id) : '');
    const [numberId, setNumberId] = useState(numbers.find((n) => n.status === 'connected')?.id ?? numbers[0]?.id ?? 1);
    const [params, setParams] = useState<Record<string, string>>({});
    const [query, setQuery] = useState('');
    const cur = ops[sel] ?? ops[0];
    const withNumber = (body: Record<string, unknown> | null) => (body ? JSON.parse(JSON.stringify(body).replace(/"number_id":\s*\d+/g, `"number_id":${numberId}`).replace(/"number_ids":\s*\[[^\]]*\]/g, `"number_ids":[${numberId}]`)) : null);
    const [body, setBody] = useState(() => JSON.stringify(withNumber(EXAMPLES[`${cur.method} ${cur.path}`] ?? null) ?? {}, null, 2));
    const [lang, setLang] = useState('curl');
    const [busy, setBusy] = useState(false);
    const [result, setResult] = useState<{ status: number; duration_ms: number; headers: Record<string, string>; body: unknown } | null>(null);
    const [error, setError] = useState<string | null>(null);

    const pick = (i: number) => {
        setSel(i);
        setResult(null);
        setError(null);
        setParams({});
        setQuery('');
        setBody(JSON.stringify(withNumber(EXAMPLES[`${ops[i].method} ${ops[i].path}`] ?? null) ?? {}, null, 2));
    };
    const pathParams = [...cur.path.matchAll(/\{(\w+)\}/g)].map((m) => m[1]);
    const resolved = cur.path.replace(/\{(\w+)\}/g, (_, p: string) => (p === 'number' ? String(numberId) : params[p] || `{${p}}`));
    const hasBody = cur.method === 'POST' || cur.method === 'PATCH';
    let parsed: Record<string, unknown> | null = null;
    let bodyError: string | null = null;
    if (hasBody) {
        try {
            parsed = JSON.parse(body || '{}');
        } catch {
            bodyError = t('Body is not valid JSON.');
        }
    }
    const key = active.find((k) => String(k.id) === keyId);
    const scope = cur.op['x-scope'] as string | undefined;
    const missingScope = !!(key && scope && !key.scopes.includes(scope));
    const unresolved = /\{\w+\}/.test(resolved);
    const queryObj = Object.fromEntries(new URLSearchParams(query.replace(/^\?/, '')));
    const code = samples(lang, base, cur.method, resolved + (query ? `?${query.replace(/^\?/, '')}` : ''), hasBody ? parsed : null, key ? `msk_${key.prefix}_…` : undefined);

    const send = async () => {
        setBusy(true);
        setError(null);
        const res = await postJson<{ status: number; duration_ms: number; headers: Record<string, string>; body: unknown }>('/developer/playground', {
            key_id: Number(keyId),
            method: cur.method,
            path: resolved,
            query: cur.method === 'GET' && query ? queryObj : null,
            body: hasBody ? parsed : null,
        });
        setBusy(false);
        if (res.ok) {
            setResult(res.data);
        } else {
            setError(res.data.message ?? t('Request failed.'));
        }
    };

    if (active.length === 0) {
        return <EmptyState icon={Play} title={t('Create an API key first')} description={t('The playground sends requests as one of your keys, with its scopes and limits.')} action={<Button onClick={() => router.visit('/developer/keys')}>{t('Go to API keys')}</Button>} />;
    }

    return (
        <div className="grid gap-6 lg:grid-cols-[260px_minmax(0,1fr)]">
            <nav className="grid h-fit gap-0.5 rounded-2xl border bg-card/80 p-2" aria-label={t('Endpoints')}>
                {ops.map((o, i) => (
                    <button key={o.method + o.path} type="button" onClick={() => pick(i)} aria-current={i === sel ? 'page' : undefined} className="nav-item flex items-center gap-2 rounded-lg px-2 py-1.5 text-left text-xs">
                        <span className={cn('w-12 shrink-0 font-mono text-[10px] font-semibold', methodTone(o.method))}>{o.method}</span>
                        <span className="truncate font-mono">{o.path}</span>
                    </button>
                ))}
            </nav>
            <section className="grid min-w-0 content-start gap-4">
                <div className="grid gap-1">
                    <p className="font-mono text-sm break-all">
                        <span className={cn('font-semibold', methodTone(cur.method))}>{cur.method}</span> {base}
                        {resolved}
                    </p>
                    <p className="text-sm text-muted-foreground">{cur.op.summary}</p>
                </div>
                <div className="grid gap-4 rounded-2xl border bg-card/80 p-4 sm:grid-cols-2">
                    <div className="grid gap-2">
                        <Label>{t('API key')}</Label>
                        <Select value={keyId} onValueChange={setKeyId}>
                            <SelectTrigger aria-label={t('API key')}>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {active.map((k) => (
                                    <SelectItem key={k.id} value={String(k.id)}>
                                        {k.name} · msk_{k.prefix}…
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        {missingScope && <p className="text-xs text-destructive-foreground">{t('This key lacks the ":scope" scope: the API will answer 403.', { scope: scope ?? '' })}</p>}
                    </div>
                    <div className="grid gap-2">
                        <Label>{t('Number')}</Label>
                        <Select value={String(numberId)} onValueChange={(v) => { setNumberId(Number(v)); setBody((b) => b.replace(/"number_id":\s*\d+/g, `"number_id": ${v}`).replace(/"number_ids":\s*\[[^\]]*\]/g, `"number_ids": [${v}]`)); }}>
                            <SelectTrigger aria-label={t('Number')}>
                                <SelectValue placeholder={t('No numbers')} />
                            </SelectTrigger>
                            <SelectContent>
                                {numbers.map((n) => (
                                    <SelectItem key={n.id} value={String(n.id)}>
                                        #{n.id} · {n.name || n.phone || t('Number')} ({t(`status.${n.status}`)})
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                    {pathParams.filter((p) => p !== 'number').map((p) => (
                        <div key={p} className="grid gap-2">
                            <Label htmlFor={`pp-${p}`}>{`{${p}}`}</Label>
                            <Input id={`pp-${p}`} value={params[p] ?? ''} onChange={(e) => setParams((x) => ({ ...x, [p]: e.target.value.replace(/[^\w-]/g, '') }))} placeholder={t('ID')} />
                        </div>
                    ))}
                    {cur.method === 'GET' && (
                        <div className="grid gap-2 sm:col-span-2">
                            <Label htmlFor="pg-query">{t('Query string (optional)')}</Label>
                            <Input id="pg-query" value={query} onChange={(e) => setQuery(e.target.value)} placeholder="search=asha&per_page=10" className="font-mono text-xs" />
                        </div>
                    )}
                    {hasBody && (
                        <div className="grid gap-2 sm:col-span-2">
                            <Label htmlFor="pg-body">{t('JSON body')}</Label>
                            <Textarea id="pg-body" rows={8} value={body} onChange={(e) => setBody(e.target.value)} className="font-mono text-xs" spellCheck={false} />
                            {bodyError && <p className="text-xs text-destructive-foreground">{bodyError}</p>}
                        </div>
                    )}
                    <div className="flex flex-wrap items-center gap-3 sm:col-span-2">
                        <Button variant="gradient" onClick={send} disabled={busy || !keyId || !!bodyError || unresolved}>
                            {busy ? <Loader2 className="animate-spin" /> : <Send />}
                            {t('Send request')}
                        </Button>
                        {cur.method !== 'GET' && (
                            <span className="flex items-center gap-1.5 text-xs text-muted-foreground">
                                <AlertTriangle className="size-3.5 text-warning" />
                                {t('Real request: messages are really sent and data really changes.')}
                            </span>
                        )}
                    </div>
                </div>
                {error && <p className="rounded-xl bg-destructive/10 px-4 py-3 text-sm">{error}</p>}
                {result && (
                    <div className="grid gap-2 rounded-2xl border bg-card/80 p-4" aria-live="polite">
                        <div className="flex flex-wrap items-center gap-2 text-sm">
                            <Badge variant={statusTone(result.status)}>HTTP {result.status}</Badge>
                            <span className="tabular text-muted-foreground">{result.duration_ms} ms</span>
                            {Object.entries(result.headers).map(([h, v]) => (
                                <span key={h} className="font-mono text-[11px] text-muted-foreground">
                                    {h}: {v}
                                </span>
                            ))}
                        </div>
                        <CodeBlock code={typeof result.body === 'string' ? result.body : JSON.stringify(result.body, null, 2)} />
                    </div>
                )}
                <div className="grid gap-2">
                    <div role="tablist" className="flex gap-1">
                        {['curl', 'php', 'node', 'python'].map((l) => (
                            <button key={l} type="button" role="tab" aria-selected={lang === l} onClick={() => setLang(l)} className="nav-item nav-tab rounded-lg px-3 py-1.5 text-xs text-muted-foreground">
                                {l === 'curl' ? 'cURL' : l === 'php' ? 'PHP' : l === 'node' ? 'Node.js' : 'Python'}
                            </button>
                        ))}
                    </div>
                    <CodeBlock code={code} />
                    <p className="text-xs text-muted-foreground">{t('Replace msk_…_… with the full key you copied when you created it (keys are stored hashed and cannot be shown again).')}</p>
                </div>
            </section>
        </div>
    );
}

type Log = { id: number; api_key_id: number; method: string; path: string; status: number; duration_ms: number; error_code: string | null; ip: string | null; source: string; created_at: string };

/** Last 100 API calls per key with status, timing and error code. */
export function RequestLog({ logs, keys, keyId }: { logs: Log[]; keys: ApiKeyRow[]; keyId: number | null }) {
    const { t, locale } = useTrans();
    const name = Object.fromEntries(keys.map((k) => [k.id, `${k.name} · ${k.prefix}`]));

    return (
        <section className="grid gap-3">
            <div className="flex flex-wrap items-center gap-2">
                <span className="text-sm text-muted-foreground">{t('Key')}:</span>
                {[{ id: null as number | null, label: t('All keys') }, ...keys.map((k) => ({ id: k.id as number | null, label: `${k.name} · ${k.prefix}` }))].map((k) => (
                    <button key={String(k.id)} type="button" aria-current={keyId === k.id ? 'page' : undefined} onClick={() => router.get('/developer/logs', k.id ? { key: k.id } : {}, { preserveScroll: true })} className="nav-item rounded-full border px-3 py-1 text-xs text-muted-foreground">
                        {k.label}
                    </button>
                ))}
                <span className="ml-auto text-xs text-muted-foreground">{t('Newest :n calls per key are kept.', { n: 100 })}</span>
            </div>
            {logs.length === 0 ? (
                <EmptyState icon={Play} title={t('No API calls yet')} description={t('Calls made with your keys (and from the playground) appear here with status and timing.')} />
            ) : (
                <div className="overflow-x-auto rounded-2xl border bg-card/80">
                    <table className="w-full min-w-[44rem] text-sm">
                        <thead className="text-xs text-muted-foreground">
                            <tr className="border-b">
                                <th className="px-3 py-2 text-left font-medium">{t('When')}</th>
                                <th className="px-3 py-2 text-left font-medium">{t('Key')}</th>
                                <th className="px-3 py-2 text-left font-medium">{t('Request')}</th>
                                <th className="px-3 py-2 text-left font-medium">{t('Status')}</th>
                                <th className="px-3 py-2 text-right font-medium">{t('Time')}</th>
                                <th className="px-3 py-2 text-left font-medium">{t('Source')}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {logs.map((l) => (
                                <tr key={l.id} className="border-t">
                                    <td className="px-3 py-2 whitespace-nowrap text-muted-foreground" title={l.created_at}>{relativeTime(l.created_at, locale)}</td>
                                    <td className="max-w-40 truncate px-3 py-2">{name[l.api_key_id] ?? `#${l.api_key_id}`}</td>
                                    <td className="max-w-72 truncate px-3 py-2 font-mono text-xs">
                                        <span className={cn('font-semibold', methodTone(l.method))}>{l.method}</span> {l.path}
                                    </td>
                                    <td className="px-3 py-2">
                                        <Badge variant={statusTone(l.status)}>{l.status}</Badge> {l.error_code && <span className="font-mono text-[11px] text-muted-foreground">{l.error_code}</span>}
                                    </td>
                                    <td className="px-3 py-2 text-right tabular">{l.duration_ms} ms</td>
                                    <td className="px-3 py-2">
                                        <Badge variant="muted">{l.source === 'playground' ? t('Playground') : 'API'}</Badge>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </section>
    );
}

type TestResult = { status: number; duration_ms: number; url: string; response_body?: string; response_headers?: Record<string, string>; error?: string; request_headers: Record<string, string>; payload: unknown; secret: string | null };

/** Send a signed sample event to a saved endpoint or any public URL and show what came back. */
export function WebhookTester({ endpoints, events }: { endpoints: { id: number; url: string }[]; events: string[] }) {
    const { t } = useTrans();
    const [target, setTarget] = useState(endpoints[0] ? String(endpoints[0].id) : 'custom');
    const [url, setUrl] = useState('');
    const [event, setEvent] = useState('message.incoming');
    const [busy, setBusy] = useState(false);
    const [result, setResult] = useState<TestResult | null>(null);
    const [error, setError] = useState<string | null>(null);

    const send = async () => {
        setBusy(true);
        setError(null);
        setResult(null);
        const res = await postJson<TestResult & { error?: string }>('/developer/webhooks/test', target === 'custom' ? { url, event } : { endpoint_id: Number(target), event });
        setBusy(false);
        res.ok ? setResult(res.data) : setError(res.data.error ?? res.data.message ?? t('Request failed.'));
    };

    return (
        <section className="grid gap-4">
            <div className="grid gap-4 rounded-2xl border bg-card/80 p-4 sm:grid-cols-3">
                <div className="grid gap-2">
                    <Label>{t('Send to')}</Label>
                    <Select value={target} onValueChange={setTarget}>
                        <SelectTrigger aria-label={t('Send to')}>
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {endpoints.map((e) => (
                                <SelectItem key={e.id} value={String(e.id)}>
                                    {e.url}
                                </SelectItem>
                            ))}
                            <SelectItem value="custom">{t('Another URL…')}</SelectItem>
                        </SelectContent>
                    </Select>
                </div>
                <div className="grid gap-2">
                    <Label>{t('Event')}</Label>
                    <Select value={event} onValueChange={setEvent}>
                        <SelectTrigger aria-label={t('Event')}>
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {['ping', ...events].map((e) => (
                                <SelectItem key={e} value={e}>
                                    {e}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
                {target === 'custom' && (
                    <div className="grid gap-2">
                        <Label htmlFor="wt-url">{t('URL')}</Label>
                        <Input id="wt-url" type="url" value={url} onChange={(e) => setUrl(e.target.value)} placeholder="https://example.com/hooks/msgcrm" />
                    </div>
                )}
                <div className="flex items-center gap-3 sm:col-span-3">
                    <Button variant="gradient" onClick={send} disabled={busy || (target === 'custom' && !url)}>
                        {busy ? <Loader2 className="animate-spin" /> : <Send />}
                        {t('Send test event')}
                    </Button>
                    <span className="text-xs text-muted-foreground">{t('Signed like real deliveries (X-MsgCRM-Signature) and marked "test": true. Not stored in the delivery log.')}</span>
                </div>
            </div>
            {error && <p className="rounded-xl bg-destructive/10 px-4 py-3 text-sm">{error}</p>}
            {result && (
                <div className="grid gap-3 rounded-2xl border bg-card/80 p-4" aria-live="polite">
                    <div className="flex flex-wrap items-center gap-2 text-sm">
                        <Badge variant={statusTone(result.status)}>{result.status ? `HTTP ${result.status}` : t('No response')}</Badge>
                        <span className="tabular text-muted-foreground">{result.duration_ms} ms</span>
                        <span className="truncate font-mono text-xs text-muted-foreground">{result.url}</span>
                    </div>
                    {result.error && <p className="text-sm text-destructive-foreground">{result.error}</p>}
                    {result.secret && <p className="text-xs text-muted-foreground">{t('One-off signing secret for this test: :s', { s: result.secret })}</p>}
                    <div className="grid gap-3 lg:grid-cols-2">
                        <div className="grid min-w-0 gap-1">
                            <p className="text-xs font-medium text-muted-foreground">{t('Response body')}</p>
                            <CodeBlock code={result.response_body || '—'} />
                        </div>
                        <div className="grid min-w-0 gap-1">
                            <p className="text-xs font-medium text-muted-foreground">{t('What we sent')}</p>
                            <CodeBlock code={Object.entries(result.request_headers).map(([h, v]) => `${h}: ${v}`).join('\n') + '\n\n' + JSON.stringify(result.payload, null, 2)} />
                        </div>
                    </div>
                </div>
            )}
        </section>
    );
}
