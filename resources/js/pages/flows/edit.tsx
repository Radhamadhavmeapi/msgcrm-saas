import '@xyflow/react/dist/style.css';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { addEdge, Background, Controls, MiniMap, ReactFlow, ReactFlowProvider, useEdgesState, useNodesState, useReactFlow } from '@xyflow/react';
import type { Connection, Edge, Node } from '@xyflow/react';
import { ArrowLeft, BarChart3, Check, FlaskConical, History, Loader2, Pause, Play, Plus, Rocket, RotateCcw, Send, Settings2, Trash2, X } from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import type { FlowNodeData } from '@/components/flows/node-types';
import { NODE_META, nodeTypes } from '@/components/flows/node-types';
import { triggerLabel } from '@/components/flows/trigger';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { MessageEditor } from '@/components/messaging/message-editor';
import { Textarea } from '@/components/ui/textarea';
import { useAppearance } from '@/hooks/use-appearance';
import { useFillHeight } from '@/hooks/use-fill-height';
import { useTrans } from '@/hooks/use-trans';
import { postJson, xsrfToken } from '@/lib/http';
import { cn } from '@/lib/utils';
import { formatDateTime } from '@/lib/time';

type Ref = { id: number; name: string };
type FlowProps = {
    flow: { id: number; name: string; status: 'draft' | 'active' | 'paused'; trigger: Record<string, any>; version: number; dirty: boolean; graph: { nodes: Node<FlowNodeData>[]; edges: Edge[] }; escape_keyword: string; timeout_minutes: number; webhook_url: string | null };
    stats: Record<string, { hits: number; stops: number }>;
    versions: { id: number; version: number; created_at: string }[];
    activeSessions: number;
    templates: (Ref & { type: string })[];
    tags: (Ref & { color: string })[];
    stages: Ref[];
    members: Ref[];
    fields: { key: string; label: string; type: string }[];
    flows: Ref[];
    numbers: { id: number; name: string | null; phone: string | null }[];
    campaigns: Ref[];
    canManage: boolean;
};

const uid = (p: string) => `${p}_${Math.random().toString(36).slice(2, 8)}`;

function F({ label, children, hint }: { label: string; children: React.ReactNode; hint?: string }) {
    return (
        <div className="grid gap-1.5">
            <Label className="text-xs">{label}</Label>
            {children}
            {hint && <p className="text-[11px] text-muted-foreground">{hint}</p>}
        </div>
    );
}

