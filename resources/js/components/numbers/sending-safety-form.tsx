import { router } from '@inertiajs/react';
import { ShieldAlert, ShieldCheck } from 'lucide-react';
import { useMemo, useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

export type SafetyValues = {
    daily_limit: number | null;
    gap_min: number;
    gap_max: number;
    batch_size: number;
    break_min: number;
    break_max: number;
    window_start: string;
    window_end: string;
    auto_pause: boolean;
};

/** Same rules as App\Support\Numbers\NumberSafety::risk(). */
export function safetyRisk(v: SafetyValues, rec: SafetyValues): { level: 'ok' | 'amber' | 'red'; fields: string[] } {
    const f: string[] = [];
    const recLimit = rec.daily_limit ?? 0;
    if (v.daily_limit != null && v.daily_limit > recLimit) f.push('daily_limit');
    if (v.gap_min < rec.gap_min || v.gap_max < rec.gap_max) f.push('gap');
    if (rec.batch_size > 0 && (v.batch_size === 0 || v.batch_size > rec.batch_size)) f.push('batch_size');
    if (v.break_min < rec.break_min || v.break_max < rec.break_max) f.push('break');
    if (rec.window_start !== rec.window_end && (v.window_start === v.window_end || v.window_start < rec.window_start || v.window_end > rec.window_end)) f.push('window');
    if (!v.auto_pause) f.push('auto_pause');
    const double = v.daily_limit != null && v.daily_limit >= 2 * recLimit;

    return { level: f.length === 0 ? 'ok' : f.length >= 3 || double || f.includes('auto_pause') ? 'red' : 'amber', fields: f };
}

/**
 * Daily limit, gaps, breaks, sending hours and auto-pause, prefilled with the recommendation.
 * Riskier than recommended: an amber/red meter and a required "I understand the risk" tick.
 */
export function SendingSafetyForm({ url, recommended, values, canUpdate, onReset }: { url: string; recommended: SafetyValues; values: SafetyValues; canUpdate: boolean; onReset?: () => void }) {
    const { t } = useTrans();
    const [v, setV] = useState<SafetyValues>(values);
    const [ack, setAck] = useState(false);
    const [saving, setSaving] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const risk = useMemo(() => safetyRisk(v, recommended), [v, recommended]);
    const num = (k: keyof SafetyValues) => (e: React.ChangeEvent<HTMLInputElement>) => setV((x) => ({ ...x, [k]: e.target.value === '' ? (k === 'daily_limit' ? null : 0) : Number(e.target.value) }));
    const field = (k: keyof SafetyValues, label: string, hint?: string, placeholder?: string) => (
        <div className="grid gap-1.5">
            <Label htmlFor={`ss-${k}`}>{label}</Label>
            <Input id={`ss-${k}`} type="number" min={0} value={(v[k] as number | null) ?? ''} placeholder={placeholder} disabled={!canUpdate} onChange={num(k)} />
            {hint && <p className="text-xs text-muted-foreground">{hint}</p>}
            <InputError message={errors[k]} />
        </div>
    );
    const recDaily = recommended.daily_limit ?? 0;

    return (
        <div className="grid gap-4" data-test="sending-safety">
            <div className="grid gap-4 sm:grid-cols-2">
                <div className="grid gap-1.5" data-test="daily-limit">
                    <div className="flex items-center justify-between gap-2">
                        <Label htmlFor="ss-daily_limit">{t('Daily limit per number')}</Label>
                        <Switch
                            checked={v.daily_limit != null}
                            disabled={!canUpdate}
                            onCheckedChange={(on) => setV((x) => ({ ...x, daily_limit: on ? recDaily || 20 : null }))}
                            aria-label={t('Daily limit per number')}
                        />
                    </div>
                    {v.daily_limit != null ? (
                        <Input id="ss-daily_limit" type="number" min={1} value={v.daily_limit} disabled={!canUpdate} onChange={num('daily_limit')} />
                    ) : (
                        <p className="rounded-lg border border-[color-mix(in_oklab,var(--warning)_45%,transparent)] bg-[color-mix(in_oklab,var(--warning)_10%,transparent)] px-3 py-2 text-xs">
                            {t('No limit. Sending many messages from a new number raises the chance of a ban.')}
                        </p>
                    )}
                    <p className="text-xs text-muted-foreground">{t('Recommended for this number today: :n/day', { n: recDaily })}{v.daily_limit == null && ` – ${t('turn on limit')}`}</p>
                    <InputError message={errors.daily_limit} />
                </div>
                <div className="grid grid-cols-2 gap-2">
                    {field('gap_min', t('Gap from (s)'))}
                    {field('gap_max', t('Gap to (s)'))}
                </div>
                {field('batch_size', t('Break every (messages)'), t('0 = no breaks'))}
                <div className="grid grid-cols-2 gap-2">
                    {field('break_min', t('Break from (min)'))}
                    {field('break_max', t('Break to (min)'))}
                </div>
                <div className="grid gap-1.5">
                    <Label>{t('Sending hours')}</Label>
                    <div className="flex items-center gap-2">
                        <Input type="time" className="w-32" value={v.window_start} disabled={!canUpdate} onChange={(e) => setV((x) => ({ ...x, window_start: e.target.value }))} aria-label={t('Send from')} />
                        <span className="text-sm text-muted-foreground">{t('to')}</span>
                        <Input type="time" className="w-32" value={v.window_end} disabled={!canUpdate} onChange={(e) => setV((x) => ({ ...x, window_end: e.target.value }))} aria-label={t('Send until')} />
                    </div>
                    <p className="text-xs text-muted-foreground">{t('Workspace time zone. Same start and end = any time.')}</p>
                </div>
                <label className="flex items-start justify-between gap-3 rounded-xl border p-3">
                    <span className="grid gap-0.5">
                        <span className="text-sm font-medium">{t('Auto-pause')}</span>
                        <span className="text-xs text-muted-foreground">{t('Pause when too many messages fail, are not on WhatsApp or get STOP replies. Off: you still get an alert.')}</span>
                    </span>
                    <Switch checked={v.auto_pause} disabled={!canUpdate} onCheckedChange={(c) => setV((x) => ({ ...x, auto_pause: c }))} aria-label={t('Auto-pause')} />
                </label>
            </div>

            <div className={cn('flex items-start gap-3 rounded-xl border p-3 text-sm', risk.level === 'ok' ? 'border-[color-mix(in_oklab,var(--success)_35%,transparent)]' : risk.level === 'amber' ? 'border-[color-mix(in_oklab,var(--warning)_45%,transparent)] bg-[color-mix(in_oklab,var(--warning)_10%,transparent)]' : 'border-[color-mix(in_oklab,var(--destructive)_45%,transparent)] bg-[color-mix(in_oklab,var(--destructive)_8%,transparent)]')} role="status">
                {risk.level === 'ok' ? <ShieldCheck className="size-5 shrink-0 text-success" /> : <ShieldAlert className={cn('size-5 shrink-0', risk.level === 'amber' ? 'text-warning' : 'text-destructive')} />}
                <div className="grid flex-1 gap-2">
                    <div className="flex items-center gap-2">
                        <span className="font-medium">{risk.level === 'ok' ? t('Recommended settings') : risk.level === 'amber' ? t('Higher risk') : t('High risk')}</span>
                        <span className="flex gap-1" aria-hidden>
                            {[0, 1, 2].map((i) => (
                                <span key={i} className={cn('h-1.5 w-6 rounded-full', i <= (risk.level === 'ok' ? 0 : risk.level === 'amber' ? 1 : 2) ? (risk.level === 'ok' ? 'bg-success' : risk.level === 'amber' ? 'bg-warning' : 'bg-destructive') : 'bg-muted')} />
                            ))}
                        </span>
                    </div>
                    {risk.level !== 'ok' && (
                        <>
                            <p>{t('Higher limits increase the chance of your number getting banned. MsgCRM recommends :rec.', { rec: t(':n messages a day, :a–:b s gaps, a :c–:d min break every :e messages, :f–:g, auto-pause on', { n: recDaily, a: recommended.gap_min, b: recommended.gap_max, c: recommended.break_min, d: recommended.break_max, e: recommended.batch_size, f: recommended.window_start, g: recommended.window_end }) })}</p>
                            <label className="flex items-center gap-2 font-medium">
                                <Checkbox checked={ack} disabled={!canUpdate} onCheckedChange={(c) => setAck(c === true)} />
                                {t('I understand the risk')}
                            </label>
                            <InputError message={errors.risk_ack} />
                        </>
                    )}
                </div>
            </div>

            {canUpdate ? (
                <div className="flex flex-wrap gap-2">
                    <Button
                        disabled={saving || (risk.level !== 'ok' && !ack)}
                        onClick={() =>
                            router.put(url, { ...v, risk_ack: ack }, { preserveScroll: true, onStart: () => setSaving(true), onFinish: () => setSaving(false), onError: (e) => setErrors(e as Record<string, string>), onSuccess: () => setErrors({}) })
                        }
                    >
                        {saving && <Spinner />}
                        {t('Save sending safety')}
                    </Button>
                    <Button type="button" variant="ghost" onClick={() => (setV({ ...recommended }), setAck(false))}>
                        {t('Use recommended')}
                    </Button>
                    {onReset && (
                        <Button type="button" variant="ghost" onClick={onReset}>
                            {t('Use workspace settings')}
                        </Button>
                    )}
                </div>
            ) : (
                <p className="text-sm text-muted-foreground">{t('Only owners and admins can change workspace settings.')}</p>
            )}
        </div>
    );
}
