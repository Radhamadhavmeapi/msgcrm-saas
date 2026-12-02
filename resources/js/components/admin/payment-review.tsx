import { Link, router } from '@inertiajs/react';
import { AlertTriangle, Check, ChevronDown, ChevronUp, ExternalLink, FileText, Keyboard, X } from 'lucide-react';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { money } from '@/components/crm/types';
import { relativeTime } from '@/components/numbers/number-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

export type ReviewRow = {
    id: number; workspace_id: number; workspace: string; label: string; total: string; method: string; status: string; reference: string | null; notes: string | null; created_at: string;
    has_proof: boolean; proof_type: 'image' | 'pdf' | null; plan: string | null; interval: string | null; duplicate_reference: boolean; history: { approved: number; rejected: number } | null;
};

const REASONS = ['UTR not found in our bank statement', 'Amount does not match the invoice', 'Screenshot is unclear or cropped', 'Payment was made to a different account', 'Duplicate of an earlier payment'];

/**
 * One-screen review: queue on the left, proof + details on the right. Keys: J/K or ↓/↑ move,
 * A approves, R rejects, O opens the proof full size. Moves to the next payment after a decision.
 */
export function PaymentReview({ rows, initial }: { rows: ReviewRow[]; initial?: number | null }) {
    const { t, locale } = useTrans();
    const [sel, setSel] = useState(() => Math.max(0, rows.findIndex((r) => r.id === initial)));
    const [rejecting, setRejecting] = useState(false);
    const [reason, setReason] = useState('');
    const [busy, setBusy] = useState(false);
    const cur = rows[Math.min(sel, rows.length - 1)];
    const ids = useMemo(() => rows.map((r) => r.id).join(','), [rows]);

    useEffect(() => setSel((s) => Math.min(s, Math.max(0, rows.length - 1))), [ids, rows.length]);

    const decide = useCallback((action: 'approve' | 'reject', data: Record<string, string> = {}) => {
        if (!cur || busy) return;
        setBusy(true);
        router.post(`/admin/payments/${cur.id}/${action}`, data, { preserveScroll: true, preserveState: true, onFinish: () => setBusy(false), onSuccess: () => { setRejecting(false); setReason(''); } });
    }, [cur, busy]);

    useEffect(() => {
        const onKey = (e: KeyboardEvent) => {
            const el = e.target as HTMLElement;
            if (rejecting || el.closest('input, textarea, select, [contenteditable=true], [role=dialog]') || e.metaKey || e.ctrlKey || e.altKey) return;
            const k = e.key.toLowerCase();
            if (k === 'j' || k === 'arrowdown') { e.preventDefault(); setSel((s) => Math.min(rows.length - 1, s + 1)); }
            else if (k === 'k' || k === 'arrowup') { e.preventDefault(); setSel((s) => Math.max(0, s - 1)); }
            else if (k === 'a') { e.preventDefault(); decide('approve'); }
            else if (k === 'r') { e.preventDefault(); setRejecting(true); }
            else if (k === 'o' && cur?.has_proof) { window.open(`/admin/payments/${cur.id}/proof`, '_blank'); }
        };
        document.addEventListener('keydown', onKey);

        return () => document.removeEventListener('keydown', onKey);
    }, [rows.length, decide, rejecting, cur]);

    if (!cur) return null;

    return (
        <div className="grid gap-4 lg:grid-cols-[minmax(16rem,22rem)_1fr]" data-test="payment-review">
            <ul className="grid max-h-[70vh] content-start gap-1.5 overflow-y-auto pr-1" aria-label={t('Payments to review')}>
                {rows.map((r, i) => (
                    <li key={r.id}>
                        <button type="button" onClick={() => setSel(i)} aria-current={i === sel} className={cn('grid w-full gap-0.5 rounded-xl border p-3 text-left text-sm transition', i === sel ? 'border-[color-mix(in_oklab,var(--primary)_50%,transparent)] bg-[color-mix(in_oklab,var(--primary)_8%,transparent)]' : 'bg-card/70 hover:bg-accent')}>
                            <span className="flex items-center justify-between gap-2"><span className="truncate font-medium">{r.workspace}</span><span className="tabular font-semibold">{money(Number(r.total))}</span></span>
                            <span className="flex items-center gap-1.5 text-xs text-muted-foreground"><span className="uppercase">{r.method}</span> · {relativeTime(r.created_at, locale)}{r.duplicate_reference && <AlertTriangle className="size-3 text-warning" />}</span>
                        </button>
                    </li>
                ))}
            </ul>
            <section className="grid min-w-0 content-start gap-4 rounded-2xl border bg-card/80 p-4 shadow-soft">
                <div className="flex flex-wrap items-start gap-3">
                    <div className="grid min-w-0 flex-1 gap-0.5">
                        <h2 className="text-lg font-semibold">{money(Number(cur.total))} · {cur.label}</h2>
                        <p className="text-sm text-muted-foreground"><Link href={`/admin/workspaces/${cur.workspace_id}`} className="hover:underline">{cur.workspace}</Link> · #{cur.id} · {new Date(cur.created_at).toLocaleString(locale === 'hi' ? 'hi-IN' : 'en-IN')}</p>
                    </div>
                    <div className="flex gap-2">
                        <Button variant="outline" onClick={() => setRejecting(true)} disabled={busy} data-test="review-reject"><X />{t('Reject')} <kbd className="ml-1 rounded border px-1 text-[10px]">R</kbd></Button>
                        <Button variant="gradient" onClick={() => decide('approve')} disabled={busy} data-test="review-approve"><Check />{t('Approve')} <kbd className="ml-1 rounded border border-current/30 px-1 text-[10px]">A</kbd></Button>
                    </div>
                </div>
                <dl className="grid gap-2 text-sm sm:grid-cols-4">
                    <div><dt className="text-xs text-muted-foreground">{t('Method')}</dt><dd className="uppercase">{cur.method}</dd></div>
                    <div><dt className="text-xs text-muted-foreground">{t('UTR / reference')}</dt><dd className="font-mono">{cur.reference ?? '—'}</dd></div>
                    <div><dt className="text-xs text-muted-foreground">{t('For')}</dt><dd>{cur.plan ?? cur.label}{cur.interval && ` · ${cur.interval === 'year' ? t('yearly') : t('monthly')}`}</dd></div>
                    <div><dt className="text-xs text-muted-foreground">{t('History')}</dt><dd>{cur.history ? t(':a approved · :r rejected', { a: cur.history.approved, r: cur.history.rejected }) : '—'}</dd></div>
                </dl>
                {cur.duplicate_reference && <p className="flex items-center gap-2 rounded-xl border border-[color-mix(in_oklab,var(--warning)_45%,transparent)] bg-[color-mix(in_oklab,var(--warning)_10%,transparent)] p-3 text-sm" role="alert"><AlertTriangle className="size-4 shrink-0" />{t('This reference was already used on another payment. Check the bank statement before approving.')}</p>}
                {cur.notes && <p className="rounded-xl bg-muted/60 p-3 text-sm">{t('Customer note')}: {cur.notes}</p>}
                <div className="grid min-h-80 place-items-center overflow-hidden rounded-xl border bg-muted/40" data-test="proof-preview">
                    {!cur.has_proof ? <p className="text-sm text-muted-foreground">{t('No proof uploaded. Check the reference against your bank statement.')}</p>
                        : cur.proof_type === 'pdf' ? <iframe title={t('Payment proof')} src={`/admin/payments/${cur.id}/proof`} className="h-[60vh] w-full" />
                            : <img src={`/admin/payments/${cur.id}/proof`} alt={t('Payment proof')} className="max-h-[60vh] w-auto object-contain" />}
                </div>
                <div className="flex flex-wrap items-center gap-3 text-xs text-muted-foreground">
                    <Keyboard className="size-3.5" />{t('J / K to move, A approve, R reject, O open proof')}
                    {cur.has_proof && <a href={`/admin/payments/${cur.id}/proof`} target="_blank" rel="noreferrer" className="ml-auto inline-flex items-center gap-1 hover:text-foreground"><ExternalLink className="size-3.5" />{t('Open full size')}</a>}
                    <span className="flex gap-1"><Button size="icon" variant="ghost" className="size-7" onClick={() => setSel((s) => Math.max(0, s - 1))} aria-label={t('Previous')}><ChevronUp className="size-4" /></Button><Button size="icon" variant="ghost" className="size-7" onClick={() => setSel((s) => Math.min(rows.length - 1, s + 1))} aria-label={t('Next')}><ChevronDown className="size-4" /></Button></span>
                </div>
            </section>
            <Dialog open={rejecting} onOpenChange={setRejecting}>
                <DialogContent className="rounded-2xl sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>{t('Reject :amount from :ws', { amount: money(Number(cur.total)), ws: cur.workspace })}</DialogTitle>
                        <DialogDescription>{t('The customer sees this reason by email and in the app, and can submit again.')}</DialogDescription>
                    </DialogHeader>
                    <div className="flex flex-wrap gap-1.5">{REASONS.map((r) => <Badge key={r} variant={reason === t(r) ? 'brand' : 'muted'} className="cursor-pointer" onClick={() => setReason(t(r))}>{t(r)}</Badge>)}</div>
                    <Input value={reason} onChange={(e) => setReason(e.target.value)} placeholder={t('Reason')} aria-label={t('Reason')} autoFocus data-test="reject-reason" />
                    <DialogFooter><Button variant="destructive" disabled={!reason.trim() || busy} onClick={() => decide('reject', { reason })} data-test="reject-confirm"><FileText />{t('Reject payment')}</Button></DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}
