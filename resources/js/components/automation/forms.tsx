import { Link, useForm } from '@inertiajs/react';
import { Cake, Sparkles } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { MessageEditor } from '@/components/messaging/message-editor';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/hooks/use-trans';
import { formatPhone } from '@/lib/phone';
import type { AutomationProps, Num } from './shared';
import { Field, SelectBox } from './shared';

/** Welcome / away / AI / holiday / missed-call settings per number, schedules and date greetings. */

const DAY_KEYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

export function NumberReplies({ n, p }: { n: Num; p: AutomationProps }) {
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
                        {!d.welcome_template_id && <MessageEditor rows={3} value={d.welcome_text ?? ''} onChange={(v) => form.setData('welcome_text', v)} aria-label={t('Welcome message')} numberId={n.id} hint={t('e.g. {{greeting}} {{first_name|there}}! Welcome to {{business_name}}.')} />}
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
                    <Field label={t('Send at most once per person every (minutes)')} help={t('Someone who writes again while you are closed won\'t get the away message twice within this time.')}>
                        <Input type="number" min={1} value={d.away_cooldown} onChange={(e) => form.setData('away_cooldown', Number(e.target.value))} />
                    </Field>
                </div>
                {d.away_enabled && (
                    <>
                        <MessageEditor rows={3} value={d.away_text ?? ''} onChange={(v) => form.setData('away_text', v)} aria-label={t('Away message')} numberId={n.id} hint={t('e.g. Thanks {{first_name|there}}! We open at 9 AM and will reply then.')} />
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
                        <MessageEditor rows={3} value={d.holiday_text ?? ''} onChange={(v) => form.setData('holiday_text', v)} aria-label={t('Holiday message')} numberId={n.id} />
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
                        <MessageEditor rows={2} value={d.missed_call_text ?? ''} onChange={(v) => form.setData('missed_call_text', v)} aria-label={t('Missed-call message')} numberId={n.id} />
                        <InputError message={errors.missed_call_text} />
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

export function ScheduleDialog({ open, onOpenChange, p }: { open: boolean; onOpenChange: (o: boolean) => void; p: AutomationProps }) {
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
                        {!d.template_id && <MessageEditor rows={3} value={d.text} onChange={(v) => form.setData('text', v)} aria-label={t('Message')} hint={t('e.g. {Hi|Hello} {{first_name|there}}, this week\'s offers are live!')} />}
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

export function GreetingForm({ p }: { p: AutomationProps }) {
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
                {!d.template_id && <MessageEditor rows={2} value={d.text} onChange={(v) => form.setData('text', v)} aria-label={t('Message')} />}
            </Field>
            <p className="text-xs text-muted-foreground">{t('Sent every year on the day and month in the field (the year is ignored).')}</p>
            <Button type="submit" variant="gradient" className="w-fit" disabled={form.processing}>
                {t('Save greeting')}
            </Button>
        </form>
    );
}

