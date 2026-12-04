import { Head, router, usePage } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Plus, Settings2, Trash2, Zap } from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { PipelineNav } from '@/components/crm/pipeline-nav';
import InputError from '@/components/input-error';
import type { MediaItem } from '@/components/messaging/media-picker';
import { MediaPicker } from '@/components/messaging/media-picker';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { cn } from '@/lib/utils';
import { Textarea } from '@/components/ui/textarea';
import { MessageEditor } from '@/components/messaging/message-editor';
import { useTrans } from '@/hooks/use-trans';

type Action = { type: string; text?: string; template_id?: number | null; number_id?: number | null; user_id?: string | number | null; title?: string; due_days?: number; tag_id?: number | null; url?: string; steps?: { template_id: number; delay_hours: number }[] };
type Stage = { id?: number; name: string; color: string; probability: number; type: 'open' | 'won' | 'lost'; automations: Action[]; deals?: number };
type Pipeline = { id: number; name: string; is_default: boolean; deals: number; stages: Stage[] };
type Settings = {
    currency: string; won_reasons: string[]; lost_reasons: string[];
    score: Record<string, number>; sla: { first_response_minutes: number; resolution_hours: number };
    csat: { enabled: boolean; message: string; thanks: string }; round_robin: { enabled: boolean };
    quotation: { validity_days: number; terms: string | null; logo_media_id: number | null };
    stage_sync: { enabled: boolean; prospect_on_deal: boolean; customer_on_won: boolean; lead_on_all_lost: boolean; inactive_days: number };
};
type Ref = { id: number; name: string };
type Props = { pipelines: Pipeline[]; settings: Settings; templates: (Ref & { type: string })[]; numbers: { id: number; name: string | null; phone: string | null }[]; tags: (Ref & { color: string })[]; members: Ref[]; canManage: boolean };

function Card({ title, description, children, footer }: { title: string; description?: string; children: ReactNode; footer?: ReactNode }) {
    return (
        <section className="grid gap-4 rounded-2xl border bg-card/80 p-5 shadow-soft">
            <div>
                <h2 className="font-semibold">{title}</h2>
                {description && <p className="text-sm text-muted-foreground">{description}</p>}
            </div>
            {children}
            {footer && <div className="flex justify-end border-t pt-4">{footer}</div>}
        </section>
    );
}

