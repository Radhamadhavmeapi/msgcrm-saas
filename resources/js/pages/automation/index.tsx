import { Head, Link, router, useForm } from '@inertiajs/react';
import { Bot, CalendarClock, Cake, KeyRound, MessageCircleReply, Pause, Pencil, Play, Plus, Sparkles, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { TagPill } from '@/components/contacts/tag-pill';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { relativeTime } from '@/components/numbers/number-card';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/hooks/use-trans';
import { formatPhone } from '@/lib/phone';
import { cn } from '@/lib/utils';

type Ref = { id: number; name: string; color?: string; type?: string };
type Rule = { id: number; name: string; match_type: string; keywords: string[]; number_ids: number[] | null; reply_type: string; reply_text: string | null; template_id: number | null; actions: Record<string, any> | null; priority: number; cooldown_minutes: number; stop_processing: boolean; is_active: boolean; hits: number; last_hit_at: string | null };
type Num = { id: number; name: string | null; phone: string | null; status: string; settings: Record<string, any> };
type Sched = { id: number; name: string; wa_number_id: number | null; audience: Record<string, any>; template_id: number | null; text: string | null; recurrence: string; time: string; weekday: number | null; day_of_month: number | null; start_date: string; end_date: string | null; timezone: string; status: string; next_run_at: string | null; last_run_at: string | null; runs: number };
type Greeting = { id: number; name: string; field_key: string; wa_number_id: number | null; template_id: number | null; text: string | null; time: string; timezone: string; is_active: boolean; sent_total: number };
type Props = {
    tab: 'keywords' | 'replies' | 'scheduled' | 'greetings';
    rules: Rule[];
    numbers: Num[];
    scheduled: Sched[];
    greetings: Greeting[];
    templates: Ref[];
    tags: Ref[];
    stages: Ref[];
    members: Ref[];
    segments: Ref[];
    dateFields: { key: string; label: string }[];
    timezone: string;
    canManage: boolean;
};

function Field({ label, children, error, hint }: { label: string; children: React.ReactNode; error?: string; hint?: string }) {
    return (
        <div className="grid content-start gap-1.5">
            <Label className="text-sm">{label}</Label>
            {children}
            {hint && <p className="text-xs text-muted-foreground">{hint}</p>}
            <InputError message={error} />
        </div>
    );
}

function SelectBox({ value, onChange, options, placeholder, label }: { value: string; onChange: (v: string) => void; options: { value: string; label: string }[]; placeholder?: string; label: string }) {
    return (
        <Select value={value} onValueChange={onChange}>
            <SelectTrigger aria-label={label}>
                <SelectValue placeholder={placeholder} />
            </SelectTrigger>
            <SelectContent>
                {options.map((o) => (
                    <SelectItem key={o.value} value={o.value}>
                        {o.label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

function RuleDialog({ rule, open, onOpenChange, p }: { rule: Rule | null; open: boolean; onOpenChange: (o: boolean) => void; p: Props }) {
    const { t } = useTrans();
    const a = rule?.actions ?? {};
    const form = useForm({
        name: rule?.name ?? '',
        match_type: rule?.match_type ?? 'contains',
        keywords: (rule?.keywords ?? []).join(', '),
        number_ids: (rule?.number_ids ?? []) as number[],
        reply_type: rule?.reply_type ?? 'text',
        reply_text: rule?.reply_text ?? '',
        template_id: rule?.template_id ? String(rule.template_id) : '',
        tag_ids: (a.tag_ids ?? []) as number[],
        stage_id: a.stage_id ? String(a.stage_id) : '',
        assign_to: a.assign_to ? String(a.assign_to) : '',
        opt: (a.opt ?? '') as string,
        priority: rule?.priority ?? 0,
        cooldown_minutes: rule?.cooldown_minutes ?? 0,
        stop_processing: rule?.stop_processing ?? true,
        is_active: rule?.is_active ?? true,
    });
    const d = form.data;
    const errors = form.errors as Record<string, string | undefined>;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((x) => ({
            ...x,
            keywords: x.match_type === 'regex' ? x.keywords.split('\n').map((k) => k.trim()).filter(Boolean) : x.keywords.split(',').map((k) => k.trim()).filter(Boolean),
            template_id: x.template_id || null,
            actions: { tag_ids: x.tag_ids, stage_id: x.stage_id || null, assign_to: x.assign_to || null, opt: x.opt || null },
        }) as unknown as typeof x);
        const done = { preserveScroll: true, onSuccess: () => onOpenChange(false) };
        rule ? form.put(`/automation/rules/${rule.id}`, done) : form.post('/automation/rules', done);
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto rounded-2xl sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{rule ? t('Edit keyword rule') : t('New keyword rule')}</DialogTitle>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label={t('Name')} error={errors.name}>
                            <Input value={d.name} onChange={(e) => form.setData('name', e.target.value)} placeholder={t('e.g. Price enquiry')} required />
                        </Field>
                        <Field label={t('Match')}>
                            <SelectBox
                                label={t('Match')}
                                value={d.match_type}
                                onChange={(v) => form.setData('match_type', v)}
                                options={[
                                    { value: 'contains', label: t('Message contains') },
                                    { value: 'exact', label: t('Message is exactly') },
                                    { value: 'starts_with', label: t('Message starts with') },
                                    { value: 'regex', label: t('Pattern (regex)') },
                                ]}
                            />
                        </Field>
                    </div>
                    <Field label={d.match_type === 'regex' ? t('Patterns (one per line)') : t('Keywords (comma separated)')} error={errors.keywords ?? Object.entries(errors).find(([k]) => k.startsWith('keywords.'))?.[1]} hint={t('Matching ignores upper/lower case.')}>
                        <Textarea rows={2} value={d.keywords} onChange={(e) => form.setData('keywords', e.target.value)} placeholder={d.match_type === 'regex' ? '^order\\s*#?\\d+' : t('price, rate, cost, kitna')} required />
                    </Field>
                    <Field label={t('Reply with')}>
                        <SelectBox
                            label={t('Reply with')}
                            value={d.reply_type}
                            onChange={(v) => form.setData('reply_type', v)}
                            options={[
                                { value: 'text', label: t('A message') },
                                { value: 'template', label: t('A template') },
                                { value: 'none', label: t('No reply (actions only)') },
                            ]}
                        />
                    </Field>
                    {d.reply_type === 'text' && (
                        <Field label={t('Message')} error={errors.reply_text}>
                            <Textarea rows={3} value={d.reply_text} onChange={(e) => form.setData('reply_text', e.target.value)} placeholder={t('Hi {{first_name|there}}, our price list is…')} />
                        </Field>
                    )}
                    {d.reply_type === 'template' && (
                        <Field label={t('Template')} error={errors.template_id}>
                            <SelectBox label={t('Template')} value={d.template_id} onChange={(v) => form.setData('template_id', v)} placeholder={t('Choose a template')} options={p.templates.map((x) => ({ value: String(x.id), label: x.name }))} />
                        </Field>
                    )}
                    <fieldset className="grid gap-3 rounded-xl border p-4">
                        <legend className="px-1 text-sm font-medium">{t('Also do')}</legend>
                        {p.tags.length > 0 && (
                            <div className="flex flex-wrap gap-1.5" aria-label={t('Add tags')}>
                                {p.tags.map((tag) => {
                                    const on = d.tag_ids.includes(tag.id);

                                    return (
                                        <button key={tag.id} type="button" aria-pressed={on} onClick={() => form.setData('tag_ids', on ? d.tag_ids.filter((x) => x !== tag.id) : [...d.tag_ids, tag.id])} className={cn(!on && 'opacity-45 hover:opacity-80')}>
                                            <TagPill tag={{ name: tag.name, color: tag.color ?? '#6366f1' }} className="h-6 px-2.5 text-xs" />
                                        </button>
                                    );
                                })}
                            </div>
                        )}
                        <div className="grid gap-3 sm:grid-cols-3">
                            <SelectBox label={t('Set stage')} value={d.stage_id || 'none'} onChange={(v) => form.setData('stage_id', v === 'none' ? '' : v)} options={[{ value: 'none', label: t('Keep stage') }, ...p.stages.map((s) => ({ value: String(s.id), label: s.name }))]} />
                            <SelectBox label={t('Assign chat')} value={d.assign_to || 'none'} onChange={(v) => form.setData('assign_to', v === 'none' ? '' : v)} options={[{ value: 'none', label: t("Don't assign") }, ...p.members.map((m) => ({ value: String(m.id), label: t('Assign to :name', { name: m.name }) }))]} />
                            <SelectBox label={t('Consent')} value={d.opt || 'none'} onChange={(v) => form.setData('opt', v === 'none' ? '' : v)} options={[{ value: 'none', label: t('No consent change') }, { value: 'in', label: t('Record opt-in') }, { value: 'out', label: t('Opt out') }]} />
                        </div>
                    </fieldset>
                    <div className="grid gap-4 sm:grid-cols-3">
                        <Field label={t('Priority')} hint={t('Higher runs first')}>
                            <Input type="number" value={d.priority} onChange={(e) => form.setData('priority', Number(e.target.value))} />
                        </Field>
                        <Field label={t('Cooldown (minutes)')} hint={t('Reply at most once per person in this time')}>
                            <Input type="number" min={0} value={d.cooldown_minutes} onChange={(e) => form.setData('cooldown_minutes', Number(e.target.value))} />
                        </Field>
                        <div className="grid content-start gap-3 pt-6">
                            <label className="flex items-center gap-2 text-sm">
                                <Checkbox checked={d.stop_processing} onCheckedChange={(v) => form.setData('stop_processing', v === true)} />
                                {t('Stop other automations')}
                            </label>
                            <label className="flex items-center gap-2 text-sm">
                                <Checkbox checked={d.is_active} onCheckedChange={(v) => form.setData('is_active', v === true)} />
                                {t('Active')}
                            </label>
                        </div>
                    </div>
                    {p.numbers.length > 1 && (
                        <Field label={t('Only on these numbers (none = all)')}>
                            <div className="flex flex-wrap gap-3">
                                {p.numbers.map((n) => (
                                    <label key={n.id} className="flex items-center gap-2 text-sm">
                                        <Checkbox checked={d.number_ids.includes(n.id)} onCheckedChange={(v) => form.setData('number_ids', v ? [...d.number_ids, n.id] : d.number_ids.filter((x) => x !== n.id))} />
                                        {n.name || (n.phone ? formatPhone(n.phone) : '#' + n.id)}
                                    </label>
                                ))}
                            </div>
                        </Field>
                    )}
                    <DialogFooter>
                        <Button type="submit" variant="gradient" disabled={form.processing}>
                            {t('Save rule')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

const DAY_KEYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

function NumberReplies({ n, p }: { n: Num; p: Props }) {
    const { t } = useTrans();
    const form = useForm({ ...n.settings, hours: { ...n.settings.hours } } as Record<string, any>);
    const d = form.data;
    const errors = form.errors as Record<string, string | undefined>;
    const dayName: Record<string, string> = { mon: t('Monday'), tue: t('Tuesday'), wed: t('Wednesday'), thu: t('Thursday'), fri: t('Friday'), sat: t('Saturday'), sun: t('Sunday') };
    const setHours = (day: string, v: [string, string] | null) => form.setData('hours', { ...d.hours, [day]: v });

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                form.put(`/automation/numbers/${n.id}`, { preserveScroll: true });
            }}
            className="grid gap-5"
        >
            <section className="grid gap-3 rounded-2xl border bg-card/80 p-5 shadow-soft">
                <label className="flex items-center justify-between gap-3 font-medium">
                    {t('Welcome message')}
                    <Switch checked={!!d.welcome_enabled} onCheckedChange={(v) => form.setData('welcome_enabled', v)} disabled={!p.canManage} />
                </label>
                <p className="text-xs text-muted-foreground">{t('Sent once, to people messaging this number for the first time.')}</p>
                {d.welcome_enabled && (
                    <>
                        <SelectBox label={t('Template')} value={d.welcome_template_id ? String(d.welcome_template_id) : 'text'} onChange={(v) => form.setData('welcome_template_id', v === 'text' ? null : Number(v))} options={[{ value: 'text', label: t('Write a message') }, ...p.templates.map((x) => ({ value: String(x.id), label: t('Template: :name', { name: x.name }) }))]} />
                        {!d.welcome_template_id && <Textarea rows={3} value={d.welcome_text ?? ''} onChange={(e) => form.setData('welcome_text', e.target.value)} aria-label={t('Welcome message')} />}
                        <InputError message={errors.welcome_text} />
                    </>
                )}
            </section>

            <section className="grid gap-3 rounded-2xl border bg-card/80 p-5 shadow-soft">
                <label className="flex items-center justify-between gap-3 font-medium">
                    {t('Away message (outside business hours)')}
                    <Switch checked={!!d.away_enabled} onCheckedChange={(v) => form.setData('away_enabled', v)} disabled={!p.canManage} />
                </label>
                <div className="grid gap-2">
                    {DAY_KEYS.map((day) => {
                        const span = d.hours?.[day] as [string, string] | null;

                        return (
                            <div key={day} className="flex flex-wrap items-center gap-2 text-sm">
                                <span className="w-24">{dayName[day]}</span>
                                <Switch checked={!!span} onCheckedChange={(v) => setHours(day, v ? ['09:00', '18:00'] : null)} aria-label={t('Open on :day', { day: dayName[day] })} disabled={!p.canManage} />
                                {span ? (
                                    <>
                                        <Input type="time" value={span[0]} onChange={(e) => setHours(day, [e.target.value, span[1]])} className="h-8 w-28" aria-label={t('Opens')} />
                                        <span className="text-muted-foreground">–</span>
                                        <Input type="time" value={span[1]} onChange={(e) => setHours(day, [span[0], e.target.value])} className="h-8 w-28" aria-label={t('Closes')} />
                                    </>
                                ) : (
                                    <span className="text-muted-foreground">{t('Closed')}</span>
                                )}
                            </div>
                        );
                    })}
                </div>
                <div className="grid gap-3 sm:grid-cols-2">
                    <Field label={t('Time zone')} error={errors.timezone}>
                        <Input value={d.timezone} onChange={(e) => form.setData('timezone', e.target.value)} />
                    </Field>
                    <Field label={t('Send at most once per person every (minutes)')}>
                        <Input type="number" min={1} value={d.away_cooldown} onChange={(e) => form.setData('away_cooldown', Number(e.target.value))} />
                    </Field>
                </div>
                {d.away_enabled && (
                    <>
                        <Textarea rows={3} value={d.away_text ?? ''} onChange={(e) => form.setData('away_text', e.target.value)} aria-label={t('Away message')} />
                        <InputError message={errors.away_text} />
                    </>
                )}
            </section>

            <section className="grid gap-3 rounded-2xl border-gradient-ai p-5 shadow-soft">
                <label className="flex items-center justify-between gap-3 font-medium">
                    <span className="flex items-center gap-2">
                        <Sparkles className="size-4 text-ai" />
                        {t('AI auto-reply')}
                    </span>
                    <Switch checked={!!d.ai_enabled} onCheckedChange={(v) => form.setData('ai_enabled', v)} disabled={!p.canManage} />
                </label>
                <p className="text-xs text-muted-foreground">
                    {t('Answers customers from your knowledge base (replaces welcome and away messages). If it is not sure, the chat goes to your team. It stays quiet for 30 minutes after a person replies.')}{' '}
                    <Link href="/ai" className="text-ai underline">
                        {t('Knowledge base')}
                    </Link>
                </p>
                {d.ai_enabled && (
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Field label={t('Assistant name')}>
                            <Input value={d.ai_name ?? ''} onChange={(e) => form.setData('ai_name', e.target.value)} />
                        </Field>
                        <Field label={t('Tone')}>
                            <Input value={d.ai_tone ?? ''} onChange={(e) => form.setData('ai_tone', e.target.value)} placeholder={t('friendly and concise')} />
                        </Field>
                        <Field label={t('Language')} hint={t('Empty = reply in the customer\'s language')}>
                            <Input value={d.ai_language ?? ''} onChange={(e) => form.setData('ai_language', e.target.value)} placeholder="Hinglish" />
                        </Field>
                        <Field label={t('Hand over when confidence is below')} hint={t(':n% — higher means fewer but safer AI replies', { n: Math.round(Number(d.ai_threshold ?? 0.7) * 100) })}>
                            <input type="range" min={0.3} max={0.95} step={0.05} value={d.ai_threshold ?? 0.7} onChange={(e) => form.setData('ai_threshold', Number(e.target.value))} className="accent-[var(--ai-to)]" aria-label={t('Confidence threshold')} />
                        </Field>
                        <div className="sm:col-span-2">
                            <Field label={t('Extra instructions')}>
                                <Textarea rows={3} value={d.ai_instructions ?? ''} onChange={(e) => form.setData('ai_instructions', e.target.value)} placeholder={t('e.g. Always mention free delivery above ₹999. Never discuss competitors.')} />
                            </Field>
                        </div>
                        <div className="sm:col-span-2">
                            <Field label={t('Message when handing over (optional)')}>
                                <Input value={d.ai_handoff_text ?? ''} onChange={(e) => form.setData('ai_handoff_text', e.target.value)} />
                            </Field>
                        </div>
                    </div>
                )}
            </section>

            <section className="grid gap-3 rounded-2xl border bg-card/80 p-5 shadow-soft">
                <label className="flex items-center justify-between gap-3 font-medium">
                    {t('Holiday mode')}
                    <Switch checked={!!d.holiday_enabled} onCheckedChange={(v) => form.setData('holiday_enabled', v)} disabled={!p.canManage} />
                </label>
                <p className="text-xs text-muted-foreground">{t('Replaces the away message until the date you choose (once per person per 12 hours).')}</p>
                {d.holiday_enabled && (
                    <div className="grid gap-3 sm:grid-cols-[1fr_200px]">
                        <Textarea rows={3} value={d.holiday_text ?? ''} onChange={(e) => form.setData('holiday_text', e.target.value)} aria-label={t('Holiday message')} />
                        <Field label={t('Until (inclusive)')}>
                            <Input type="date" value={d.holiday_until ?? ''} onChange={(e) => form.setData('holiday_until', e.target.value || null)} />
                        </Field>
                        <InputError message={errors.holiday_text} />
                    </div>
                )}
            </section>

            <section className="grid gap-3 rounded-2xl border bg-card/80 p-5 shadow-soft">
                <label className="flex items-center justify-between gap-3 font-medium">
                    {t('Missed-call reply')}
                    <Switch checked={!!d.missed_call_enabled} onCheckedChange={(v) => form.setData('missed_call_enabled', v)} disabled={!p.canManage} />
                </label>
                <p className="text-xs text-muted-foreground">{t('When someone calls this WhatsApp number, send them a message (once per 30 minutes).')}</p>
                {d.missed_call_enabled && (
                    <>
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox checked={!!d.missed_call_reject} onCheckedChange={(v) => form.setData('missed_call_reject', v === true)} />
                            {t('Decline the call automatically')}
                        </label>
                        <Textarea rows={2} value={d.missed_call_text ?? ''} onChange={(e) => form.setData('missed_call_text', e.target.value)} aria-label={t('Missed-call message')} />
                    </>
                )}
            </section>

            {p.canManage && (
                <div className="flex justify-end">
                    <Button type="submit" variant="gradient" disabled={form.processing || !form.isDirty}>
                        {t('Save automatic replies')}
                    </Button>
                </div>
            )}
        </form>
    );
}

function ScheduleDialog({ open, onOpenChange, p }: { open: boolean; onOpenChange: (o: boolean) => void; p: Props }) {
    const { t } = useTrans();
    const today = new Date().toISOString().slice(0, 10);
    const form = useForm({ name: '', wa_number_id: '', audience_type: 'segment', segment_id: '', phones: '', template_id: '', text: '', recurrence: 'once', time: '10:00', weekday: '1', day_of_month: '1', start_date: today, end_date: '', timezone: p.timezone });
    const d = form.data;
    const errors = form.errors as Record<string, string | undefined>;

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto rounded-2xl sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{t('New scheduled message')}</DialogTitle>
                </DialogHeader>
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.transform((x) => ({
                            name: x.name, wa_number_id: x.wa_number_id || null, template_id: x.template_id || null, text: x.text || null, recurrence: x.recurrence, time: x.time,
                            weekday: x.recurrence === 'weekly' ? Number(x.weekday) : null, day_of_month: x.recurrence === 'monthly' ? Number(x.day_of_month) : null,
                            start_date: x.start_date, end_date: x.end_date || null, timezone: x.timezone,
                            audience: { type: x.audience_type, segment_id: x.segment_id || null, phones: x.phones || null },
                        }) as unknown as typeof x);
                        form.post('/automation/scheduled', { preserveScroll: true, onSuccess: () => { form.reset(); onOpenChange(false); } });
                    }}
                    className="grid gap-4"
                >
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label={t('Name')} error={errors.name}>
                            <Input value={d.name} onChange={(e) => form.setData('name', e.target.value)} placeholder={t('e.g. Monday offers')} required />
                        </Field>
                        <Field label={t('From number')}>
                            <SelectBox label={t('From number')} value={d.wa_number_id || 'auto'} onChange={(v) => form.setData('wa_number_id', v === 'auto' ? '' : v)} options={[{ value: 'auto', label: t('First connected number') }, ...p.numbers.map((n) => ({ value: String(n.id), label: n.name || formatPhone(n.phone ?? '') }))]} />
                        </Field>
                        <Field label={t('To')} error={errors.audience ?? errors['audience.segment_id'] ?? errors['audience.phones']}>
                            <SelectBox label={t('To')} value={d.audience_type} onChange={(v) => form.setData('audience_type', v)} options={[{ value: 'segment', label: t('A segment') }, { value: 'phones', label: t('Specific numbers') }, { value: 'all', label: t('All contacts') }]} />
                        </Field>
                        {d.audience_type === 'segment' && (
                            <Field label={t('Segment')}>
                                <SelectBox label={t('Segment')} value={d.segment_id} onChange={(v) => form.setData('segment_id', v)} placeholder={t('Choose a segment')} options={p.segments.map((s) => ({ value: String(s.id), label: s.name }))} />
                            </Field>
                        )}
                        {d.audience_type === 'phones' && (
                            <Field label={t('Numbers')}>
                                <Textarea rows={2} value={d.phones} onChange={(e) => form.setData('phones', e.target.value)} placeholder="98765 43210" />
                            </Field>
                        )}
                    </div>
                    <Field label={t('Message')} error={errors.text}>
                        <SelectBox label={t('Template')} value={d.template_id || 'text'} onChange={(v) => form.setData('template_id', v === 'text' ? '' : v)} options={[{ value: 'text', label: t('Write a message') }, ...p.templates.map((x) => ({ value: String(x.id), label: t('Template: :name', { name: x.name }) }))]} />
                        {!d.template_id && <Textarea rows={3} value={d.text} onChange={(e) => form.setData('text', e.target.value)} aria-label={t('Message')} />}
                    </Field>
                    <div className="grid gap-4 sm:grid-cols-3">
                        <Field label={t('Repeat')}>
                            <SelectBox label={t('Repeat')} value={d.recurrence} onChange={(v) => form.setData('recurrence', v)} options={[{ value: 'once', label: t('Once') }, { value: 'daily', label: t('Every day') }, { value: 'weekly', label: t('Every week') }, { value: 'monthly', label: t('Every month') }]} />
                        </Field>
                        {d.recurrence === 'weekly' && (
                            <Field label={t('On')}>
                                <SelectBox label={t('On')} value={d.weekday} onChange={(v) => form.setData('weekday', v)} options={[t('Sunday'), t('Monday'), t('Tuesday'), t('Wednesday'), t('Thursday'), t('Friday'), t('Saturday')].map((l, i) => ({ value: String(i), label: l }))} />
                            </Field>
                        )}
                        {d.recurrence === 'monthly' && (
                            <Field label={t('Day of month')}>
                                <Input type="number" min={1} max={31} value={d.day_of_month} onChange={(e) => form.setData('day_of_month', e.target.value)} />
                            </Field>
                        )}
                        <Field label={t('At')}>
                            <Input type="time" value={d.time} onChange={(e) => form.setData('time', e.target.value)} />
                        </Field>
                        <Field label={d.recurrence === 'once' ? t('Date') : t('Starting')} error={errors.start_date}>
                            <Input type="date" value={d.start_date} onChange={(e) => form.setData('start_date', e.target.value)} />
                        </Field>
                        {d.recurrence !== 'once' && (
                            <Field label={t('Ending (optional)')} error={errors.end_date}>
                                <Input type="date" value={d.end_date} onChange={(e) => form.setData('end_date', e.target.value)} />
                            </Field>
                        )}
                        <Field label={t('Time zone')} error={errors.timezone}>
                            <Input value={d.timezone} onChange={(e) => form.setData('timezone', e.target.value)} />
                        </Field>
                    </div>
                    <p className="text-xs text-muted-foreground">{t('Each run is sent as a small campaign: opted-out contacts are skipped and messages are paced safely.')}</p>
                    <DialogFooter>
                        <Button type="submit" variant="gradient" disabled={form.processing}>
                            {t('Save schedule')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function GreetingForm({ p }: { p: Props }) {
    const { t } = useTrans();
    const form = useForm({ name: '', field_key: p.dateFields[0]?.key ?? '', wa_number_id: '', template_id: '', text: 'Happy birthday {{first_name|}}! 🎂 Wishing you a wonderful year ahead. — Team', time: '10:00', timezone: p.timezone, is_active: true });
    const d = form.data;
    const errors = form.errors as Record<string, string | undefined>;

    if (p.dateFields.length === 0) {
        return (
            <EmptyState
                icon={Cake}
                title={t('Add a date field first')}
                description={t('Create a Date custom field such as Birthday or Anniversary, fill it for your contacts, then come back.')}
                action={
                    <Button variant="outline" asChild>
                        <Link href="/contacts/settings/fields">{t('Custom fields')}</Link>
                    </Button>
                }
            />
        );
    }

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                form.transform((x) => ({ ...x, wa_number_id: x.wa_number_id || null, template_id: x.template_id || null }) as typeof x);
                form.post('/automation/greetings', { preserveScroll: true, onSuccess: () => form.reset('name') });
            }}
            className="grid gap-4 rounded-2xl border bg-card/80 p-5 shadow-soft"
        >
            <h2 className="font-medium">{t('New date greeting')}</h2>
            <div className="grid gap-4 sm:grid-cols-3">
                <Field label={t('Name')} error={errors.name}>
                    <Input value={d.name} onChange={(e) => form.setData('name', e.target.value)} placeholder={t('e.g. Birthday wishes')} required />
                </Field>
                <Field label={t('Date field')} error={errors.field_key}>
                    <SelectBox label={t('Date field')} value={d.field_key} onChange={(v) => form.setData('field_key', v)} options={p.dateFields.map((f) => ({ value: f.key, label: f.label }))} />
                </Field>
                <Field label={t('Send at')}>
                    <Input type="time" value={d.time} onChange={(e) => form.setData('time', e.target.value)} />
                </Field>
            </div>
            <Field label={t('Message')} error={errors.text}>
                <SelectBox label={t('Template')} value={d.template_id || 'text'} onChange={(v) => form.setData('template_id', v === 'text' ? '' : v)} options={[{ value: 'text', label: t('Write a message') }, ...p.templates.map((x) => ({ value: String(x.id), label: t('Template: :name', { name: x.name }) }))]} />
                {!d.template_id && <Textarea rows={2} value={d.text} onChange={(e) => form.setData('text', e.target.value)} aria-label={t('Message')} />}
            </Field>
            <p className="text-xs text-muted-foreground">{t('Sent every year on the day and month in the field (the year is ignored).')}</p>
            <Button type="submit" variant="gradient" className="w-fit" disabled={form.processing}>
                {t('Save greeting')}
            </Button>
        </form>
    );
}

export default function AutomationPage(p: Props) {
    const { t, locale } = useTrans();
    const [editing, setEditing] = useState<Rule | null | undefined>(undefined);
    const [scheduling, setScheduling] = useState(false);
    const [numberId, setNumberId] = useState(p.numbers[0]?.id ?? 0);
    const tabs = [
        { id: 'keywords', label: t('Keyword replies'), icon: KeyRound },
        { id: 'replies', label: t('Welcome, away & calls'), icon: MessageCircleReply },
        { id: 'scheduled', label: t('Scheduled'), icon: CalendarClock },
        { id: 'greetings', label: t('Birthdays'), icon: Cake },
    ];
    const matchLabel: Record<string, string> = { exact: t('is exactly'), contains: t('contains'), starts_with: t('starts with'), regex: t('matches pattern') };
    const recLabel: Record<string, string> = { once: t('Once'), daily: t('Every day'), weekly: t('Every week'), monthly: t('Every month') };
    const number = p.numbers.find((n) => n.id === numberId);

    return (
        <>
            <Head title={t('Automation')} />
            <PageBody>
                <PageHeader icon={Bot} tone="violet" title={t('Automation')} description={t('Answer common questions instantly, greet new customers, cover your off-hours and send messages on a schedule.')} />
                <nav role="tablist" aria-label={t('Automation')} className="-mx-1 flex gap-1 overflow-x-auto px-1">
                    {tabs.map((tab) => (
                        <Link key={tab.id} href={`/automation/${tab.id}`} role="tab" aria-selected={p.tab === tab.id} preserveScroll className={cn('inline-flex h-9 shrink-0 items-center gap-2 rounded-xl px-3 text-sm', p.tab === tab.id ? 'bg-[color-mix(in_oklab,var(--ai-from)_14%,transparent)] font-medium text-ai' : 'text-muted-foreground hover:bg-accent')}>
                            <tab.icon className="size-4" />
                            {tab.label}
                        </Link>
                    ))}
                </nav>

                {p.tab === 'keywords' && (
                    <section className="grid gap-3">
                        <div className="flex items-center justify-between gap-2">
                            <p className="text-sm text-muted-foreground">{t('Rules run in priority order when a message arrives. STOP / START keywords are handled before any rule.')}</p>
                            {p.canManage && (
                                <Button variant="gradient" onClick={() => setEditing(null)}>
                                    <Plus />
                                    {t('New rule')}
                                </Button>
                            )}
                        </div>
                        {p.rules.length === 0 ? (
                            <EmptyState icon={KeyRound} title={t('No keyword rules yet')} description={t('Example: when a message contains "price", reply with your price list and tag the contact "Lead".')} />
                        ) : (
                            <ul className="grid gap-2">
                                {p.rules.map((r) => (
                                    <li key={r.id} className={cn('flex flex-wrap items-center gap-3 rounded-2xl border bg-card/80 p-4 shadow-soft', !r.is_active && 'opacity-60')}>
                                        <div className="min-w-0 flex-1">
                                            <p className="flex items-center gap-2 font-medium">
                                                {r.name}
                                                {!r.is_active && <Badge variant="outline">{t('Off')}</Badge>}
                                                {r.priority !== 0 && <Badge variant="outline">{t('priority :n', { n: r.priority })}</Badge>}
                                            </p>
                                            <p className="truncate text-sm text-muted-foreground">
                                                {t('When a message :match', { match: matchLabel[r.match_type] })} <span className="font-medium text-foreground">{r.keywords.join(', ')}</span>
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {r.reply_type === 'none' ? t('No reply') : r.reply_type === 'template' ? t('Replies with a template') : t('Replies with a message')}
                                                {r.cooldown_minutes > 0 && ` · ${t('cooldown :n min', { n: r.cooldown_minutes })}`} · {t(':n hits', { n: r.hits })}
                                                {r.last_hit_at && ` · ${t('last :when', { when: relativeTime(r.last_hit_at, locale) ?? '' })}`}
                                            </p>
                                        </div>
                                        {p.canManage && (
                                            <div className="flex items-center gap-1">
                                                <Switch checked={r.is_active} onCheckedChange={() => router.post(`/automation/rules/${r.id}/toggle`, {}, { preserveScroll: true })} aria-label={t('Active')} />
                                                <Button variant="ghost" size="icon" className="size-8" onClick={() => setEditing(r)} aria-label={t('Edit :name', { name: r.name })}>
                                                    <Pencil className="size-4" />
                                                </Button>
                                                <Button variant="ghost" size="icon" className="size-8" onClick={() => confirm(t('Delete the rule ":name"?', { name: r.name })) && router.delete(`/automation/rules/${r.id}`, { preserveScroll: true })} aria-label={t('Delete :name', { name: r.name })}>
                                                    <Trash2 className="size-4" />
                                                </Button>
                                            </div>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                )}

                {p.tab === 'replies' &&
                    (p.numbers.length === 0 ? (
                        <EmptyState icon={MessageCircleReply} title={t('Connect a number first')} action={<Button variant="gradient" asChild><Link href="/numbers">{t('Numbers')}</Link></Button>} />
                    ) : (
                        <div className="grid gap-4">
                            {p.numbers.length > 1 && (
                                <div className="w-72">
                                    <SelectBox label={t('Number')} value={String(numberId)} onChange={(v) => setNumberId(Number(v))} options={p.numbers.map((n) => ({ value: String(n.id), label: n.name || formatPhone(n.phone ?? '') }))} />
                                </div>
                            )}
                            {number && <NumberReplies key={number.id} n={number} p={p} />}
                        </div>
                    ))}

                {p.tab === 'scheduled' && (
                    <section className="grid gap-3">
                        <div className="flex items-center justify-between gap-2">
                            <p className="text-sm text-muted-foreground">{t('One-off or recurring messages to a segment or specific numbers.')}</p>
                            {p.canManage && (
                                <Button variant="gradient" onClick={() => setScheduling(true)}>
                                    <Plus />
                                    {t('New schedule')}
                                </Button>
                            )}
                        </div>
                        {p.scheduled.length === 0 ? (
                            <EmptyState icon={CalendarClock} title={t('Nothing scheduled')} description={t('Example: every Monday at 10:00, send this week\'s offers to the "Regulars" segment.')} />
                        ) : (
                            <ul className="grid gap-2">
                                {p.scheduled.map((s) => (
                                    <li key={s.id} className="flex flex-wrap items-center gap-3 rounded-2xl border bg-card/80 p-4 shadow-soft">
                                        <div className="min-w-0 flex-1">
                                            <p className="flex items-center gap-2 font-medium">
                                                {s.name}
                                                <Badge variant={s.status === 'active' ? 'brand' : 'outline'}>{s.status === 'active' ? t('Active') : s.status === 'paused' ? t('Paused') : t('Done')}</Badge>
                                            </p>
                                            <p className="text-sm text-muted-foreground">
                                                {recLabel[s.recurrence]} · {s.time} ({s.timezone}) · {t(':n runs', { n: s.runs })}
                                            </p>
                                            {s.next_run_at && s.status === 'active' && <p className="text-xs text-muted-foreground">{t('Next: :when', { when: relativeTime(s.next_run_at, locale) ?? '' })}</p>}
                                        </div>
                                        {p.canManage && (
                                            <div className="flex gap-1">
                                                {s.status !== 'done' && (
                                                    <Button variant="ghost" size="icon" className="size-8" onClick={() => router.post(`/automation/scheduled/${s.id}/toggle`, {}, { preserveScroll: true })} aria-label={s.status === 'active' ? t('Pause') : t('Resume')}>
                                                        {s.status === 'active' ? <Pause className="size-4" /> : <Play className="size-4" />}
                                                    </Button>
                                                )}
                                                <Button variant="ghost" size="icon" className="size-8" onClick={() => confirm(t('Delete ":name"?', { name: s.name })) && router.delete(`/automation/scheduled/${s.id}`, { preserveScroll: true })} aria-label={t('Delete :name', { name: s.name })}>
                                                    <Trash2 className="size-4" />
                                                </Button>
                                            </div>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                )}

                {p.tab === 'greetings' && (
                    <section className="grid gap-4">
                        {p.greetings.length > 0 && (
                            <ul className="grid gap-2">
                                {p.greetings.map((g) => (
                                    <li key={g.id} className="flex items-center gap-3 rounded-2xl border bg-card/80 p-4 shadow-soft">
                                        <Cake className="size-5 text-[var(--tile-rose)]" />
                                        <div className="min-w-0 flex-1">
                                            <p className="font-medium">{g.name}</p>
                                            <p className="text-sm text-muted-foreground">
                                                {t('Field :field at :time', { field: p.dateFields.find((f) => f.key === g.field_key)?.label ?? g.field_key, time: g.time })} · {t(':n sent so far', { n: g.sent_total })}
                                            </p>
                                        </div>
                                        {p.canManage && (
                                            <>
                                                <Switch checked={g.is_active} onCheckedChange={(v) => router.put(`/automation/greetings/${g.id}`, { ...g, is_active: v } as unknown as Record<string, string>, { preserveScroll: true })} aria-label={t('Active')} />
                                                <Button variant="ghost" size="icon" className="size-8" onClick={() => router.delete(`/automation/greetings/${g.id}`, { preserveScroll: true })} aria-label={t('Delete :name', { name: g.name })}>
                                                    <Trash2 className="size-4" />
                                                </Button>
                                            </>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                        {p.canManage && <GreetingForm p={p} />}
                    </section>
                )}
            </PageBody>
            {editing !== undefined && <RuleDialog key={editing?.id ?? 'new'} rule={editing} open onOpenChange={(o) => !o && setEditing(undefined)} p={p} />}
            <ScheduleDialog open={scheduling} onOpenChange={setScheduling} p={p} />
        </>
    );
}

AutomationPage.layout = { breadcrumbs: [{ title: 'Automation', href: '/automation' }] };
