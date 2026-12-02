import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

/** Mark a deal won or lost (moves it to the pipeline's won/lost stage) with a reason from the list. */
export function CloseDealDialog({ dealId, kind, stageId, reasons, onClose }: { dealId: number; kind: 'won' | 'lost'; stageId: number; reasons: string[]; onClose: () => void }) {
    const { t } = useTrans();
    const [reason, setReason] = useState('');
    const [other, setOther] = useState('');
    const [busy, setBusy] = useState(false);
    const value = reason === '__other' ? other.trim() : reason;

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="rounded-2xl sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{kind === 'won' ? t('Mark as won 🎉') : t('Mark as lost')}</DialogTitle>
                    <DialogDescription>{kind === 'won' ? t('Why did you win it? (optional)') : t('Why was it lost? This feeds the lost-reasons report.')}</DialogDescription>
                </DialogHeader>
                <div className="grid gap-2" role="radiogroup">
                    {[...reasons, '__other'].map((r) => (
                        <button key={r} type="button" role="radio" aria-checked={reason === r} onClick={() => setReason(r)} className={cn('nav-item rounded-xl border px-3 py-2 text-left text-sm', reason === r && 'font-medium')} aria-current={reason === r ? 'page' : undefined}>
                            {r === '__other' ? t('Other…') : r}
                        </button>
                    ))}
                    {reason === '__other' && <Input autoFocus maxLength={120} value={other} onChange={(e) => setOther(e.target.value)} placeholder={t('Reason')} aria-label={t('Reason')} />}
                </div>
                <DialogFooter>
                    <Button
                        variant={kind === 'won' ? 'gradient' : 'destructive'}
                        disabled={busy || (kind === 'lost' && !value)}
                        onClick={() => {
                            setBusy(true);
                            router.post(`/deals/${dealId}/move`, { stage_id: stageId, reason: value || null }, { preserveScroll: true, onFinish: () => setBusy(false), onSuccess: onClose });
                        }}
                    >
                        {kind === 'won' ? t('Mark won') : t('Mark lost')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