function ActionEditor({ a, onChange, onRemove, p }: { a: Action; onChange: (a: Action) => void; onRemove: () => void; p: Props }) {
    const { t } = useTrans();
    const tplSelect = (value: number | null | undefined, set: (v: number) => void) => (
        <Select value={value ? String(value) : ''} onValueChange={(v) => set(Number(v))}>
            <SelectTrigger className="h-8 w-52" aria-label={t('Template')}><SelectValue placeholder={t('Choose template')} /></SelectTrigger>
            <SelectContent>{p.templates.map((x) => <SelectItem key={x.id} value={String(x.id)}>{x.name}</SelectItem>)}</SelectContent>
        </Select>
    );

    return (
        <div className="flex flex-wrap items-center gap-2 rounded-xl border bg-surface/50 p-2 text-sm">
            <Zap className="size-3.5 text-ai" />
            {a.type === 'send_template' && (
                <>
                    <span>{t('Send WhatsApp template')}</span>
                    {tplSelect(a.template_id, (v) => onChange({ ...a, template_id: v }))}
                </>
            )}
            {a.type === 'send_message' && (
                <div className="grid w-full gap-1.5">
                    <span>{t('Send WhatsApp message')}</span>
                    <MessageEditor compact rows={3} value={a.text ?? ''} onChange={(v) => onChange({ ...a, text: v })} aria-label={t('Message')} hint={t('e.g. Hi {{first_name|there}}, your quote for {{deal_title}} is {{deal_value}}. Pay here: {{payment_link}}')} />
                </div>
            )}
            {a.type === 'assign_owner' && (
                <>
                    <span>{t('Assign owner')}</span>
                    <Select value={a.user_id ? String(a.user_id) : ''} onValueChange={(v) => onChange({ ...a, user_id: v === 'round_robin' ? v : Number(v) })}>
                        <SelectTrigger className="h-8 w-48" aria-label={t('Owner')}><SelectValue placeholder={t('Choose')} /></SelectTrigger>
                        <SelectContent>
                            <SelectItem value="round_robin">{t('Round robin (available agents)')}</SelectItem>
                            {p.members.map((m) => <SelectItem key={m.id} value={String(m.id)}>{m.name}</SelectItem>)}
                        </SelectContent>
                    </Select>
                </>
            )}
            {a.type === 'create_task' && (
                <>
                    <span>{t('Create task')}</span>
                    <Input className="h-8 w-52" value={a.title ?? ''} onChange={(e) => onChange({ ...a, title: e.target.value })} placeholder={t('Task title')} aria-label={t('Task title')} />
                    <span>{t('due in')}</span>
                    <Input className="h-8 w-16" type="number" min="0" value={a.due_days ?? 1} onChange={(e) => onChange({ ...a, due_days: Number(e.target.value) })} aria-label={t('Days')} />
                    <span>{t('days, for the deal owner')}</span>
                </>
            )}
            {a.type === 'add_tag' && (
                <>
                    <span>{t('Add tag to deal and contact')}</span>
                    <Select value={a.tag_id ? String(a.tag_id) : ''} onValueChange={(v) => onChange({ ...a, tag_id: Number(v) })}>
                        <SelectTrigger className="h-8 w-40" aria-label={t('Tag')}><SelectValue placeholder={t('Choose tag')} /></SelectTrigger>
                        <SelectContent>{p.tags.map((x) => <SelectItem key={x.id} value={String(x.id)}>{x.name}</SelectItem>)}</SelectContent>
                    </Select>
                </>
            )}
            {a.type === 'sequence' && (
                <div className="grid w-full gap-2">
                    <span>{t('Sequence (stops when the deal leaves this stage)')}</span>
                    {(a.steps ?? []).map((s, i) => (
                        <div key={i} className="flex flex-wrap items-center gap-2 pl-5">
                            <span className="text-xs text-muted-foreground">{t('after')}</span>
                            <Input className="h-8 w-20" type="number" min="0" value={s.delay_hours} onChange={(e) => onChange({ ...a, steps: a.steps!.map((x, j) => (j === i ? { ...x, delay_hours: Number(e.target.value) } : x)) })} aria-label={t('Hours')} />
                            <span className="text-xs text-muted-foreground">{t('hours send')}</span>
                            {tplSelect(s.template_id, (v) => onChange({ ...a, steps: a.steps!.map((x, j) => (j === i ? { ...x, template_id: v } : x)) }))}
                            <Button size="icon" variant="ghost" className="size-7" onClick={() => onChange({ ...a, steps: a.steps!.filter((_, j) => j !== i) })} aria-label={t('Remove step')}><Trash2 className="size-3.5" /></Button>
                        </div>
                    ))}
                    <Button size="sm" variant="ghost" className="ml-5 w-fit" onClick={() => onChange({ ...a, steps: [...(a.steps ?? []), { template_id: p.templates[0]?.id ?? 0, delay_hours: 24 }] })}><Plus className="size-3.5" />{t('Add step')}</Button>
                </div>
            )}
            {a.type === 'webhook' && (
                <>
                    <span>{t('Call webhook')}</span>
                    <Input className="h-8 w-72" type="url" value={a.url ?? ''} onChange={(e) => onChange({ ...a, url: e.target.value })} placeholder="https://" aria-label={t('URL')} />
                </>
            )}
            <Button size="icon" variant="ghost" className="ml-auto size-7" onClick={onRemove} aria-label={t('Remove automation')}><Trash2 className="size-3.5" /></Button>
        </div>
    );
}

