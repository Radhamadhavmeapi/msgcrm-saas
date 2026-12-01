import { Handle, Position } from '@xyflow/react';
import type { NodeProps } from '@xyflow/react';
import { Bot, Clock, CornerDownRight, FlagTriangleRight, GitBranch, Globe, HelpCircle, ListOrdered, MessageSquare, Play, Send, UserRound, Wand2, Webhook } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

export type FlowNodeData = Record<string, any> & { stats?: { hits: number; stops: number } | null; problem?: boolean };

export const NODE_META: Record<string, { icon: LucideIcon; color: string; label: string }> = {
    start: { icon: Play, color: '#10b981', label: 'Start' },
    message: { icon: MessageSquare, color: '#0ea5e9', label: 'Send message' },
    menu: { icon: ListOrdered, color: '#8b5cf6', label: 'Menu' },
    question: { icon: HelpCircle, color: '#6366f1', label: 'Ask a question' },
    condition: { icon: GitBranch, color: '#f59e0b', label: 'Condition' },
    action: { icon: Wand2, color: '#14b8a6', label: 'Update contact' },
    delay: { icon: Clock, color: '#64748b', label: 'Wait' },
    handoff: { icon: UserRound, color: '#f43f5e', label: 'Hand over to team' },
    http: { icon: Globe, color: '#0891b2', label: 'HTTP request' },
    webhook: { icon: Webhook, color: '#0d9488', label: 'Webhook out' },
    ai: { icon: Bot, color: '#a855f7', label: 'AI reply' },
    jump: { icon: CornerDownRight, color: '#78716c', label: 'Go to flow' },
    end: { icon: FlagTriangleRight, color: '#475569', label: 'End' },
};

function summary(type: string, d: FlowNodeData): string {
    switch (type) {
        case 'message':
        case 'question':
        case 'menu':
        case 'end':
        case 'handoff':
            return (d.text as string) || (d.template_id ? 'Template' : '');
        case 'delay':
            return `${d.minutes ?? 1} min`;
        case 'http':
            return `${d.method ?? 'GET'} ${d.url ?? ''}`;
        case 'webhook':
            return d.url ?? '';
        case 'ai':
            return d.prompt ?? '';
        case 'condition':
            return `${(d.rules ?? []).length} rule(s)`;
        default:
            return '';
    }
}

function Out({ id, label, index, total, color }: { id: string; label?: string; index: number; total: number; color?: string }) {
    const left = total === 1 ? 50 : 12 + (76 * index) / (total - 1);

    return (
        <>
            {label && (
                <span className="pointer-events-none absolute -bottom-5 max-w-[72px] -translate-x-1/2 truncate text-[9px] whitespace-nowrap text-muted-foreground" style={{ left: `${left}%` }}>
                    {label}
                </span>
            )}
            <Handle id={id} type="source" position={Position.Bottom} style={{ left: `${left}%`, background: color }} className="!size-3 !border-2 !border-background" />
        </>
    );
}

export function FlowNode({ type, data, selected }: NodeProps & { data: FlowNodeData }) {
    const { t } = useTrans();
    const meta = NODE_META[type] ?? NODE_META.message;
    const Icon = meta.icon;
    const outs: { id: string; label?: string; color?: string }[] =
        type === 'menu'
            ? [...(data.options ?? []).map((o: { id: string; label: string }, i: number) => ({ id: o.id, label: `${i + 1}. ${o.label}`.slice(0, 18) })), { id: 'fallback', label: t('other'), color: '#94a3b8' }]
            : type === 'condition'
              ? [
                    { id: 'true', label: t('yes'), color: '#10b981' },
                    { id: 'false', label: t('no'), color: '#f43f5e' },
                ]
              : type === 'http'
                ? [
                      { id: 'success', label: t('ok'), color: '#10b981' },
                      { id: 'failure', label: t('error'), color: '#f43f5e' },
                  ]
                : type === 'ai'
                  ? [{ id: 'next', label: t('replied') }, { id: 'fallback', label: t('no AI'), color: '#94a3b8' }]
                  : ['end', 'handoff', 'jump'].includes(type)
                    ? []
                    : [{ id: 'next' }];

    return (
        <div style={{ width: Math.max(240, outs.length * 78) }} className={cn('rounded-xl border bg-card text-card-foreground shadow-md transition-shadow', selected && 'ring-2 ring-[color-mix(in_oklab,var(--ai-to)_60%,transparent)]', data.problem && 'border-destructive')}>
            {type !== 'start' && <Handle type="target" position={Position.Top} className="!size-3 !border-2 !border-background !bg-muted-foreground" />}
            <div className="flex items-center gap-2 rounded-t-xl px-3 py-2 text-xs font-semibold text-white" style={{ background: meta.color }}>
                <Icon className="size-3.5" />
                <span className="truncate">{(data.label as string) || t(meta.label)}</span>
                {data.stats && (
                    <span className="ml-auto rounded bg-black/20 px-1.5 text-[10px] font-medium tabular" title={t('visits / drop-offs')}>
                        {data.stats.hits}
                        {data.stats.stops > 0 && <span className="opacity-80"> · ↓{data.stats.stops}</span>}
                    </span>
                )}
            </div>
            <div className="min-h-8 px-3 py-2 pb-4 text-xs break-words text-muted-foreground">
                <p className="line-clamp-3 whitespace-pre-wrap">{summary(type, data) || (type === 'start' ? t('Trigger') : '…')}</p>
            </div>
            {outs.map((o, i) => (
                <Out key={o.id} id={o.id} label={outs.length > 1 ? o.label : undefined} index={i} total={outs.length} color={o.color} />
            ))}
            {type === 'start' && <Send className="hidden" />}
        </div>
    );
}

export const nodeTypes = Object.fromEntries(Object.keys(NODE_META).map((k) => [k, FlowNode]));
