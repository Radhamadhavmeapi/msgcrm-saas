import { CircleHelp } from 'lucide-react';
import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { formatPhone } from '@/lib/phone';

export type Ref = { id: number; name: string; color?: string; type?: string };
export type Step = { type: string; text?: string; template_id?: number | null; flow_id?: number | null; tag_ids?: number[]; stage_id?: number | null; user_id?: number | null; url?: string };
export type Condition = { type: 'has_tag' | 'not_tag' | 'stage_is' | 'hours'; ids?: number[]; value?: 'open' | 'closed' };
export type Rule = {
    id: number;
    name: string;
    trigger: 'keyword' | 'any_message' | 'first_message' | 'resolved';
    match_type: string;
    keywords: string[];
    number_ids: number[] | null;
    conditions: Condition[] | null;
    steps: Step[];
    priority: number;
    cooldown_minutes: number;
    stop_processing: boolean;
    is_active: boolean;
    hits: number;
    fired_7d: number;
    last_hit_at: string | null;
};
export type Num = { id: number; name: string | null; phone: string | null; status: string; settings: Record<string, any> };
export type Sched = { id: number; name: string; wa_number_id: number | null; audience: Record<string, any>; template_id: number | null; text: string | null; recurrence: string; time: string; weekday: number | null; day_of_month: number | null; start_date: string; end_date: string | null; timezone: string; status: string; next_run_at: string | null; last_run_at: string | null; runs: number };
export type Greeting = { id: number; name: string; field_key: string; wa_number_id: number | null; template_id: number | null; text: string | null; time: string; timezone: string; is_active: boolean; sent_total: number };
export type FlowRow = { id: number; name: string; status: string; trigger: Record<string, any> | null; entries: number; published: boolean; updated_at: string | null };
export type AutomationProps = {
    tab: 'keywords' | 'welcome' | 'schedules' | 'flows' | 'recipes';
    rules: Rule[];
    numbers: Num[];
    scheduled: Sched[];
    greetings: Greeting[];
    flows: FlowRow[];
    templates: Ref[];
    tags: Ref[];
    stages: Ref[];
    members: Ref[];
    segments: Ref[];
    dateFields: { key: string; label: string }[];
    timezone: string;
    canManage: boolean;
};

/** A "?" with a plain-language explanation. */
export function Help({ children }: { children: ReactNode }) {
    return (
        <TooltipProvider delayDuration={150}>
            <Tooltip>
                <TooltipTrigger asChild>
                    <button type="button" className="inline-flex size-4 items-center justify-center rounded-full text-muted-foreground hover:text-foreground" aria-label={typeof children === 'string' ? children : undefined}>
                        <CircleHelp className="size-3.5" />
                    </button>
                </TooltipTrigger>
                <TooltipContent className="max-w-72 text-xs leading-relaxed">{children}</TooltipContent>
            </Tooltip>
        </TooltipProvider>
    );
}

export function Field({ label, children, error, hint, help, htmlFor }: { label: ReactNode; children: ReactNode; error?: string; hint?: ReactNode; help?: ReactNode; htmlFor?: string }) {
    return (
        <div className="grid content-start gap-1.5">
            <div className="flex items-center gap-1.5">
                <Label className="text-sm" htmlFor={htmlFor}>
                    {label}
                </Label>
                {help && <Help>{help}</Help>}
            </div>
            {children}
            {hint && <p className="text-xs text-muted-foreground">{hint}</p>}
            <InputError message={error} />
        </div>
    );
}

