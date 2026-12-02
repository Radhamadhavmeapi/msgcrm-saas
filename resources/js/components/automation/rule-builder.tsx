import { useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Bell, Bot, CheckCircle2, Clock, GitBranch, KeyRound, LayoutTemplate, MessageSquareText, MessagesSquare, Plus, Sparkles, Tag, Trash2, UserCheck, UserMinus, UserPlus, Webhook } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { MessageEditor } from '@/components/messaging/message-editor';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';
import type { AutomationProps, Condition, Rule, Step } from './shared';
import { COOLDOWNS, cooldownLabel, Field, Help, numberLabel, ruleSentence, SelectBox, stepTypeLabel } from './shared';

const EMPTY = '';

export type RuleDraft = Omit<Rule, 'id' | 'hits' | 'fired_7d' | 'last_hit_at' | 'priority' | 'is_active'> & { is_active?: boolean };

const STEP_ICONS: Record<string, typeof Bell> = {
    reply_text: MessageSquareText,
    reply_template: LayoutTemplate,
    start_flow: GitBranch,
    add_tag: Tag,
    move_stage: CheckCircle2,
    assign_agent: UserCheck,
    notify_me: Bell,
    webhook: Webhook,
    opt_out: UserMinus,
    opt_in: UserPlus,
};

function StepCard({ n, title, subtitle, help, children, optional }: { n: number; title: string; subtitle: string; help: string; children: ReactNode; optional?: boolean }) {
    const { t } = useTrans();

    return (
        <section className="grid gap-3 rounded-2xl border bg-card/80 p-4 shadow-soft sm:p-5">
            <header className="flex items-start gap-3">
                <span className="grid size-7 shrink-0 place-items-center rounded-full bg-[color-mix(in_oklab,var(--primary)_16%,transparent)] text-sm font-semibold text-brand">{n}</span>
                <div className="min-w-0 flex-1">
                    <h3 className="flex items-center gap-2 font-semibold tracking-tight">
                        {title}
                        {optional && <Badge variant="outline" className="font-normal">{t('Optional')}</Badge>}
                        <Help>{help}</Help>
                    </h3>
                    <p className="text-xs text-muted-foreground">{subtitle}</p>
                </div>
            </header>
            {children}
        </section>
    );
}

function Choice({ on, onClick, icon: Icon, title, desc }: { on: boolean; onClick: () => void; icon: typeof Bell; title: string; desc: string }) {
    return (
        <button
            type="button"
            onClick={onClick}
            aria-pressed={on}
            className={cn('flex items-start gap-2.5 rounded-xl border p-3 text-left transition-colors', on ? 'border-[color-mix(in_oklab,var(--primary)_55%,transparent)] bg-[color-mix(in_oklab,var(--primary)_8%,transparent)]' : 'hover:bg-accent/50')}
        >
            <Icon className={cn('mt-0.5 size-4 shrink-0', on ? 'text-brand' : 'text-muted-foreground')} />
            <span className="grid gap-0.5">
                <span className="text-sm font-medium">{title}</span>
                <span className="text-xs text-muted-foreground">{desc}</span>
            </span>
        </button>
    );
}

function TagPicker({ ids, onChange, tags }: { ids: number[]; onChange: (ids: number[]) => void; tags: AutomationProps['tags'] }) {
    const { t } = useTrans();
    if (tags.length === 0) return <p className="text-xs text-muted-foreground">{t('No tags yet. Create tags on the Contacts page.')}</p>;

    return (
        <div className="flex flex-wrap gap-1.5">
            {tags.map((tag) => {
                const on = ids.includes(tag.id);

                return (
                    <button
                        key={tag.id}
                        type="button"
                        aria-pressed={on}
                        onClick={() => onChange(on ? ids.filter((x) => x !== tag.id) : [...ids, tag.id])}
                        className={cn('inline-flex h-7 items-center gap-1.5 rounded-full border px-2.5 text-xs transition-colors', on ? 'border-transparent text-white' : 'hover:bg-accent')}
                        style={on ? { background: tag.color ?? 'var(--primary)' } : undefined}
                    >
                        {!on && <span className="size-2 rounded-full" style={{ background: tag.color ?? 'var(--primary)' }} />}
                        {tag.name}
                    </button>
                );
            })}
        </div>
    );
}