function Pick({ value, onChange, options, placeholder, label }: { value: string; onChange: (v: string) => void; options: { value: string; label: string }[]; placeholder?: string; label: string }) {
    return (
        <Select value={value} onValueChange={onChange}>
            <SelectTrigger className="h-9" aria-label={label}>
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

function Inspector({ node, update, remove, p }: { node: Node<FlowNodeData>; update: (data: Record<string, any>) => void; remove: () => void; p: FlowProps }) {
    const { t } = useTrans();
    const d = node.data;
    const set = (k: string, v: unknown) => update({ ...d, [k]: v });
    const saveTo = [
        { value: 'none', label: t("Don't save") },
        { value: 'name', label: t('Contact name') },
        { value: 'email', label: t('Contact email') },
        { value: 'company', label: t('Company') },
        ...p.fields.map((f) => ({ value: `custom.${f.key}`, label: t('Field: :name', { name: f.label }) })),
        { value: 'var', label: t('Flow variable…') },
    ];
    const saveValue = (v: string | undefined) => (!v ? 'none' : v.startsWith('var.') ? 'var' : v);
    const textHint = t('Use {{first_name}}, {{custom.city}} or {{var.answer}} for saved answers.');
    const flowVars = [{ key: 'var.answer', label: t('Saved answer'), description: t('An answer saved by a question in this flow (use your own name after var.).'), example: 'Pune' }];
    const editor = (rows: number) => <MessageEditor compact rows={rows} value={d.text ?? ''} onChange={(v) => set('text', v)} extraVariables={flowVars} extraGroupLabel={t('This flow')} knownPrefixes={['var.']} />;

    return (
        <div className="grid gap-4">
            <div className="flex items-center justify-between gap-2">
                <span className="flex items-center gap-2 text-sm font-semibold">
                    <span className="size-2.5 rounded-full" style={{ background: NODE_META[node.type ?? 'message']?.color }} />
                    {t(NODE_META[node.type ?? 'message']?.label ?? '')}
                </span>
                {node.type !== 'start' && p.canManage && (
                    <Button variant="ghost" size="icon" className="size-8" onClick={remove} aria-label={t('Delete step')}>
                        <Trash2 className="size-4" />
                    </Button>
                )}
            </div>
            {node.type !== 'start' && (
                <F label={t('Label (optional)')}>
                    <Input value={d.label ?? ''} onChange={(e) => set('label', e.target.value)} className="h-9" />
                </F>
            )}

            {node.type === 'start' && <p className="text-sm text-muted-foreground">{t('The flow starts here when its trigger matches. Set the trigger in Settings.')}</p>}

            {['message', 'end', 'handoff'].includes(node.type ?? '') && (
                <F label={node.type === 'message' ? t('Message') : t('Message (optional)')} hint={textHint}>
                    {editor(5)}
                </F>
            )}
            {node.type === 'message' && (
                <F label={t('…or send a template')}>
                    <Pick label={t('Template')} value={d.template_id ? String(d.template_id) : 'none'} onChange={(v) => set('template_id', v === 'none' ? null : Number(v))} options={[{ value: 'none', label: t('No template') }, ...p.templates.map((x) => ({ value: String(x.id), label: x.name }))]} />
                </F>
            )}
            {node.type === 'handoff' && (
                <F label={t('Assign to')}>
                    <Pick label={t('Assign to')} value={d.assign_to ? String(d.assign_to) : 'none'} onChange={(v) => set('assign_to', v === 'none' ? null : Number(v))} options={[{ value: 'none', label: t('Leave unassigned') }, ...p.members.map((m) => ({ value: String(m.id), label: m.name }))]} />
                </F>
            )}

            {node.type === 'menu' && (
                <>
                    <F label={t('Question')} hint={t('Options are sent as a numbered list; customers reply with the number or the text.')}>
                        {editor(3)}
                    </F>
                    <F label={t('Options')}>
                        {(d.options ?? []).map((o: { id: string; label: string }, i: number) => (
                            <div key={o.id} className="flex gap-1.5">
                                <span className="w-5 pt-2 text-xs text-muted-foreground">{i + 1}.</span>
                                <Input value={o.label} onChange={(e) => set('options', d.options.map((x: { id: string }) => (x.id === o.id ? { ...x, label: e.target.value } : x)))} className="h-9" />
                                <Button variant="ghost" size="icon" className="size-9" onClick={() => set('options', d.options.filter((x: { id: string }) => x.id !== o.id))} aria-label={t('Remove')}>
                                    <X className="size-4" />
                                </Button>
                            </div>
                        ))}
                        {(d.options ?? []).length < 10 && (
                            <Button variant="outline" size="sm" className="w-fit" onClick={() => set('options', [...(d.options ?? []), { id: uid('opt'), label: '' }])}>
                                <Plus className="size-3.5" />
                                {t('Add option')}
                            </Button>
                        )}
                    </F>
                    <F label={t('Save the choice to')}>
                        <Pick label={t('Save the choice to')} value={saveValue(d.save_to)} onChange={(v) => set('save_to', v === 'none' ? null : v === 'var' ? 'var.choice' : v)} options={saveTo} />
                        {d.save_to?.startsWith('var.') && <Input value={d.save_to.slice(4)} onChange={(e) => set('save_to', 'var.' + e.target.value.replace(/[^a-z0-9_]/gi, ''))} className="h-9" aria-label={t('Variable name')} />}
                    </F>
                </>
            )}

            {node.type === 'question' && (
                <>
                    <F label={t('Question')} hint={textHint}>
                        {editor(3)}
                    </F>
                    <F label={t('Expect')}>
                        <Pick label={t('Expect')} value={d.validation ?? 'text'} onChange={(v) => set('validation', v)} options={[{ value: 'text', label: t('Any text') }, { value: 'number', label: t('A number') }, { value: 'email', label: t('An email') }, { value: 'phone', label: t('A phone number') }, { value: 'date', label: t('A date') }]} />
                    </F>
                    <F label={t('Save the answer to')}>
                        <Pick label={t('Save the answer to')} value={saveValue(d.save_to)} onChange={(v) => set('save_to', v === 'none' ? null : v === 'var' ? 'var.answer' : v)} options={saveTo} />
                        {d.save_to?.startsWith('var.') && <Input value={d.save_to.slice(4)} onChange={(e) => set('save_to', 'var.' + e.target.value.replace(/[^a-z0-9_]/gi, ''))} className="h-9" aria-label={t('Variable name')} />}
                    </F>
                    <F label={t('If the answer is not valid, say')}>
                        <Input value={d.error_text ?? ''} onChange={(e) => set('error_text', e.target.value)} className="h-9" placeholder={t('That does not look right. Please try again.')} />
                    </F>
                </>
            )}

            {node.type === 'condition' && (
                <>
                    <Pick label={t('Match')} value={d.match ?? 'all'} onChange={(v) => set('match', v)} options={[{ value: 'all', label: t('All rules must match') }, { value: 'any', label: t('Any rule matches') }]} />
                    {(d.rules ?? []).map((r: Record<string, string>, i: number) => {
                        const up = (k: string, v: string) => set('rules', d.rules.map((x: object, j: number) => (j === i ? { ...x, [k]: v } : x)));

                        return (
                            <div key={i} className="grid gap-1.5 rounded-lg border p-2">
                                <div className="flex gap-1.5">
                                    <Pick label={t('If')} value={r.subject ?? 'var'} onChange={(v) => up('subject', v)} options={[{ value: 'var', label: t('Flow variable') }, { value: 'field', label: t('Contact field') }, { value: 'tag', label: t('Tag') }, { value: 'business_hours', label: t('Business hours') }, { value: 'time', label: t('Time of day') }]} />
                                    <Button variant="ghost" size="icon" className="size-9 shrink-0" onClick={() => set('rules', d.rules.filter((_: unknown, j: number) => j !== i))} aria-label={t('Remove')}>
                                        <X className="size-4" />
                                    </Button>
                                </div>
                                {r.subject === 'tag' ? (
                                    <div className="flex gap-1.5">
                                        <Pick label={t('Operator')} value={r.op ?? 'has'} onChange={(v) => up('op', v)} options={[{ value: 'has', label: t('has tag') }, { value: 'not_has', label: t('does not have') }]} />
                                        <Pick label={t('Tag')} value={r.value ?? ''} onChange={(v) => up('value', v)} options={p.tags.map((x) => ({ value: String(x.id), label: x.name }))} />
                                    </div>
                                ) : r.subject === 'business_hours' ? (
                                    <Pick label={t('Operator')} value={r.op ?? 'open'} onChange={(v) => up('op', v)} options={[{ value: 'open', label: t('we are open') }, { value: 'closed', label: t('we are closed') }]} />
                                ) : (
                                    <>
                                        {r.subject !== 'time' && (
                                            <Input value={r.key ?? ''} onChange={(e) => up('key', e.target.value)} className="h-9" placeholder={r.subject === 'field' ? 'name / email / custom.city' : t('variable name')} aria-label={t('Key')} />
                                        )}
                                        <div className="flex gap-1.5">
                                            <Pick label={t('Operator')} value={r.op ?? 'eq'} onChange={(v) => up('op', v)} options={[{ value: 'eq', label: '=' }, { value: 'neq', label: '≠' }, { value: 'contains', label: t('contains') }, { value: 'gt', label: '>' }, { value: 'lt', label: '<' }, { value: 'exists', label: t('is set') }, { value: 'empty', label: t('is empty') }]} />
                                            <Input value={r.value ?? ''} onChange={(e) => up('value', e.target.value)} className="h-9" placeholder={r.subject === 'time' ? '18:00' : ''} aria-label={t('Value')} />
                                        </div>
                                    </>
                                )}
                            </div>
                        );
                    })}
                    <Button variant="outline" size="sm" className="w-fit" onClick={() => set('rules', [...(d.rules ?? []), { subject: 'var', op: 'eq', key: '', value: '' }])}>
                        <Plus className="size-3.5" />
                        {t('Add rule')}
                    </Button>
                </>
            )}

            {node.type === 'action' && (
                <>
                    <F label={t('Add tags')}>
                        <div className="flex flex-wrap gap-1">
                            {p.tags.map((tag) => {
                                const on = (d.add_tags ?? []).includes(tag.id);

                                return (
                                    <button key={tag.id} type="button" aria-pressed={on} onClick={() => set('add_tags', on ? d.add_tags.filter((x: number) => x !== tag.id) : [...(d.add_tags ?? []), tag.id])} className={cn('rounded-full border px-2 py-0.5 text-xs', on ? 'border-transparent text-white' : 'opacity-60')} style={on ? { background: tag.color } : undefined}>
                                        {tag.name}
                                    </button>
                                );
                            })}
                            {p.tags.length === 0 && <span className="text-xs text-muted-foreground">{t('No tags yet.')}</span>}
                        </div>
                    </F>
                    <F label={t('Set stage')}>
                        <Pick label={t('Set stage')} value={d.stage_id ? String(d.stage_id) : 'none'} onChange={(v) => set('stage_id', v === 'none' ? null : Number(v))} options={[{ value: 'none', label: t('Keep stage') }, ...p.stages.map((s) => ({ value: String(s.id), label: s.name }))]} />
                    </F>
                    <F label={t('Set a flow variable')}>
                        <div className="flex gap-1.5">
                            <Input value={d.set_var?.key ?? ''} onChange={(e) => set('set_var', { ...(d.set_var ?? {}), key: e.target.value.replace(/[^a-z0-9_]/gi, '') })} className="h-9" placeholder={t('name')} aria-label={t('Variable name')} />
                            <Input value={d.set_var?.value ?? ''} onChange={(e) => set('set_var', { ...(d.set_var ?? {}), value: e.target.value })} className="h-9" placeholder={t('value')} aria-label={t('Value')} />
                        </div>
                    </F>
                </>
            )}

            {node.type === 'delay' && (
                <F label={t('Wait (minutes)')}>
                    <Input type="number" min={1} value={d.minutes ?? 5} onChange={(e) => set('minutes', Number(e.target.value))} className="h-9" />
                </F>
            )}

            {(node.type === 'http' || node.type === 'webhook') && (
                <>
                    {node.type === 'http' && <Pick label={t('Method')} value={d.method ?? 'GET'} onChange={(v) => set('method', v)} options={['GET', 'POST', 'PUT', 'PATCH', 'DELETE'].map((m) => ({ value: m, label: m }))} />}
                    <F label={t('URL')} hint={t('Public http(s) addresses only. Variables work here: {{var.order}}')}>
                        <Input value={d.url ?? ''} onChange={(e) => set('url', e.target.value)} className="h-9 font-mono text-xs" placeholder="https://api.example.com/orders/{{var.order}}" />
                    </F>
                    {node.type === 'http' && (
                        <>
                            <F label={t('Headers')}>
                                {(d.headers ?? []).map((h: { key: string; value: string }, i: number) => (
                                    <div key={i} className="flex gap-1.5">
                                        <Input value={h.key} onChange={(e) => set('headers', d.headers.map((x: object, j: number) => (j === i ? { ...x, key: e.target.value } : x)))} className="h-8 text-xs" placeholder="Authorization" aria-label={t('Header name')} />
                                        <Input value={h.value} onChange={(e) => set('headers', d.headers.map((x: object, j: number) => (j === i ? { ...x, value: e.target.value } : x)))} className="h-8 text-xs" aria-label={t('Header value')} />
                                    </div>
                                ))}
                                <Button variant="outline" size="sm" className="w-fit" onClick={() => set('headers', [...(d.headers ?? []), { key: '', value: '' }])}>
                                    <Plus className="size-3.5" />
                                    {t('Add header')}
                                </Button>
                            </F>
                            {d.method && d.method !== 'GET' && (
                                <F label={t('Body (JSON)')}>
                                    <Textarea rows={3} value={d.body ?? ''} onChange={(e) => set('body', e.target.value)} className="font-mono text-xs" />
                                </F>
                            )}
                            <F label={t('Save from the response')} hint={t('Path like data.status → saved as {{var.status}}')}>
                                {(d.save ?? []).map((m: { path: string; to: string }, i: number) => (
                                    <div key={i} className="flex gap-1.5">
                                        <Input value={m.path} onChange={(e) => set('save', d.save.map((x: object, j: number) => (j === i ? { ...x, path: e.target.value } : x)))} className="h-8 text-xs" placeholder="data.status" aria-label={t('Response path')} />
                                        <Input value={(m.to ?? '').replace(/^var\./, '')} onChange={(e) => set('save', d.save.map((x: object, j: number) => (j === i ? { ...x, to: 'var.' + e.target.value.replace(/[^a-z0-9_]/gi, '') } : x)))} className="h-8 text-xs" placeholder="status" aria-label={t('Variable name')} />
                                    </div>
                                ))}
                                <Button variant="outline" size="sm" className="w-fit" onClick={() => set('save', [...(d.save ?? []), { path: '', to: 'var.' }])}>
                                    <Plus className="size-3.5" />
                                    {t('Add mapping')}
                                </Button>
                            </F>
                        </>
                    )}
                </>
            )}

            {node.type === 'ai' && (
                <F label={t('Instructions for the AI')} hint={t('Needs an AI provider (admin settings) and a plan with AI. Otherwise the "no AI" path is used.')}>
                    <Textarea rows={5} value={d.prompt ?? ''} onChange={(e) => set('prompt', e.target.value)} placeholder={t('Answer questions about our sweets and delivery. Be brief and friendly.')} />
                </F>
            )}

            {node.type === 'jump' && (
                <F label={t('Continue in flow')}>
                    <Pick label={t('Flow')} value={d.flow_id ? String(d.flow_id) : ''} onChange={(v) => set('flow_id', Number(v))} placeholder={t('Choose a flow')} options={p.flows.map((f) => ({ value: String(f.id), label: f.name }))} />
                </F>
            )}
        </div>
    );
}

type ChatLine = { kind: 'bot' | 'user' | 'note'; text: string };

function TestPanel({ flowId, onClose }: { flowId: number; onClose: () => void }) {
    const { t } = useTrans();
    const [lines, setLines] = useState<ChatLine[]>([]);
    const [state, setState] = useState<Record<string, any> | null>(null);
    const [text, setText] = useState('');
    const [busy, setBusy] = useState(false);
    const end = useRef<HTMLDivElement>(null);

    const call = async (action: 'start' | 'input' | 'resume', input?: string) => {
        setBusy(true);
        const res = await postJson<{ state: Record<string, any>; out: ChatLine[] }>(`/flows/${flowId}/simulate`, { action, state, input });
        setBusy(false);

        if (res.ok) {
            setState(res.data.state);
            setLines((l) => [...l, ...res.data.out, ...(res.data.state.done ? [{ kind: 'note' as const, text: res.data.state.done === 'handoff' ? t('Flow ended: handed over to the team') : t('Flow finished') }] : [])]);
        }
    };

    useEffect(() => {
        end.current?.scrollIntoView({ block: 'end' });
    }, [lines]);

    return (
        <div className="flex h-full flex-col">
            <div className="flex items-center justify-between border-b p-3">
                <span className="flex items-center gap-2 text-sm font-semibold">
                    <FlaskConical className="size-4 text-ai" />
                    {t('Test mode')}
                </span>
                <div className="flex gap-1">
                    <Button variant="ghost" size="sm" onClick={() => { setLines([]); setState(null); }}>
                        <RotateCcw className="size-3.5" />
                        {t('Reset')}
                    </Button>
                    <Button variant="ghost" size="icon" className="size-8" onClick={onClose} aria-label={t('Close')}>
                        <X className="size-4" />
                    </Button>
                </div>
            </div>
            <div className="flex-1 space-y-2 overflow-y-auto bg-[#efeae2] p-3 dark:bg-[#0b141a]">
                {lines.length === 0 && (
                    <div className="py-8 text-center">
                        <p className="mb-3 text-xs text-muted-foreground">{t('Simulates the current draft. Nothing is sent and no contact is changed.')}</p>
                        <Button variant="ai" size="sm" onClick={() => call('start')} disabled={busy}>
                            <Play className="size-3.5" />
                            {t('Start test')}
                        </Button>
                    </div>
                )}
                {lines.map((l, i) =>
                    l.kind === 'note' ? (
                        <p key={i} className="text-center text-[11px] text-muted-foreground italic">
                            {l.text}
                        </p>
                    ) : (
                        <div key={i} className={cn('flex', l.kind === 'user' ? 'justify-end' : 'justify-start')}>
                            <p className={cn('max-w-[85%] rounded-xl px-3 py-1.5 text-sm whitespace-pre-wrap shadow-sm', l.kind === 'user' ? 'bg-[#d9fdd3] text-[#111b21] dark:bg-[#005c4b] dark:text-white' : 'bg-white text-[#111b21] dark:bg-[#202c33] dark:text-white')}>{l.text}</p>
                        </div>
                    ),
                )}
                {state?.wait === 'delay' && (
                    <div className="text-center">
                        <Button size="sm" variant="outline" onClick={() => call('resume')} disabled={busy}>
                            {t('Continue after the wait')}
                        </Button>
                    </div>
                )}
                <div ref={end} />
            </div>
            <form
                className="flex gap-2 border-t p-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    if (!text.trim() || !state || state.done) {
                        return;
                    }
                    setLines((l) => [...l, { kind: 'user', text }]);
                    call('input', text);
                    setText('');
                }}
            >
                <Input value={text} onChange={(e) => setText(e.target.value)} placeholder={state && !state.done ? t('Reply as the customer…') : t('Start the test first')} disabled={!state || !!state.done} aria-label={t('Reply as the customer…')} />
                <Button type="submit" size="icon" variant="ai" disabled={busy || !state || !!state.done} aria-label={t('Send')}>
                    {busy ? <Loader2 className="size-4 animate-spin" /> : <Send className="size-4" />}
                </Button>
            </form>
        </div>
    );
}