function PipelineEditor({ pipeline, p }: { pipeline: Pipeline; p: Props }) {
    const { t } = useTrans();
    const errors = usePage().props.errors as Record<string, string>;
    const [name, setName] = useState(pipeline.name);
    const [isDefault, setDefault] = useState(pipeline.is_default);
    const [stages, setStages] = useState<Stage[]>(pipeline.stages);
    const set = (i: number, patch: Partial<Stage>) => setStages((s) => s.map((x, j) => (j === i ? { ...x, ...patch } : x)));
    const swap = (i: number, j: number) => setStages((s) => { const n = [...s]; [n[i], n[j]] = [n[j], n[i]]; return n; });
    const dirty = name !== pipeline.name || isDefault !== pipeline.is_default || JSON.stringify(stages) !== JSON.stringify(pipeline.stages);
    const ACTIONS: [string, string][] = [['send_template', t('Send WhatsApp template')], ['send_message', t('Send WhatsApp message')], ['assign_owner', t('Assign owner')], ['create_task', t('Create task')], ['add_tag', t('Add tag')], ['sequence', t('Start sequence')], ['webhook', t('Webhook out')]];

    return (
        <Card
            title={pipeline.name}
            description={t(':n deals', { n: pipeline.deals })}
            footer={
                p.canManage && (
                    <div className="flex gap-2">
                        {p.pipelines.length > 1 && pipeline.deals === 0 && <Button variant="ghost" className="text-destructive-foreground" onClick={() => confirm(t('Delete this pipeline?')) && router.delete(`/pipelines/${pipeline.id}`, { preserveScroll: true })}>{t('Delete pipeline')}</Button>}
                        <Button variant="gradient" disabled={!dirty} onClick={() => router.put(`/pipelines/${pipeline.id}`, { name, is_default: isDefault, stages: stages.map(({ deals, ...s }) => s) } as never, { preserveScroll: true })}>{t('Save pipeline')}</Button>
                    </div>
                )
            }
        >
            <div className="flex flex-wrap items-end gap-3">
                <div className="grid gap-1.5">
                    <Label htmlFor={`pl-${pipeline.id}`}>{t('Name')}</Label>
                    <Input id={`pl-${pipeline.id}`} value={name} onChange={(e) => setName(e.target.value)} disabled={!p.canManage} className="w-64" />
                </div>
                <label className="flex items-center gap-2 pb-2 text-sm"><Switch checked={isDefault} onCheckedChange={setDefault} disabled={!p.canManage} />{t('Default pipeline')}</label>
            </div>
            <InputError message={errors.stages} />
            <ol className="grid gap-3">
                {stages.map((s, i) => (
                    <li key={s.id ?? `new-${i}`} className="grid gap-2 rounded-xl border p-3">
                        <div className="flex flex-wrap items-center gap-2">
                            <input type="color" value={s.color} onChange={(e) => set(i, { color: e.target.value })} className="size-8 cursor-pointer rounded border bg-transparent" aria-label={t('Colour')} disabled={!p.canManage} />
                            <Input className="h-8 w-48" value={s.name} onChange={(e) => set(i, { name: e.target.value })} aria-label={t('Stage name')} disabled={!p.canManage} />
                            <Select value={s.type} onValueChange={(v) => set(i, { type: v as Stage['type'] })} disabled={!p.canManage}>
                                <SelectTrigger className="h-8 w-28" aria-label={t('Stage type')}><SelectValue /></SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="open">{t('Open')}</SelectItem>
                                    <SelectItem value="won">{t('Won')}</SelectItem>
                                    <SelectItem value="lost">{t('Lost')}</SelectItem>
                                </SelectContent>
                            </Select>
                            {s.type === 'open' && (
                                <span className="flex items-center gap-1 text-xs text-muted-foreground">
                                    <Input className="h-8 w-16" type="number" min="0" max="100" value={s.probability} onChange={(e) => set(i, { probability: Number(e.target.value) })} aria-label={t('Probability %')} disabled={!p.canManage} />%
                                </span>
                            )}
                            {s.deals ? <Badge variant="muted">{t(':n deals', { n: s.deals })}</Badge> : null}
                            {p.canManage && (
                                <span className="ml-auto flex">
                                    <Button size="icon" variant="ghost" className="size-7" disabled={i === 0} onClick={() => swap(i, i - 1)} aria-label={t('Move up')}><ArrowUp className="size-3.5" /></Button>
                                    <Button size="icon" variant="ghost" className="size-7" disabled={i === stages.length - 1} onClick={() => swap(i, i + 1)} aria-label={t('Move down')}><ArrowDown className="size-3.5" /></Button>
                                    <Button size="icon" variant="ghost" className="size-7" disabled={!!s.deals} onClick={() => setStages((x) => x.filter((_, j) => j !== i))} aria-label={t('Remove stage')}><Trash2 className="size-3.5" /></Button>
                                </span>
                            )}
                        </div>
                        {s.automations.map((a, k) => (
                            <ActionEditor key={k} a={a} p={p} onChange={(n) => set(i, { automations: s.automations.map((x, j) => (j === k ? n : x)) })} onRemove={() => set(i, { automations: s.automations.filter((_, j) => j !== k) })} />
                        ))}
                        {p.canManage && (
                            <Select value="" onValueChange={(v) => set(i, { automations: [...s.automations, { type: v, due_days: 1, steps: v === 'sequence' ? [] : undefined }] })}>
                                <SelectTrigger className="h-8 w-60 text-xs" aria-label={t('Add automation')}><SelectValue placeholder={t('+ When a deal enters: add action')} /></SelectTrigger>
                                <SelectContent>{ACTIONS.map(([v, l]) => <SelectItem key={v} value={v}>{l}</SelectItem>)}</SelectContent>
                            </Select>
                        )}
                    </li>
                ))}
            </ol>
            {p.canManage && <Button variant="outline" size="sm" className="w-fit" onClick={() => setStages((s) => { const firstClosed = s.findIndex((x) => x.type !== 'open'); const n = [...s]; n.splice(firstClosed < 0 ? s.length : firstClosed, 0, { name: t('New stage'), color: '#6366f1', probability: 50, type: 'open', automations: [] }); return n; })}><Plus className="size-3.5" />{t('Add stage')}</Button>}
        </Card>
    );
}

