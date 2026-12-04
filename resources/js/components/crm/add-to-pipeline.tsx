/**
 * "＋ Add to pipeline": turn people into deals in one step.
 *
 *   <AddToPipelineButton contactId={42} />                 popover on contact cards, the contact drawer, Live Chat
 *   <AddToPipelineDialog ids={[1, 2, 3]} open onClose />   bulk (Contact stages, Contacts table, Follow-ups)
 *
 * Defaults come from GET /deals/add (last pipeline used, its first stage, "<Business or Name> – <pipeline>", the
 * person's plan price when known, me as owner). The duplicate guard: if the person already has an open deal in the
 * chosen pipeline, the form says "Already in <pipeline> at <stage>. Open it?" with "Create anyway" as the secondary
 * choice; the server checks again (POST /deals/add without force skips duplicates and reports them).
 * After creating, the page underneath reloads its props (board cards get their badge at once).
 */
import { router } from '@inertiajs/react';
import { Loader2, Plus } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { toast } from 'sonner';
import { useContactDrawer } from '@/components/contacts/contact-drawer';
import { money } from '@/components/crm/types';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTrans } from '@/hooks/use-trans';
import { firstError, postJson } from '@/lib/http';
import { cn } from '@/lib/utils';

type OpenDeal = { id: number; title: string; pipeline_id: number; pipeline: string; stage: string };
type Options = {
    pipelines: { id: number; name: string; stages: { id: number; name: string; color: string; type: string }[] }[];
    last_pipeline_id: number | null;
    members: { id: number; name: string }[];
    me: number;
    currency: string;
    contacts: { id: number; name: string | null; who: string; value: number | null; open_deals: OpenDeal[] }[];
};
type Result = { created: { id: number; title: string }[]; duplicates: { contact_id: number; name: string; deal_id: number; title: string; pipeline: string; stage: string }[]; message: string | null };