export function RuleBuilder({ rule, draft, open, onOpenChange, p, onSaved }: { rule: Rule | null; draft?: RuleDraft | null; open: boolean; onOpenChange: (o: boolean) => void; p: AutomationProps; onSaved?: () => void }) {
    const { t } = useTrans();
    const src = rule ?? draft;
    const form = useForm({
        name: (rule?.name ?? draft?.name ?? '') as string,
        trigger: (src?.trigger ?? 'keyword') as Rule['trigger'],
        match_type: src?.match_type ?? 'contains',
        keywords: (src?.keywords ?? []).join(', '),
        number_ids: (src?.number_ids ?? []) as number[],
        conditions: (src?.conditions ?? []) as Condition[],
        steps: (src?.steps?.length ? src.steps : [{ type: 'reply_text', text: EMPTY }]) as Step[],
        cooldown_minutes: src?.cooldown_minutes ?? 0,
        custom_hours: '',
        stop_processing: src?.stop_processing ?? true,
        is_active: rule?.is_active ?? draft?.is_active ?? true,
    });
    const d = form.data;
    const errors = form.errors as Record<string, string | undefined>;
    const err = (prefix: string) => errors[prefix] ?? Object.entries(errors).find(([k]) => k.startsWith(`${prefix}.`))?.[1];
    const keywords = d.match_type === 'regex' ? d.keywords.split('\n').map((k) => k.trim()).filter(Boolean) : d.keywords.split(',').map((k) => k.trim()).filter(Boolean);
    const customCooldown = !(COOLDOWNS as readonly number[]).includes(d.cooldown_minutes);
    const hasMessageStep = d.steps.some((s) => ['reply_text', 'reply_template', 'start_flow'].includes(s.type));

    const sentence = ruleSentence({ trigger: d.trigger, match_type: d.match_type, keywords, number_ids: d.number_ids, conditions: d.conditions, steps: d.steps, cooldown_minutes: d.cooldown_minutes, stop_processing: d.stop_processing }, p, t);

    const setStep = (i: number, patch: Partial<Step>) => form.setData('steps', d.steps.map((s, j) => (j === i ? { ...s, ...patch } : s)));
    const moveStep = (i: number, dir: -1 | 1) => {
        const next = [...d.steps];
        const [x] = next.splice(i, 1);
        next.splice(i + dir, 0, x);
        form.setData('steps', next);
    };
    const addStep = (type: string) => {
        const base: Step = { type };
        if (type === 'reply_text') base.text = '';
        if (type === 'add_tag') base.tag_ids = [];
        form.setData('steps', [...d.steps, base]);
    };
    const setCond = (i: number, patch: Partial<Condition>) => form.setData('conditions', d.conditions.map((c, j) => (j === i ? { ...c, ...patch } : c)));

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((x) => ({
            name: x.name,
            trigger: x.trigger,
            match_type: x.trigger === 'keyword' ? x.match_type : null,
            keywords: x.trigger === 'keyword' ? keywords : [],
            number_ids: x.number_ids,
            conditions: x.conditions,
            steps: x.steps,
            cooldown_minutes: x.cooldown_minutes,
            stop_processing: x.stop_processing,
            is_active: x.is_active,
        }) as unknown as typeof x);
        const done = {
            preserveScroll: true,
            onSuccess: () => {
                onOpenChange(false);
                onSaved?.();
            },
        };
        rule ? form.put(`/automation/rules/${rule.id}`, done) : form.post('/automation/rules', done);
    };

    const triggers: { id: Rule['trigger']; icon: typeof Bell; title: string; desc: string }[] = [
        { id: 'keyword', icon: KeyRound, title: t('A message has keywords'), desc: t('e.g. “price”, “menu”, “order”') },
        { id: 'any_message', icon: MessagesSquare, title: t('Any message arrives'), desc: t('Every incoming message') },
        { id: 'first_message', icon: Sparkles, title: t('A new contact writes'), desc: t('Their very first message to this number') },
        { id: 'resolved', icon: CheckCircle2, title: t('A chat is resolved'), desc: t('When your team marks it as resolved') },
    ];

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[92vh] overflow-y-auto rounded-2xl sm:max-w-3xl" onOpenAutoFocus={(e) => {
                // Start in the name field, not on a help "?" (which would pop its tooltip).
                e.preventDefault();
                document.getElementById('rule-name')?.focus();
            }}>
                <DialogHeader>
                    <DialogTitle>{rule ? t('Edit rule') : t('New rule')}</DialogTitle>
                    <DialogDescription className="sr-only">{t('Build a rule in three steps: when, if, then.')}</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4">
                    <div className="sticky -top-6 z-10 -mx-1 rounded-xl border border-[color-mix(in_oklab,var(--primary)_35%,transparent)] bg-[color-mix(in_oklab,var(--primary)_8%,var(--background))] px-4 py-3 shadow-sm backdrop-blur" aria-live="polite">
                        <p className="flex items-center gap-1.5 text-[11px] font-semibold tracking-wide text-brand uppercase">
                            <Bot className="size-3.5" />
                            {t('What this rule does')}
                        </p>
                        <p className="text-sm leading-relaxed">{sentence}</p>
                    </div>

                    <Field label={t('Rule name')} htmlFor="rule-name" error={errors.name} help={t('Only you see this name. Pick something you will recognise in the list.')}>
                        <Input id="rule-name" value={d.name} onChange={(e) => form.setData('name', e.target.value)} placeholder={t('e.g. Price questions')} required maxLength={100} />
                    </Field>

                    <StepCard n={1} title={t('WHEN')} subtitle={t('What starts this rule?')} help={t('Rules are checked every time a message arrives (or a chat is resolved). STOP / START words are always handled first.')}>
                        <div className="grid gap-2 sm:grid-cols-2">
                            {triggers.map((x) => (
                                <Choice key={x.id} on={d.trigger === x.id} onClick={() => form.setData('trigger', x.id)} icon={x.icon} title={x.title} desc={x.desc} />
                            ))}
                        </div>
                        {d.trigger === 'keyword' && (
                            <div className="grid gap-3 sm:grid-cols-[200px_1fr]">
                                <Field label={t('The message')} help={t('“Contains” finds the word anywhere. “Is exactly” needs the whole message to match. Upper/lower case never matters.')}>
                                    <SelectBox
                                        label={t('The message')}
                                        value={d.match_type}
                                        onChange={(v) => form.setData('match_type', v)}
                                        options={[
                                            { value: 'contains', label: t('contains') },
                                            { value: 'exact', label: t('is exactly') },
                                            { value: 'starts_with', label: t('starts with') },
                                            { value: 'regex', label: t('matches a pattern (advanced)') },
                                        ]}
                                    />
                                </Field>
                                <Field label={d.match_type === 'regex' ? t('Patterns (one per line)') : t('Any of these words')} error={err('keywords')} hint={d.match_type === 'regex' ? undefined : t('Separate with commas. Add Hindi/Hinglish spellings too, e.g. kitna, rate.')}>
                                    {d.match_type === 'regex' ? (
                                        <Textarea rows={2} value={d.keywords} onChange={(e) => form.setData('keywords', e.target.value)} className="font-mono text-sm" aria-label={t('Patterns (one per line)')} />
                                    ) : (
                                        <Input value={d.keywords} onChange={(e) => form.setData('keywords', e.target.value)} aria-label={t('Any of these words')} />
                                    )}
                                    {keywords.length > 0 && d.match_type !== 'regex' && (
                                        <div className="flex flex-wrap gap-1">
                                            {keywords.map((k) => (
                                                <Badge key={k} variant="outline" className="font-normal">
                                                    {k}
                                                </Badge>
                                            ))}
                                        </div>
                                    )}
                                </Field>
                            </div>
                        )}
                        {p.numbers.length > 1 && (
                            <Field label={t('On which numbers?')} help={t('Leave all unticked to use the rule on every number.')}>
                                <div className="flex flex-wrap gap-3">
                                    {p.numbers.map((n) => (
                                        <label key={n.id} className="flex items-center gap-2 text-sm">
                                            <Checkbox checked={d.number_ids.includes(n.id)} onCheckedChange={(v) => form.setData('number_ids', v ? [...d.number_ids, n.id] : d.number_ids.filter((x) => x !== n.id))} />
                                            {numberLabel(n)}
                                        </label>
                                    ))}
                                    {d.number_ids.length === 0 && <span className="text-xs text-muted-foreground">{t('All numbers')}</span>}
                                </div>
                            </Field>
                        )}
                    </StepCard>

                    <StepCard n={2} optional title={t('IF')} subtitle={t('Only when all of these are true')} help={t('Narrow the rule down, e.g. only for contacts tagged VIP, or only outside business hours. Business hours come from the Welcome & away tab.')}>
                        {d.conditions.map((c, i) => (
                            <div key={i} className="grid gap-2 rounded-xl border bg-background/50 p-3 sm:grid-cols-[220px_1fr_auto] sm:items-start">
                                <SelectBox
                                    label={t('Condition')}
                                    value={c.type === 'hours' ? `hours_${c.value ?? 'open'}` : c.type}
                                    onChange={(v) => setCond(i, v.startsWith('hours_') ? { type: 'hours', value: v.slice(6) as 'open' | 'closed', ids: undefined } : { type: v as Condition['type'], ids: [], value: undefined })}
                                    options={[
                                        { value: 'has_tag', label: t('Contact has tag') },
                                        { value: 'not_tag', label: t('Contact doesn\'t have tag') },
                                        { value: 'stage_is', label: t('Contact stage is') },
                                        { value: 'hours_open', label: t('During business hours') },
                                        { value: 'hours_closed', label: t('Outside business hours') },
                                    ]}
                                />
                                <div>
                                    {(c.type === 'has_tag' || c.type === 'not_tag') && <TagPicker ids={c.ids ?? []} onChange={(ids) => setCond(i, { ids })} tags={p.tags} />}
                                    {c.type === 'stage_is' && <TagPicker ids={c.ids ?? []} onChange={(ids) => setCond(i, { ids })} tags={p.stages} />}
                                    {c.type === 'hours' && <p className="pt-2 text-xs text-muted-foreground">{t('Uses each number\'s business hours.')}</p>}
                                </div>
                                <Button type="button" variant="ghost" size="icon" className="size-8" onClick={() => form.setData('conditions', d.conditions.filter((_, j) => j !== i))} aria-label={t('Remove condition')}>
                                    <Trash2 className="size-4" />
                                </Button>
                            </div>
                        ))}
                        <Button type="button" variant="outline" size="sm" className="w-fit" onClick={() => form.setData('conditions', [...d.conditions, { type: 'has_tag', ids: [] }])} disabled={d.conditions.length >= 10}>
                            <Plus className="size-4" />
                            {t('Add condition')}
                        </Button>
                    </StepCard>

                    <StepCard n={3} title={t('THEN')} subtitle={t('Do these, in order')} help={t('Add as many actions as you like. Replies go out after a short, human-like pause.')}>
                        {d.steps.map((s, i) => {
                            const Icon = STEP_ICONS[s.type] ?? Bell;
                            const e = errors[`steps.${i}`] ?? err(`steps.${i}`);

                            return (
                                <div key={i} className={cn('grid gap-2 rounded-xl border bg-background/50 p-3', e && 'border-destructive/60')}>
                                    <div className="flex items-center gap-2">
                                        <Icon className="size-4 text-brand" />
                                        <span className="flex-1 text-sm font-medium">{stepTypeLabel(s.type, t)}</span>
                                        <Button type="button" variant="ghost" size="icon" className="size-7" onClick={() => moveStep(i, -1)} disabled={i === 0} aria-label={t('Move up')}>
                                            <ArrowUp className="size-3.5" />
                                        </Button>
                                        <Button type="button" variant="ghost" size="icon" className="size-7" onClick={() => moveStep(i, 1)} disabled={i === d.steps.length - 1} aria-label={t('Move down')}>
                                            <ArrowDown className="size-3.5" />
                                        </Button>
                                        <Button type="button" variant="ghost" size="icon" className="size-7" onClick={() => form.setData('steps', d.steps.filter((_, j) => j !== i))} aria-label={t('Remove action')}>
                                            <Trash2 className="size-3.5" />
                                        </Button>
                                    </div>
                                    {s.type === 'reply_text' && (
                                        <MessageEditor value={s.text ?? ''} onChange={(v) => setStep(i, { text: v })} rows={3} aria-label={t('Reply')} hint={t('e.g. Hi {{first_name|there}}, our price list is attached 👇')} />
                                    )}
                                    {s.type === 'reply_template' && (
                                        <SelectBox label={t('Template')} value={s.template_id ? String(s.template_id) : ''} onChange={(v) => setStep(i, { template_id: Number(v) })} placeholder={t('Choose a template')} options={p.templates.map((x) => ({ value: String(x.id), label: x.name }))} />
                                    )}
                                    {s.type === 'start_flow' &&
                                        (p.flows.length === 0 ? (
                                            <p className="text-xs text-muted-foreground">{t('No flows yet. Build one on the Flows tab.')}</p>
                                        ) : (
                                            <SelectBox label={t('Flow')} value={s.flow_id ? String(s.flow_id) : ''} onChange={(v) => setStep(i, { flow_id: Number(v) })} placeholder={t('Choose a flow')} options={p.flows.map((x) => ({ value: String(x.id), label: x.status === 'active' ? x.name : `${x.name} (${t('not live')})` }))} />
                                        ))}
                                    {s.type === 'add_tag' && <TagPicker ids={s.tag_ids ?? []} onChange={(ids) => setStep(i, { tag_ids: ids })} tags={p.tags} />}
                                    {s.type === 'move_stage' && <SelectBox label={t('Stage')} value={s.stage_id ? String(s.stage_id) : ''} onChange={(v) => setStep(i, { stage_id: Number(v) })} placeholder={t('Choose a stage')} options={p.stages.map((x) => ({ value: String(x.id), label: x.name }))} />}
                                    {s.type === 'assign_agent' && <SelectBox label={t('Team member')} value={s.user_id ? String(s.user_id) : ''} onChange={(v) => setStep(i, { user_id: Number(v) })} placeholder={t('Choose a team member')} options={p.members.map((x) => ({ value: String(x.id), label: x.name }))} />}
                                    {s.type === 'notify_me' && (
                                        <SelectBox label={t('Who to notify')} value={s.user_id ? String(s.user_id) : 'managers'} onChange={(v) => setStep(i, { user_id: v === 'managers' ? null : Number(v) })} options={[{ value: 'managers', label: t('Owners and admins') }, ...p.members.map((x) => ({ value: String(x.id), label: x.name }))]} />
                                    )}
                                    {s.type === 'webhook' && (
                                        <>
                                            <Input value={s.url ?? ''} onChange={(ev) => setStep(i, { url: ev.target.value })} placeholder="https://hooks.example.com/whatsapp" aria-label={t('Webhook address')} inputMode="url" />
                                            <p className="text-xs text-muted-foreground">{t('We POST the rule name, phone, contact id and message as JSON.')}</p>
                                        </>
                                    )}
                                    {s.type === 'opt_out' && <p className="text-xs text-muted-foreground">{t('They get no more campaigns or automatic replies until they send START.')}</p>}
                                    {e && <p className="text-xs text-destructive">{e}</p>}
                                </div>
                            );
                        })}
                        {errors.steps && <p className="text-sm text-destructive">{errors.steps}</p>}
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button type="button" variant="outline" size="sm" className="w-fit" disabled={d.steps.length >= 10}>
                                    <Plus className="size-4" />
                                    {t('Add action')}
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="start" className="w-60">
                                {['reply_text', 'reply_template', 'start_flow', 'add_tag', 'move_stage', 'assign_agent', 'notify_me', 'webhook', 'opt_out', 'opt_in'].map((type) => {
                                    const Icon = STEP_ICONS[type];

                                    return (
                                        <DropdownMenuItem key={type} onSelect={() => addStep(type)}>
                                            <Icon className="size-4" />
                                            {stepTypeLabel(type, t)}
                                        </DropdownMenuItem>
                                    );
                                })}
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </StepCard>

                    <section className="grid gap-4 rounded-2xl border bg-card/80 p-4 shadow-soft sm:grid-cols-2 sm:p-5">
                        <Field
                            label={
                                <span className="flex items-center gap-1.5">
                                    <Clock className="size-4 text-muted-foreground" />
                                    {t('Reply only once every')}
                                </span>
                            }
                            help={t('Stops the same person getting the same reply again and again. Tags, stages and other actions still run each time.')}
                            hint={!hasMessageStep ? t('Only matters when the rule replies or starts a flow.') : undefined}
                        >
                            <div className="flex gap-2">
                                <SelectBox
                                    label={t('Reply only once every')}
                                    value={customCooldown ? 'custom' : String(d.cooldown_minutes)}
                                    onChange={(v) => form.setData('cooldown_minutes', v === 'custom' ? 120 : Number(v))}
                                    options={[...COOLDOWNS.map((m) => ({ value: String(m), label: m === 0 ? t('Always reply') : cooldownLabel(m, t) })), { value: 'custom', label: t('Custom…') }]}
                                />
                                {customCooldown && (
                                    <div className="flex items-center gap-1.5">
                                        <Input type="number" min={1} max={720} className="w-20" value={Math.round(d.cooldown_minutes / 60)} onChange={(e) => form.setData('cooldown_minutes', Math.max(1, Number(e.target.value)) * 60)} aria-label={t('Hours')} />
                                        <span className="text-sm text-muted-foreground">{t('hours')}</span>
                                    </div>
                                )}
                            </div>
                        </Field>
                        <div className="grid content-start gap-3">
                            <label className="flex items-center justify-between gap-3 text-sm">
                                <span className="flex items-center gap-1.5">
                                    {t('Don\'t run other rules after this one')}
                                    <Help>{t('When this rule fires, the rules below it in the list (and the welcome / away messages) are skipped for that message.')}</Help>
                                </span>
                                <Switch checked={d.stop_processing} onCheckedChange={(v) => form.setData('stop_processing', v)} aria-label={t('Don\'t run other rules after this one')} />
                            </label>
                            <label className="flex items-center justify-between gap-3 text-sm">
                                <span className="flex items-center gap-1.5">
                                    {t('Rule is on')}
                                    <Help>{t('Switch off to pause the rule without deleting it.')}</Help>
                                </span>
                                <Switch checked={d.is_active} onCheckedChange={(v) => form.setData('is_active', v)} aria-label={t('Rule is on')} />
                            </label>
                        </div>
                    </section>

                    <DialogFooter className="gap-2">
                        <Button type="button" variant="ghost" onClick={() => onOpenChange(false)}>
                            {t('Cancel')}
                        </Button>
                        <Button type="submit" variant="gradient" disabled={form.processing}>
                            {t('Save rule')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
