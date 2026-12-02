import { Head, Link, router, useForm } from '@inertiajs/react';
import { Ban, CheckCheck, Gauge, Megaphone, ShieldAlert, ShieldCheck } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { relativeTime } from '@/components/numbers/number-card';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/hooks/use-trans';

type Flag = { workspace: { id: number; name: string; owner: { id: number; name: string; email: string } | null; plan: string | null }; signals: string[]; sent: number; failed: number; failure_rate: number; optouts: number; daily_avg: number; state: { paused: boolean; throttle: number | null }; score: number };
type Props = { flagged: Flag[]; restricted: { id: number; name: string; owner: string | null; paused: boolean; reason: string | null; since: string | null; throttle: number | null }[]; thresholds: { failure_rate: number; optouts: number; spike: number } };
type Action = 'warn' | 'throttle' | 'pause' | 'review';

function ActionDialog({ ws, action, onClose }: { ws: { id: number; name: string }; action: Action; onClose: () => void }) {
    const { t } = useTrans();
    const form = useForm({ action, message: t('We noticed unusual sending from your workspace (many failed messages or opt-outs). Please message only people who agreed to hear from you and slow down campaigns.'), per_hour: '200', reason: '', days: '7' });
    const meta: Record<Action, { title: string; body: string; button: string; destructive?: boolean }> = {
        warn: { title: t('Warn :ws', { ws: ws.name }), body: t('Owners and admins get this in the bell and by email. Nothing is restricted.'), button: t('Send warning') },
        throttle: { title: t('Throttle :ws', { ws: ws.name }), body: t('At most this many messages per hour leave the workspace; campaigns wait instead of failing.'), button: t('Throttle') },
        pause: { title: t('Pause sending for :ws', { ws: ws.name }), body: t('Nothing is sent until you resume it on the workspace page. Owners get a notice with your reason.'), button: t('Pause sending'), destructive: true },
        review: { title: t('Mark :ws as reviewed', { ws: ws.name }), body: t('Hides it from this list for a while. Use when the signals are expected (e.g. a big launch).'), button: t('Mark reviewed') },
    };
    const m = meta[action];

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="rounded-2xl sm:max-w-md">
                <DialogHeader><DialogTitle>{m.title}</DialogTitle><DialogDescription>{m.body}</DialogDescription></DialogHeader>
                <form className="grid gap-3" onSubmit={(e: FormEvent) => { e.preventDefault(); form.post(`/admin/abuse/${ws.id}`, { preserveScroll: true, onSuccess: onClose }); }}>
                    {action === 'warn' && <Textarea rows={4} value={form.data.message} onChange={(e) => form.setData('message', e.target.value)} aria-label={t('Message')} />}
                    {action === 'throttle' && <div className="grid gap-1.5"><Label htmlFor="ab-n">{t('Messages per hour')}</Label><Input id="ab-n" type="number" min={1} value={form.data.per_hour} onChange={(e) => form.setData('per_hour', e.target.value)} /></div>}
                    {action === 'pause' && <div className="grid gap-1.5"><Label htmlFor="ab-r">{t('Reason (shown to the customer)')}</Label><Input id="ab-r" value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} /></div>}
                    {action === 'review' && <div className="grid gap-1.5"><Label htmlFor="ab-d">{t('Hide for (days)')}</Label><Input id="ab-d" type="number" min={1} max={90} value={form.data.days} onChange={(e) => form.setData('days', e.target.value)} /></div>}
                    <InputError message={form.errors.message ?? form.errors.per_hour ?? form.errors.reason} />
                    <p className="text-xs text-muted-foreground">{t('Saved as an internal note on the workspace and in the audit log.')}</p>
                    <DialogFooter><Button type="button" variant="ghost" onClick={onClose}>{t('Cancel')}</Button><Button type="submit" variant={m.destructive ? 'destructive' : 'default'} disabled={form.processing} data-test="abuse-confirm">{m.button}</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function Abuse({ flagged, restricted, thresholds }: Props) {
    const { t, locale } = useTrans();
    const [acting, setActing] = useState<{ ws: { id: number; name: string }; action: Action } | null>(null);
    const signal: Record<string, string> = { failures: t('High failure rate'), optouts: t('Many opt-outs'), spike: t('Volume spike') };

    return (
        <>
            <Head title={t('Abuse & safety')} />
            <PageBody>
                <PageHeader icon={ShieldAlert} tone="rose" title={t('Abuse & safety')}
                    description={t('Last 24 hours. Flags: failures ≥ :f% (min 50 sent), :o+ opt-outs, or :s× the workspace\'s 7-day average (min 300 sent).', { f: thresholds.failure_rate, o: thresholds.optouts, s: thresholds.spike })}
                    stats={[{ label: t('Flagged'), value: flagged.length }, { label: t('Paused'), value: restricted.filter((r) => r.paused).length }, { label: t('Throttled'), value: restricted.filter((r) => r.throttle).length }]} />
                {flagged.length === 0 ? <EmptyState icon={ShieldCheck} title={t('No abuse signals right now')} description={t('Checked live from the last 24 hours of sending.')} /> : (
                    <ul className="grid gap-3" data-test="abuse-flagged">
                        {flagged.map((f) => (
                            <li key={f.workspace.id} className="grid gap-3 rounded-2xl border bg-card/80 p-4 shadow-soft">
                                <div className="flex flex-wrap items-center gap-2">
                                    <Link href={`/admin/workspaces/${f.workspace.id}`} className="font-medium hover:underline">{f.workspace.name}</Link>
                                    <span className="text-xs text-muted-foreground">{f.workspace.owner?.email} · {f.workspace.plan ?? t('No plan')}</span>
                                    <span className="ml-auto flex flex-wrap gap-1">{f.signals.map((s) => <Badge key={s} variant="danger">{signal[s] ?? s}</Badge>)}{f.state.paused && <Badge variant="muted">{t('paused')}</Badge>}{f.state.throttle && <Badge variant="warning">{t(':n/h', { n: f.state.throttle })}</Badge>}</span>
                                </div>
                                <dl className="grid grid-cols-2 gap-2 text-sm sm:grid-cols-5">
                                    <div><dt className="text-xs text-muted-foreground">{t('Sent (24 h)')}</dt><dd className="tabular font-medium">{f.sent}</dd></div>
                                    <div><dt className="text-xs text-muted-foreground">{t('Failed')}</dt><dd className="tabular font-medium">{f.failed} <span className="text-xs text-muted-foreground">({f.failure_rate}%)</span></dd></div>
                                    <div><dt className="text-xs text-muted-foreground">{t('Opt-outs')}</dt><dd className="tabular font-medium">{f.optouts}</dd></div>
                                    <div><dt className="text-xs text-muted-foreground">{t('Daily average (7 days)')}</dt><dd className="tabular font-medium">{f.daily_avg}</dd></div>
                                    <div><dt className="text-xs text-muted-foreground">{t('Risk score')}</dt><dd className="tabular font-medium">{f.score}</dd></div>
                                </dl>
                                <div className="flex flex-wrap gap-2">
                                    <Button size="sm" variant="outline" onClick={() => setActing({ ws: f.workspace, action: 'warn' })}><Megaphone className="size-3.5" />{t('Warn')}</Button>
                                    <Button size="sm" variant="outline" onClick={() => setActing({ ws: f.workspace, action: 'throttle' })}><Gauge className="size-3.5" />{t('Throttle')}</Button>
                                    {!f.state.paused && <Button size="sm" variant="outline" className="text-destructive-foreground" onClick={() => setActing({ ws: f.workspace, action: 'pause' })} data-test="abuse-pause"><Ban className="size-3.5" />{t('Pause sending')}</Button>}
                                    <Button size="sm" variant="ghost" onClick={() => setActing({ ws: f.workspace, action: 'review' })}><CheckCheck className="size-3.5" />{t('Mark reviewed')}</Button>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
                {restricted.length > 0 && (
                    <section className="grid gap-2">
                        <h2 className="text-sm font-semibold">{t('Currently restricted')}</h2>
                        <ul className="divide-y rounded-2xl border bg-card/80 text-sm">
                            {restricted.map((r) => (
                                <li key={r.id} className="flex flex-wrap items-center gap-2 px-4 py-2">
                                    <Link href={`/admin/workspaces/${r.id}`} className="font-medium hover:underline">{r.name}</Link><span className="text-xs text-muted-foreground">{r.owner}</span>
                                    <span className="ml-auto flex flex-wrap items-center gap-2 text-xs">{r.paused && <Badge variant="danger">{t('paused :when', { when: relativeTime(r.since, locale) ?? '' })}</Badge>}{r.reason && <span className="max-w-64 truncate text-muted-foreground" title={r.reason}>{r.reason}</span>}{r.throttle && <Badge variant="warning">{t(':n/h', { n: r.throttle })}</Badge>}
                                        <Button size="sm" variant="ghost" onClick={() => router.visit(`/admin/workspaces/${r.id}`)}>{t('Manage')}</Button></span>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </PageBody>
            {acting && <ActionDialog ws={acting.ws} action={acting.action} onClose={() => setActing(null)} />}
        </>
    );
}

Abuse.layout = { breadcrumbs: [{ title: 'Abuse & safety', href: '/admin/abuse' }] };