export function SelectBox({ value, onChange, options, placeholder, label, className, disabled }: { value: string; onChange: (v: string) => void; options: { value: string; label: string }[]; placeholder?: string; label: string; className?: string; disabled?: boolean }) {
    return (
        <Select value={value} onValueChange={onChange} disabled={disabled}>
            <SelectTrigger aria-label={label} className={className}>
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

export function numberLabel(n: { id: number; name: string | null; phone: string | null }): string {
    return n.name || (n.phone ? formatPhone(n.phone) : `#${n.id}`);
}

export const COOLDOWNS = [0, 60, 360, 1440] as const;

type T = (key: string, replace?: Record<string, string | number>) => string;

export function cooldownLabel(m: number, t: T): string {
    if (m <= 0) return t('Always');
    if (m === 60) return t('Once an hour');
    if (m === 360) return t('Once every 6 hours');
    if (m === 1440) return t('Once a day');
    if (m % 1440 === 0) return t('Once every :n days', { n: m / 1440 });
    if (m % 60 === 0) return t('Once every :n hours', { n: m / 60 });

    return t('Once every :n minutes', { n: m });
}

export function stepTypeLabel(type: string, t: T): string {
    const map: Record<string, string> = {
        reply_text: t('Reply with a message'),
        reply_template: t('Reply with a template'),
        start_flow: t('Start a chatbot flow'),
        add_tag: t('Add a tag'),
        move_stage: t('Move to a stage'),
        assign_agent: t('Assign to a team member'),
        notify_me: t('Notify me'),
        webhook: t('Send to a webhook'),
        opt_out: t('Opt the contact out'),
        opt_in: t('Mark as opted in'),
    };

    return map[type] ?? type;
}

const quote = (s: string) => `“${s.length > 40 ? `${s.slice(0, 39)}…` : s}”`;

/** Plain-English sentence for a rule (live at the top of the builder and on each card). */
export function ruleSentence(r: Pick<Rule, 'trigger' | 'match_type' | 'keywords' | 'number_ids' | 'conditions' | 'steps' | 'cooldown_minutes' | 'stop_processing'>, p: Pick<AutomationProps, 'tags' | 'stages' | 'members' | 'templates' | 'flows' | 'numbers'>, t: T): string {
    const names = (ids: number[] | undefined, list: Ref[]) => (ids ?? []).map((id) => list.find((x) => x.id === id)?.name).filter(Boolean).join(t(' or '));
    const kws = r.keywords.filter(Boolean).map((k) => quote(k)).join(t(' or '));
    const matchWord: Record<string, string> = { exact: t('is exactly'), contains: t('contains'), starts_with: t('starts with'), regex: t('matches the pattern') };

    let when = '';
    switch (r.trigger) {
        case 'keyword':
            when = kws ? t('When a message :match :kws', { match: matchWord[r.match_type] ?? matchWord.contains, kws }) : t('When a message has the keywords you choose');
            break;
        case 'any_message':
            when = t('When any message arrives');
            break;
        case 'first_message':
            when = t('When a new contact messages for the first time');
            break;
        case 'resolved':
            when = t('When you mark a chat as resolved');
            break;
    }
    if (r.number_ids?.length) {
        when += ` ${t('on :numbers', { numbers: r.number_ids.map((id) => p.numbers.find((n) => n.id === id)).filter(Boolean).map((n) => numberLabel(n!)).join(', ') })}`;
    }

    const ifs = (r.conditions ?? [])
        .map((c) => {
            if (c.type === 'has_tag') return names(c.ids, p.tags) && t('the contact has the tag :tags', { tags: names(c.ids, p.tags) });
            if (c.type === 'not_tag') return names(c.ids, p.tags) && t('the contact doesn\'t have the tag :tags', { tags: names(c.ids, p.tags) });
            if (c.type === 'stage_is') return names(c.ids, p.stages) && t('the contact is in the stage :stages', { stages: names(c.ids, p.stages) });
            if (c.type === 'hours') return c.value === 'closed' ? t('it is outside business hours') : t('it is during business hours');

            return '';
        })
        .filter(Boolean);

    const thens = r.steps
        .map((s) => {
            switch (s.type) {
                case 'reply_text':
                    return s.text ? t('reply :text', { text: quote(s.text.replace(/\s+/g, ' ')) }) : t('reply with a message');
                case 'reply_template':
                    return t('reply with the template :name', { name: p.templates.find((x) => x.id === s.template_id)?.name ?? '…' });
                case 'start_flow':
                    return t('start the flow :name', { name: p.flows.find((x) => x.id === s.flow_id)?.name ?? '…' });
                case 'add_tag':
                    return t('add the tag :tags', { tags: names(s.tag_ids, p.tags) || '…' });
                case 'move_stage':
                    return t('move them to :stage', { stage: p.stages.find((x) => x.id === s.stage_id)?.name ?? '…' });
                case 'assign_agent':
                    return t('assign the chat to :name', { name: p.members.find((x) => x.id === s.user_id)?.name ?? '…' });
                case 'notify_me':
                    return s.user_id ? t('notify :name', { name: p.members.find((x) => x.id === s.user_id)?.name ?? '…' }) : t('notify the owners and admins');
                case 'webhook':
                    return t('send the details to a webhook');
                case 'opt_out':
                    return t('opt them out of messages');
                case 'opt_in':
                    return t('mark them as opted in');
            }

            return '';
        })
        .filter(Boolean);

    let out = when;
    if (ifs.length) out += `, ${t('and if')} ${ifs.join(t(' and '))}`;
    out += `, ${thens.length ? thens.join(', ') : t('do nothing yet')}.`;
    if (r.cooldown_minutes > 0 && r.steps.some((s) => ['reply_text', 'reply_template', 'start_flow'].includes(s.type))) out += ` ${t('Reply at most :every per person.', { every: cooldownLabel(r.cooldown_minutes, t).toLowerCase() })}`;
    if (r.stop_processing) out += ` ${t('No other rules run after this one.')}`;

    return out;
}
