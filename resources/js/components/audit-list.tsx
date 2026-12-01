import { useTrans } from '@/hooks/use-trans';

export type AuditEntry = {
    id: number;
    action: string;
    actor: { name: string; email: string } | null;
    impersonator: { name: string; email: string } | null;
    subject: string | null;
    workspace_id: number | null;
    metadata: Record<string, unknown> | null;
    ip: string | null;
    created_at: string | null;
};

export function AuditList({ entries, showMeta = false }: { entries: AuditEntry[]; showMeta?: boolean }) {
    const { t, locale } = useTrans();
    const fmt = (iso: string | null) =>
        iso ? new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(iso)) : '';

    if (entries.length === 0) {
        return <p className="py-6 text-center text-sm text-muted-foreground">{t('No activity yet.')}</p>;
    }

    return (
        <ul className="divide-y">
            {entries.map((e) => (
                <li key={e.id} className="grid gap-1 py-3 sm:grid-cols-[11rem_1fr] sm:gap-4">
                    <span className="text-xs text-muted-foreground tabular-nums">{fmt(e.created_at)}</span>
                    <div className="min-w-0 space-y-0.5">
                        <p className="text-sm">
                            <code className="rounded bg-muted px-1.5 py-0.5 font-mono text-xs">{e.action}</code>{' '}
                            {e.subject && <span className="text-muted-foreground">{e.subject}</span>}
                        </p>
                        <p className="truncate text-xs text-muted-foreground">
                            {e.actor ? `${e.actor.name} <${e.actor.email}>` : t('System')}
                            {e.impersonator && ` · ${t('impersonated by :name', { name: e.impersonator.name })}`}
                            {e.ip && ` · ${e.ip}`}
                            {e.workspace_id && ` · ${t('workspace #:id', { id: e.workspace_id })}`}
                        </p>
                        {showMeta && e.metadata && (
                            <pre className="overflow-x-auto rounded bg-muted/60 p-2 font-mono text-[11px] leading-relaxed">
                                {JSON.stringify(e.metadata, null, 2)}
                            </pre>
                        )}
                    </div>
                </li>
            ))}
        </ul>
    );
}
