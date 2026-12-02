import { Head } from '@inertiajs/react';
import { Download, FileDown, Loader2 } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/hooks/use-trans';
import { formatBytes } from '@/lib/template';

type Export = { id: number; kind: string; format: string; status: 'queued' | 'running' | 'done' | 'failed'; file_name: string | null; size: number | null; rows: number | null; error: string | null; created_at: string; expires_at: string | null; downloadable: boolean; url: string };

const KIND: Record<string, string> = { deals: 'Deals', group_members: 'Group members', campaign: 'Campaign report', transcript: 'Chat transcript', audit_logs: 'Audit log' };

export default function Exports({ exports }: { exports: Export[] }) {
    const { t, locale } = useTrans();
    const fmt = (iso: string) => new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }).format(new Date(iso));

    return (
        <>
            <Head title={t('My exports')} />
            <PageBody>
                <PageHeader icon={FileDown} tone="sky" title={t('My exports')} description={t('Large exports are prepared in the background. Each file can be downloaded for 24 hours.')} />
                {exports.length === 0 ? (
                    <EmptyState illustration="contacts" title={t('No exports yet')} description={t('Export deals, group members, campaign reports, chat transcripts or audit logs and they show up here.')} />
                ) : (
                    <ul className="divide-y rounded-2xl border bg-card/80 shadow-soft" data-test="exports-list">
                        {exports.map((e) => (
                            <li key={e.id} className="flex flex-wrap items-center gap-3 px-4 py-3 text-sm">
                                <div className="grid min-w-0 flex-1 gap-0.5">
                                    <span className="truncate font-medium">{e.file_name ?? t(KIND[e.kind] ?? e.kind)}</span>
                                    <span className="text-xs text-muted-foreground">
                                        {t(KIND[e.kind] ?? e.kind)} · {e.format.toUpperCase()} · {fmt(e.created_at)}
                                        {e.rows !== null && ` · ${t(':n rows', { n: e.rows })}`}
                                        {e.size !== null && ` · ${formatBytes(e.size)}`}
                                    </span>
                                    {e.status === 'failed' && <span className="text-xs text-destructive-foreground">{e.error}</span>}
                                </div>
                                {e.status === 'queued' || e.status === 'running' ? (
                                    <Badge variant="muted"><Loader2 className="animate-spin" />{t('Preparing…')}</Badge>
                                ) : e.status === 'failed' ? (
                                    <Badge variant="danger">{t('Failed')}</Badge>
                                ) : e.downloadable ? (
                                    <>
                                        {e.expires_at && <span className="text-xs text-muted-foreground">{t('Available until :time', { time: fmt(e.expires_at) })}</span>}
                                        <Button size="sm" variant="outline" asChild>
                                            <a href={e.url}><Download />{t('Download')}</a>
                                        </Button>
                                    </>
                                ) : (
                                    <Badge variant="muted">{t('Expired')}</Badge>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </PageBody>
        </>
    );
}

Exports.layout = { breadcrumbs: [{ title: 'My exports', href: '/exports' }] };