export default function PipelineSettings(p: Props) {
    const { t } = useTrans();
    const [s, setS] = useState<Settings>(p.settings);
    const [newName, setNewName] = useState('');
    const [picking, setPicking] = useState(false);
    const [logo, setLogo] = useState<MediaItem | null>(null);
    const dirty = JSON.stringify(s) !== JSON.stringify(p.settings);
    const save = <Button variant="gradient" disabled={!dirty || !p.canManage} onClick={() => router.put('/crm/settings', s as never, { preserveScroll: true })}>{t('Save settings')}</Button>;
    const num = (label: string, value: number, onChange: (n: number) => void, suffix?: string) => (
        <label className="grid gap-1 text-sm">
            <span className="text-xs text-muted-foreground">{label}</span>
            <span className="flex items-center gap-1"><Input type="number" min="0" className="h-8 w-24" value={value} onChange={(e) => onChange(Number(e.target.value))} disabled={!p.canManage} />{suffix && <span className="text-xs text-muted-foreground">{suffix}</span>}</span>
        </label>
    );
    const score = (k: string, label: string, suffix = t('points')) => num(label, s.score[k] ?? 0, (n) => setS({ ...s, score: { ...s.score, [k]: n } }), suffix);

    return (
        <>
            <Head title={t('Pipeline settings')} />
            <PageBody>
                <PageHeader icon={Settings2} tone="violet" title={t('Pipeline & CRM settings')} description={t('Pipelines, stages and their automations, won/lost reasons, lead scoring, Live Chat SLA and CSAT.')} />
                <PipelineNav current="settings" />
                {p.pipelines.map((pl) => <PipelineEditor key={pl.id + JSON.stringify(pl.stages.map((x) => x.id))} pipeline={pl} p={p} />)}
                {p.canManage && (
                    <div className="flex gap-2">
                        <Input value={newName} onChange={(e) => setNewName(e.target.value)} placeholder={t('New pipeline, e.g. Admissions')} className="w-64" aria-label={t('New pipeline name')} />
                        <Button variant="outline" disabled={!newName.trim()} onClick={() => router.post('/pipelines', { name: newName }, { preserveScroll: true, onSuccess: () => setNewName('') })}><Plus className="size-3.5" />{t('Add pipeline')}</Button>
                    </div>
                )}

                <Card title={t('Deals')} description={t('Currency and the reasons people pick when a deal is won or lost.')} footer={save}>
                    <div className="grid gap-1.5 sm:max-w-40">
                        <Label htmlFor="crm-cur">{t('Currency')}</Label>
                        <Input id="crm-cur" maxLength={3} value={s.currency} onChange={(e) => setS({ ...s, currency: e.target.value.toUpperCase() })} disabled={!p.canManage} />
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        {(['won_reasons', 'lost_reasons'] as const).map((k) => (
                            <div key={k} className="grid gap-1.5">
                                <Label htmlFor={k}>{k === 'won_reasons' ? t('Won reasons (one per line)') : t('Lost reasons (one per line)')}</Label>
                                <Textarea id={k} rows={5} value={s[k].join('\n')} onChange={(e) => setS({ ...s, [k]: e.target.value.split('\n') })} disabled={!p.canManage} />
                            </div>
                        ))}
                    </div>
                </Card>

                <Card
                    title={t('Contact stage sync')}
                    description={t('Deals move the person along their contact stage. You can still change a stage by hand at any time; stages set by these rules show a small "auto" icon.')}
                    footer={save}
                >
                    <div className="grid gap-3" data-test="stage-sync">
                        {([
                            ['enabled', t('Keep contact stages in step with deals')],
                            ['prospect_on_deal', t('A new deal moves someone with no stage, or a Lead, to Prospect')],
                            ['customer_on_won', t('A won deal moves the person to Customer')],
                            ['lead_on_all_lost', t('When all of a Prospect\'s deals are lost (none open), move them back to Lead')],
                        ] as const).map(([k, label]) => (
                            <label key={k} className={cn('flex items-center gap-3 text-sm', k !== 'enabled' && !s.stage_sync.enabled && 'opacity-50')}>
                                <Switch checked={!!s.stage_sync[k]} disabled={!p.canManage || (k !== 'enabled' && !s.stage_sync.enabled)} onCheckedChange={(v) => setS({ ...s, stage_sync: { ...s.stage_sync, [k]: v } })} data-test={`sync-${k}`} />
                                {label}
                            </label>
                        ))}
                        {num(t('Then mark them Inactive after (0 = never)'), s.stage_sync.inactive_days, (n) => setS({ ...s, stage_sync: { ...s.stage_sync, inactive_days: Math.max(0, Math.min(365, n)) } }), t('days'))}
                        <p className="text-xs text-muted-foreground">{t('Customers are never moved back by these rules. Stage automations on your deal stages still run as before.')}</p>
                    </div>
                </Card>

                <Card title={t('Lead score')} description={t('Points add up to a 0–100 score with a hot / warm / cold badge. Scores update on new messages, deals and nightly.')} footer={save}>
                    <div className="flex flex-wrap gap-4">
                        {score('replied', t('Ever replied'))}
                        {score('replied_recent', t('Replied in the last 7 days'))}
                        {score('clicked_link', t('Came via link, QR or widget'))}
                        {score('form', t('Filled a chat form'))}
                        {score('deal_value_per', t('+1 point per open deal value of'), s.currency)}
                        {score('deal_value_max', t('Deal value points, max'))}
                        {score('recency_days', t('Quiet for more than'), t('days'))}
                        {score('recency_penalty', t('… costs'))}
                        {score('hot', t('Hot from'))}
                        {score('warm', t('Warm from'))}
                    </div>
                </Card>

                <Card title={t('Live Chat service levels')} description={t('Chats past these targets are highlighted in Live Chat and counted in reports.')} footer={save}>
                    <div className="flex flex-wrap gap-4">
                        {num(t('First response within'), s.sla.first_response_minutes, (n) => setS({ ...s, sla: { ...s.sla, first_response_minutes: n } }), t('minutes'))}
                        {num(t('Resolve within'), s.sla.resolution_hours, (n) => setS({ ...s, sla: { ...s.sla, resolution_hours: n } }), t('hours'))}
                    </div>
                    <label className="flex items-center gap-2 text-sm"><Switch checked={s.round_robin.enabled} onCheckedChange={(v) => setS({ ...s, round_robin: { enabled: v } })} disabled={!p.canManage} />{t('Round-robin: assign new chats to available agents within their working hours')}</label>
                    <label className="flex items-center gap-2 text-sm"><Switch checked={s.csat.enabled} onCheckedChange={(v) => setS({ ...s, csat: { ...s.csat, enabled: v } })} disabled={!p.canManage} />{t('Ask for a rating (CSAT) after a chat is resolved')}</label>
                    {s.csat.enabled && (
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="grid gap-1.5"><Label htmlFor="csat-msg">{t('Rating question')}</Label><MessageEditor id="csat-msg" compact rows={3} value={s.csat.message} onChange={(v) => setS({ ...s, csat: { ...s.csat, message: v } })} /></div>
                            <div className="grid gap-1.5"><Label htmlFor="csat-thx">{t('Thank-you reply')}</Label><MessageEditor id="csat-thx" compact rows={3} value={s.csat.thanks} onChange={(v) => setS({ ...s, csat: { ...s.csat, thanks: v } })} /></div>
                        </div>
                    )}
                </Card>

                <Card title={t('Quotations')} description={t('Seller details come from Billing → billing profile (name, address, GSTIN).')} footer={save}>
                    <div className="flex flex-wrap items-end gap-4">
                        {num(t('Valid for'), s.quotation.validity_days, (n) => setS({ ...s, quotation: { ...s.quotation, validity_days: n } }), t('days'))}
                        <div className="flex items-center gap-2">
                            <Button variant="outline" size="sm" onClick={() => setPicking(true)} disabled={!p.canManage}>{s.quotation.logo_media_id ? t('Change logo') : t('Choose logo')}</Button>
                            {(logo || s.quotation.logo_media_id) && <span className="text-xs text-muted-foreground">{logo?.name ?? t('Logo set')}</span>}
                        </div>
                    </div>
                    <div className="grid gap-1.5"><Label htmlFor="q-terms">{t('Terms')}</Label><Textarea id="q-terms" rows={3} value={s.quotation.terms ?? ''} onChange={(e) => setS({ ...s, quotation: { ...s.quotation, terms: e.target.value } })} disabled={!p.canManage} /></div>
                </Card>
            </PageBody>
            <MediaPicker open={picking} onOpenChange={setPicking} kinds={['image']} onPick={(m) => { setLogo(m); setS({ ...s, quotation: { ...s.quotation, logo_media_id: m.id } }); setPicking(false); }} />
        </>
    );
}

PipelineSettings.layout = { breadcrumbs: [{ title: 'Pipeline', href: '/pipeline' }, { title: 'Pipeline settings', href: '/pipeline/settings' }] };