function SettingsDialog({ open, onOpenChange, p }: { open: boolean; onOpenChange: (o: boolean) => void; p: FlowProps }) {
    const { t } = useTrans();
    const [tr, setTr] = useState<Record<string, any>>({ ...p.flow.trigger, keywords: (p.flow.trigger.keywords ?? []).join(', ') });
    const [name, setName] = useState(p.flow.name);
    const [escape, setEscape] = useState(p.flow.escape_keyword);
    const [timeout, setTimeoutMin] = useState(p.flow.timeout_minutes);

    const save = () =>
        router.patch(
            `/flows/${p.flow.id}`,
            { name, escape_keyword: escape, timeout_minutes: timeout, trigger: { ...tr, keywords: String(tr.keywords ?? '').split(',').map((k: string) => k.trim()).filter(Boolean) } } as unknown as Record<string, string>,
            { preserveScroll: true, onSuccess: () => onOpenChange(false) },
        );

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="rounded-2xl sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{t('Flow settings')}</DialogTitle>
                </DialogHeader>
                <div className="grid gap-4">
                    <F label={t('Name')}>
                        <Input value={name} onChange={(e) => setName(e.target.value)} />
                    </F>
                    <F label={t('Start this flow when')}>
                        <Pick
                            label={t('Trigger')}
                            value={tr.type}
                            onChange={(v) => setTr({ ...tr, type: v })}
                            options={[
                                { value: 'keyword', label: t('A message has a keyword') },
                                { value: 'first_message', label: t('A new contact writes for the first time') },
                                { value: 'any_message', label: t('Any message (when no other flow matches)') },
                                { value: 'campaign_reply', label: t('Someone replies to a campaign') },
                                { value: 'button_reply', label: t('Someone taps a button / list item') },
                                { value: 'webhook', label: t('Your system calls a webhook') },
                            ]}
                        />
                    </F>
                    {tr.type === 'keyword' && (
                        <div className="grid grid-cols-[140px_1fr] gap-2">
                            <Pick label={t('Match')} value={tr.match ?? 'contains'} onChange={(v) => setTr({ ...tr, match: v })} options={[{ value: 'contains', label: t('contains') }, { value: 'exact', label: t('is exactly') }, { value: 'starts_with', label: t('starts with') }]} />
                            <Input value={tr.keywords} onChange={(e) => setTr({ ...tr, keywords: e.target.value })} placeholder="hi, menu, help" aria-label={t('Keywords (comma separated)')} />
                        </div>
                    )}
                    {tr.type === 'campaign_reply' && (
                        <Pick label={t('Campaign')} value={tr.campaign_id ? String(tr.campaign_id) : 'any'} onChange={(v) => setTr({ ...tr, campaign_id: v === 'any' ? null : Number(v) })} options={[{ value: 'any', label: t('Any campaign') }, ...p.campaigns.map((c) => ({ value: String(c.id), label: c.name }))]} />
                    )}
                    {tr.type === 'webhook' && (
                        <p className="rounded-lg bg-muted p-3 text-xs break-all">
                            {p.flow.webhook_url ? (
                                <>
                                    POST <code>{p.flow.webhook_url}</code>
                                    <br />
                                    {'{"phone": "+919876543210", "vars": {"order": "123"}}'}
                                </>
                            ) : (
                                t('Save to generate the webhook address.')
                            )}
                        </p>
                    )}
                    {p.numbers.length > 1 && (
                        <F label={t('Only on these numbers (none = all)')}>
                            <div className="flex flex-wrap gap-3">
                                {p.numbers.map((n) => {
                                    const ids: number[] = tr.number_ids ?? [];

                                    return (
                                        <label key={n.id} className="flex items-center gap-2 text-sm">
                                            <Checkbox checked={ids.includes(n.id)} onCheckedChange={(v) => setTr({ ...tr, number_ids: v ? [...ids, n.id] : ids.filter((x) => x !== n.id) })} />
                                            {n.name || n.phone}
                                        </label>
                                    );
                                })}
                            </div>
                        </F>
                    )}
                    <div className="grid grid-cols-2 gap-3">
                        <F label={t('"Talk to a person" keyword')} hint={t('Ends the bot and opens Live Chat')}>
                            <Input value={escape} onChange={(e) => setEscape(e.target.value)} />
                        </F>
                        <F label={t('Give up waiting after (minutes)')}>
                            <Input type="number" min={5} value={timeout} onChange={(e) => setTimeoutMin(Number(e.target.value))} />
                        </F>
                    </div>
                </div>
                <DialogFooter>
                    <Button variant="ai" onClick={save}>
                        {t('Save settings')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function Builder(p: FlowProps) {
    const { t } = useTrans();
    const { appearance } = useAppearance();
    const rf = useReactFlow();
    const [nodes, setNodes, onNodesChange] = useNodesState<Node<FlowNodeData>>(p.flow.graph.nodes ?? []);
    const [edges, setEdges, onEdgesChange] = useEdgesState<Edge>(p.flow.graph.edges ?? []);
    const [selected, setSelected] = useState<string | null>(null);
    const [saving, setSaving] = useState<'idle' | 'saving' | 'saved' | 'error'>('idle');
    const [dirty, setDirty] = useState(p.flow.dirty || p.flow.version === 0);
    const [testing, setTesting] = useState(false);
    const [settings, setSettings] = useState(false);
    const [showStats, setShowStats] = useState(false);
    const first = useRef(true);
    const fill = useFillHeight<HTMLDivElement>(520);
    const errors = ((usePage().props as { errors?: Record<string, string> }).errors ?? {}).publish;

    useEffect(() => {
        if (first.current) {
            first.current = false;

            return;
        }

        if (!p.canManage) {
            return;
        }

        setSaving('saving');
        const id = setTimeout(async () => {
            const strip = (n: Node<FlowNodeData>) => ({ id: n.id, type: n.type, position: { x: Math.round(n.position.x), y: Math.round(n.position.y) }, data: Object.fromEntries(Object.entries(n.data).filter(([k]) => !['stats', 'problem'].includes(k))) });
            const res = await fetch(`/flows/${p.flow.id}`, {
                method: 'PATCH',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrfToken() },
                body: JSON.stringify({ graph: { nodes: nodes.map(strip), edges: edges.map((e) => ({ id: e.id, source: e.source, sourceHandle: e.sourceHandle ?? 'next', target: e.target })) } }),
            });
            setSaving(res.ok ? 'saved' : 'error');
            setDirty(true);
        }, 1200);

        return () => clearTimeout(id);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [JSON.stringify(nodes.map((n) => [n.id, n.position.x | 0, n.position.y | 0, n.data])), JSON.stringify(edges.map((e) => [e.source, e.sourceHandle, e.target]))]);

    const onConnect = useCallback((c: Connection) => setEdges((eds) => addEdge({ ...c, id: uid('e'), sourceHandle: c.sourceHandle ?? 'next' }, eds.filter((e) => !(e.source === c.source && (e.sourceHandle ?? 'next') === (c.sourceHandle ?? 'next'))))), [setEdges]);

    const add = (type: string) => {
        const center = rf.screenToFlowPosition({ x: window.innerWidth / 2, y: window.innerHeight / 2 });
        const defaults: Record<string, Record<string, any>> = {
            message: { text: '' },
            menu: { text: '', options: [{ id: uid('opt'), label: t('Option 1') }, { id: uid('opt'), label: t('Option 2') }] },
            question: { text: '', validation: 'text', save_to: 'var.answer' },
            condition: { match: 'all', rules: [{ subject: 'var', key: '', op: 'eq', value: '' }] },
            delay: { minutes: 5 },
            http: { method: 'GET', url: '', headers: [], save: [] },
        };
        const id = uid(type);
        setNodes((ns) => [...ns, { id, type, position: { x: center.x - 120, y: center.y - 40 }, data: defaults[type] ?? {} }]);
        setSelected(id);
    };

    const view = useMemo(() => nodes.map((n) => ({ ...n, data: { ...n.data, stats: showStats ? (p.stats[n.id] ?? { hits: 0, stops: 0 }) : null } })), [nodes, showStats, p.stats]);
    const node = nodes.find((n) => n.id === selected) ?? null;
    const statusLabel: Record<string, string> = { draft: t('Draft'), active: t('Live'), paused: t('Paused') };

    return (
        <div ref={fill.ref} style={fill.style} className="flex h-[calc(100svh-4rem)] flex-col">
            <header className="flex flex-wrap items-center gap-2 border-b bg-card/80 px-3 py-2 backdrop-blur">
                <Button variant="ghost" size="icon" className="size-8" asChild aria-label={t('Back')}>
                    <Link href="/flows">
                        <ArrowLeft className="size-4" />
                    </Link>
                </Button>
                <div className="min-w-0">
                    <p className="flex items-center gap-2 truncate font-semibold">
                        {p.flow.name}
                        <Badge variant={p.flow.status === 'active' ? 'brand' : p.flow.status === 'paused' ? 'outline' : 'ai'}>{statusLabel[p.flow.status]}</Badge>
                        {p.flow.version > 0 && <span className="text-xs font-normal text-muted-foreground">v{p.flow.version}</span>}
                    </p>
                    <p className="truncate text-xs text-muted-foreground">{triggerLabel(p.flow.trigger, t)}</p>
                </div>
                <span className="ml-2 flex items-center gap-1 text-xs text-muted-foreground" aria-live="polite">
                    {saving === 'saving' && (
                        <>
                            <Loader2 className="size-3 animate-spin" />
                            {t('Saving…')}
                        </>
                    )}
                    {saving === 'saved' && (
                        <>
                            <Check className="size-3" />
                            {t('Draft saved')}
                        </>
                    )}
                    {saving === 'error' && <span className="text-destructive-foreground">{t('Could not save')}</span>}
                </span>
                <div className="ml-auto flex flex-wrap items-center gap-1.5">
                    <Button variant={showStats ? 'secondary' : 'ghost'} size="sm" onClick={() => setShowStats((s) => !s)} aria-pressed={showStats}>
                        <BarChart3 className="size-3.5" />
                        <span className="hidden md:inline">{t('Analytics')}</span>
                    </Button>
                    <Button variant={testing ? 'secondary' : 'outline'} size="sm" onClick={() => setTesting((s) => !s)}>
                        <FlaskConical className="size-3.5" />
                        {t('Test')}
                    </Button>
                    {p.canManage && (
                        <>
                            <Button variant="outline" size="sm" onClick={() => setSettings(true)}>
                                <Settings2 className="size-3.5" />
                                <span className="hidden md:inline">{t('Settings')}</span>
                            </Button>
                            {p.versions.length > 0 && (
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <Button variant="ghost" size="icon" className="size-8" aria-label={t('Versions')}>
                                            <History className="size-4" />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end">
                                        <DropdownMenuLabel className="text-xs text-muted-foreground">{t('Load a published version')}</DropdownMenuLabel>
                                        {p.versions.map((v) => (
                                            <DropdownMenuItem key={v.id} onSelect={() => confirm(t('Replace the draft with version :v?', { v: v.version })) && router.post(`/flows/${p.flow.id}/versions/${v.id}`, {}, { onSuccess: () => window.location.reload() })}>
                                                v{v.version} · {formatDateTime(v.created_at)}
                                            </DropdownMenuItem>
                                        ))}
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            )}
                            {p.flow.version > 0 && (
                                <Button variant="outline" size="sm" onClick={() => router.post(`/flows/${p.flow.id}/status`, {}, { preserveScroll: true })}>
                                    {p.flow.status === 'active' ? <Pause className="size-3.5" /> : <Play className="size-3.5" />}
                                    {p.flow.status === 'active' ? t('Pause') : t('Turn on')}
                                </Button>
                            )}
                            <Button variant="ai" size="sm" disabled={!dirty && p.flow.version > 0} onClick={() => router.post(`/flows/${p.flow.id}/publish`, {}, { preserveScroll: true, onSuccess: () => setDirty(false) })}>
                                <Rocket className="size-3.5" />
                                {t('Publish')}
                            </Button>
                        </>
                    )}
                </div>
                {errors && <p className="w-full rounded-lg bg-destructive/10 px-3 py-1.5 text-xs text-destructive-foreground">{errors}</p>}
            </header>
            <div className="flex min-h-0 flex-1">
                {p.canManage && (
                    <aside className="hidden w-48 shrink-0 flex-col gap-1 overflow-y-auto border-r bg-card/50 p-2 md:flex" aria-label={t('Add a step')}>
                        <p className="px-1 py-1 text-[11px] font-medium tracking-wide text-muted-foreground uppercase">{t('Add a step')}</p>
                        {Object.entries(NODE_META)
                            .filter(([k]) => k !== 'start')
                            .map(([k, m]) => (
                                <button key={k} type="button" onClick={() => add(k)} className="flex items-center gap-2 rounded-lg px-2 py-1.5 text-left text-sm hover:bg-accent">
                                    <span className="flex size-6 items-center justify-center rounded-md text-white" style={{ background: m.color }}>
                                        <m.icon className="size-3.5" />
                                    </span>
                                    {t(m.label)}
                                </button>
                            ))}
                    </aside>
                )}
                <div className="relative min-w-0 flex-1">
                    <ReactFlow
                        nodes={view}
                        edges={edges}
                        nodeTypes={nodeTypes}
                        onNodesChange={p.canManage ? onNodesChange : undefined}
                        onEdgesChange={p.canManage ? onEdgesChange : undefined}
                        onConnect={p.canManage ? onConnect : undefined}
                        onSelectionChange={({ nodes: sel }) => setSelected(sel[0]?.id ?? null)}
                        nodesDraggable={p.canManage}
                        deleteKeyCode={p.canManage ? ['Backspace', 'Delete'] : null}
                        colorMode={appearance === 'system' ? 'system' : appearance}
                        defaultEdgeOptions={{ animated: true }}
                        fitView
                        fitViewOptions={{ padding: 0.3 }}
                        proOptions={{ hideAttribution: true }}
                    >
                        <Background gap={18} />
                        <MiniMap pannable zoomable className="!hidden sm:!block" />
                        <Controls />
                    </ReactFlow>
                    {p.activeSessions > 0 && <p className="absolute bottom-3 left-1/2 -translate-x-1/2 rounded-full bg-card px-3 py-1 text-xs shadow">{t(':n people are in this flow right now', { n: p.activeSessions })}</p>}
                </div>
                {(node || testing) && (
                    <aside className="w-80 shrink-0 overflow-y-auto border-l bg-card/80 backdrop-blur" aria-label={testing ? t('Test mode') : t('Step settings')}>
                        {testing ? (
                            <TestPanel flowId={p.flow.id} onClose={() => setTesting(false)} />
                        ) : (
                            node && (
                                <div className="p-4">
                                    <Inspector
                                        key={node.id}
                                        node={node}
                                        p={p}
                                        update={(data) => setNodes((ns) => ns.map((n) => (n.id === node.id ? { ...n, data } : n)))}
                                        remove={() => {
                                            setNodes((ns) => ns.filter((n) => n.id !== node.id));
                                            setEdges((es) => es.filter((e) => e.source !== node.id && e.target !== node.id));
                                            setSelected(null);
                                        }}
                                    />
                                </div>
                            )
                        )}
                    </aside>
                )}
            </div>
            <SettingsDialog open={settings} onOpenChange={setSettings} p={p} />
        </div>
    );
}

export default function FlowEdit(p: FlowProps) {
    const { t } = useTrans();

    return (
        <>
            <Head title={`${p.flow.name} · ${t('Chatbot flows')}`} />
            <ReactFlowProvider>
                <Builder {...p} />
            </ReactFlowProvider>
        </>
    );
}

FlowEdit.layout = ({ flow }: FlowProps) => ({
    breadcrumbs: [{ title: 'Chatbot flows', href: '/flows' }, { title: flow.name, href: `/flows/${flow.id}`, raw: true }],
});
