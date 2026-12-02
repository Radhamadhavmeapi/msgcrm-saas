import { Copy } from 'lucide-react';
import { useMemo, useState } from 'react';
import { EXAMPLES, samples } from '@/components/developer/samples';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useClipboard } from '@/hooks/use-clipboard';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

/** Endpoint list + request fields + code samples (cURL, PHP, Node.js, Python). Used in the app and the public docs. */
export function ApiReference({ spec, base }: { spec: Record<string, any>; base: string }) {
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