export function AddToPipelineForm({ ids, onDone, onCancel, autoFocus = true }: { ids: number[]; onDone: (r: Result) => void; onCancel?: () => void; autoFocus?: boolean }) {
    const { t } = useTrans();
    const drawer = useContactDrawer();
    const [opts, setOpts] = useState<Options | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [pipelineId, setPipelineId] = useState<number | null>(null);
    const [stageId, setStageId] = useState<number | null>(null);
    const [title, setTitle] = useState<string | null>(null); // null = follow the default
    const [value, setValue] = useState<string | null>(null);
    const [owner, setOwner] = useState<string>('');
    const [close, setClose] = useState('');
    const [busy, setBusy] = useState(false);
    const [skipGuard, setSkipGuard] = useState(false);
    const single = ids.length === 1;
    const key = ids.join(',');

    useEffect(() => {
        setOpts(null);
        setError(null);
        fetch(`/deals/add?${ids.map((i) => `ids[]=${i}`).join('&')}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(async (r) => {
                if (!r.ok) throw new Error();
                const o = (await r.json()) as Options;
                setOpts(o);
                const p = o.pipelines.find((x) => x.id === o.last_pipeline_id) ?? o.pipelines[0];
                setPipelineId(p?.id ?? null);
                setStageId(p?.stages.find((s) => s.type === 'open')?.id ?? p?.stages[0]?.id ?? null);
                setOwner(String(o.me));
            })
            .catch(() => setError(t('Could not load the pipelines.')));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [key]);

    const pipeline = opts?.pipelines.find((p) => p.id === pipelineId) ?? null;
    const person = single ? opts?.contacts[0] : null;
    const defaultTitle = person && pipeline ? `${person.who} – ${pipeline.name}` : '';
    const defaultValue = person?.value != null ? String(person.value) : '';
    const dupes = useMemo(() => (opts && pipeline ? opts.contacts.filter((c) => c.open_deals.some((d) => d.pipeline_id === pipeline.id)) : []), [opts, pipeline]);
    const guard = single && dupes.length === 1 && !skipGuard ? dupes[0].open_deals.find((d) => d.pipeline_id === pipeline?.id) : undefined;

    const pickPipeline = (id: number) => {
        setPipelineId(id);
        const p = opts?.pipelines.find((x) => x.id === id);
        setStageId(p?.stages.find((s) => s.type === 'open')?.id ?? p?.stages[0]?.id ?? null);
        setSkipGuard(false);
    };

    const submit = async (force = false) => {
        if (!stageId) return;
        setBusy(true);
        setError(null);
        const v = value ?? defaultValue;
        const res = await postJson<Result>('/deals/add', {
            ids,
            stage_id: stageId,
            title: single ? (title ?? defaultTitle) || null : null,
            value: v === '' ? null : Number(v),
            owner_id: owner ? Number(owner) : null,
            expected_close_on: close || null,
            force: force || skipGuard,
        });
        setBusy(false);
        if (!res.ok) {
            setError(firstError(res.data, t('Could not create the deal.')));
            return;
        }
        if (single && res.data.created.length === 0 && res.data.duplicates.length) {
            // Someone else added it meanwhile: show the guard.
            setOpts((o) => (o ? { ...o, contacts: o.contacts.map((c) => ({ ...c, open_deals: [...c.open_deals, { id: res.data.duplicates[0].deal_id, title: res.data.duplicates[0].title, pipeline_id: pipelineId!, pipeline: res.data.duplicates[0].pipeline, stage: res.data.duplicates[0].stage }] })) } : o));
            return;
        }
        const n = res.data.created.length;
        const skipped = res.data.duplicates.length;
        toast.success(
            n ? (skipped ? t(':n deals created, :m skipped (already in this pipeline).', { n, m: skipped }) : n === 1 ? t('Deal created.') : t(':n deals created.', { n })) : t('Nobody added: everyone is already in this pipeline.'),
        );
        router.reload();
        onDone(res.data);
    };

    if (error && !opts) return <p className="text-sm text-destructive-foreground">{error}</p>;
    if (!opts) return <Loader2 className="mx-auto my-6 size-5 animate-spin text-muted-foreground" />;

    if (guard) {
        return (
            <div className="grid gap-3 text-sm" data-test="duplicate-guard" role="alert">
                <p>
                    {t('Already in :pipeline at :stage.', { pipeline: guard.pipeline, stage: guard.stage })} <span className="text-muted-foreground">{t('Open it?')}</span>
                </p>
                <p className="truncate text-xs text-muted-foreground">{guard.title}</p>
                <div className="flex flex-wrap gap-2">
                    <Button size="sm" variant="gradient" onClick={() => { onCancel?.(); drawer.open({ kind: 'deal', id: guard.id }); }} data-test="duplicate-open">
                        {t('Open deal')}
                    </Button>
                    <Button size="sm" variant="ghost" onClick={() => setSkipGuard(true)} data-test="duplicate-anyway">
                        {t('Create anyway')}
                    </Button>
                </div>
            </div>
        );
    }

    return (
        <form
            className="grid gap-3 text-sm"
            data-test="add-to-pipeline-form"
            onSubmit={(e) => {
                e.preventDefault();
                void submit();
            }}
        >
            <div className="grid grid-cols-2 gap-2">
                <div className="grid min-w-0 gap-1">
                    <Label className="text-xs">{t('Pipeline')}</Label>
                    <Select value={pipelineId ? String(pipelineId) : ''} onValueChange={(v) => pickPipeline(Number(v))}>
                        <SelectTrigger className="h-8 w-full" aria-label={t('Pipeline')} data-test="atp-pipeline">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {opts.pipelines.map((p) => (
                                <SelectItem key={p.id} value={String(p.id)}>
                                    {p.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
                <div className="grid min-w-0 gap-1">
                    <Label className="text-xs">{t('Stage')}</Label>
                    <Select value={stageId ? String(stageId) : ''} onValueChange={(v) => setStageId(Number(v))}>
                        <SelectTrigger className="h-8 w-full" aria-label={t('Stage')} data-test="atp-stage">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {pipeline?.stages.map((s) => (
                                <SelectItem key={s.id} value={String(s.id)}>
                                    <span className="mr-1 inline-block size-2 rounded-full" style={{ background: s.color }} />
                                    {s.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
            </div>
            {single ? (
                <div className="grid gap-1">
                    <Label className="text-xs" htmlFor="atp-title">{t('Title')}</Label>
                    <Input id="atp-title" className="h-8" value={title ?? defaultTitle} onChange={(e) => setTitle(e.target.value)} autoFocus={autoFocus} maxLength={180} />
                </div>
            ) : (
                <p className="text-xs text-muted-foreground">{t('Each person gets their own deal, titled ":example".', { example: `${opts.contacts[0]?.who ?? '…'} – ${pipeline?.name ?? ''}` })}</p>
            )}
            <div className="grid grid-cols-2 gap-2">
                <div className="grid min-w-0 gap-1">
                    <Label className="text-xs" htmlFor="atp-value">{t('Value (:c)', { c: opts.currency === 'INR' ? '₹' : opts.currency })}</Label>
                    <Input id="atp-value" className="h-8" type="number" min="0" step="1" inputMode="decimal" value={value ?? defaultValue} onChange={(e) => setValue(e.target.value)} placeholder={single ? '' : t('Plan price, or empty')} />
                </div>
                <div className="grid min-w-0 gap-1">
                    <Label className="text-xs" htmlFor="atp-close">{t('Expected close')}</Label>
                    <Input id="atp-close" className="h-8" type="date" value={close} onChange={(e) => setClose(e.target.value)} />
                </div>
            </div>
            <div className="grid gap-1">
                <Label className="text-xs">{t('Owner')}</Label>
                <Select value={owner} onValueChange={setOwner}>
                    <SelectTrigger className="h-8 w-full" aria-label={t('Owner')}>
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {opts.members.map((m) => (
                            <SelectItem key={m.id} value={String(m.id)}>
                                {m.id === opts.me ? t(':name (me)', { name: m.name }) : m.name}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </div>
            {!single && dupes.length > 0 && (
                <p className="rounded-lg bg-amber-500/10 px-2 py-1.5 text-xs" data-test="bulk-duplicates">
                    {t(':n already have an open deal in this pipeline and will be skipped.', { n: dupes.length })}
                    <button type="button" className="ml-1 underline" onClick={() => setSkipGuard((s) => !s)}>
                        {skipGuard ? t('Skip them') : t('Create anyway')}
                    </button>
                </p>
            )}
            {single && person?.value != null && value === null && <p className="-mt-1 text-[11px] text-muted-foreground">{t('Value is their plan price (:v).', { v: money(person.value, opts.currency) })}</p>}
            {error && <p className="text-xs text-destructive-foreground">{error}</p>}
            <div className="flex justify-end gap-2">
                {onCancel && (
                    <Button type="button" size="sm" variant="ghost" onClick={onCancel}>
                        {t('Cancel')}
                    </Button>
                )}
                <Button type="submit" size="sm" variant="gradient" disabled={busy || !stageId} data-test="atp-submit">
                    {busy && <Loader2 className="size-3.5 animate-spin" />}
                    {single ? t('Create deal') : t('Create :n deals', { n: skipGuard ? ids.length : ids.length - dupes.length })}
                </Button>
            </div>
        </form>
    );
}

/** The "＋ Add to pipeline" action as a small popover. */
export function AddToPipelineButton({ contactId, label, className, size = 'sm', variant = 'outline' }: { contactId: number; label?: string; className?: string; size?: 'sm' | 'icon' | 'default'; variant?: 'outline' | 'ghost' | 'gradient' }) {
    const { t } = useTrans();
    const [open, setOpen] = useState(false);

    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverTrigger asChild>
                <Button size={size} variant={variant} className={cn(className)} data-test="add-to-pipeline" aria-label={label ?? t('Add to pipeline')} onClick={(e) => e.stopPropagation()}>
                    <Plus className="size-4" />
                    {size !== 'icon' && (label ?? t('Add to pipeline'))}
                </Button>
            </PopoverTrigger>
            <PopoverContent align="start" className="w-80" onClick={(e) => e.stopPropagation()} onKeyDown={(e) => e.stopPropagation()}>
                {open && <AddToPipelineForm ids={[contactId]} onDone={() => setOpen(false)} onCancel={() => setOpen(false)} />}
            </PopoverContent>
        </Popover>
    );
}

/** Bulk: "Add to pipeline…" for a selection of people. */
export function AddToPipelineDialog({ ids, open, onClose, onDone }: { ids: number[]; open: boolean; onClose: () => void; onDone?: () => void }) {
    const { t } = useTrans();

    return (
        <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="sm:max-w-md" data-test="add-to-pipeline-dialog">
                <DialogHeader>
                    <DialogTitle>{ids.length === 1 ? t('Add to pipeline') : t('Add :n people to a pipeline', { n: ids.length })}</DialogTitle>
                    <DialogDescription>{t('Creates one deal per person. People already in that pipeline are skipped.')}</DialogDescription>
                </DialogHeader>
                {open && ids.length > 0 && (
                    <AddToPipelineForm
                        ids={ids}
                        onDone={() => {
                            onDone?.();
                            onClose();
                        }}
                        onCancel={onClose}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}
