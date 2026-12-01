import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, BarChart3, MessageSquareReply, Plus, Tag, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { TagPill } from '@/components/contacts/tag-pill';
import InputError from '@/components/input-error';
import { PageBody, PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/hooks/use-trans';

type Agent = { id: number; name: string; sent: number; avg_response: number | null; resolved: number; open: number };
type Props = {
    agents: Agent[];
    totals: { conversations: number; waiting: number; avg_response: number | null; resolved: number };
    labels: { id: number; name: string; color: string }[];
    quickReplies: { id: number; shortcut: string; title: string; body: string }[];
    canManage: boolean;
};

const PALETTE = ['#10b981', '#0ea5e9', '#6366f1', '#f59e0b', '#f43f5e', '#8b5cf6', '#64748b'];

function duration(s: number | null, t: (k: string, r?: Record<string, string | number>) => string): string {
    if (s === null) {
        return '—';
    }

    if (s < 60) {
        return t(':n s', { n: s });
    }

    if (s < 3600) {
        return t(':n min', { n: Math.round(s / 60) });
    }

    return t(':n h', { n: Math.round((s / 3600) * 10) / 10 });
}

export default function InboxStats({ agents, totals, labels, quickReplies, canManage }: Props) {
    const { t } = useTrans();
    const label = useForm({ name: '', color: PALETTE[0] });
    const reply = useForm({ shortcut: '', title: '', body: '' });

    return (
        <>
            <Head title={t('Team & settings')} />
            <PageBody>
                <Link href="/live-chat" className="inline-flex w-fit items-center gap-1 text-sm text-muted-foreground hover:text-foreground">
                    <ArrowLeft className="size-4" />
                    {t('Live Chat')}
                </Link>
                <PageHeader
                    icon={BarChart3}
                    tone="teal"
                    title={t('Team & settings')}
                    description={t('Agent performance over the last 30 days, plus chat labels and quick replies.')}
                    stats={[
                        { label: t('Conversations'), value: totals.conversations },
                        { label: t('Waiting for a reply'), value: totals.waiting },
                        { label: t('Avg. first response'), value: duration(totals.avg_response, t) },
                        { label: t('Resolved'), value: totals.resolved },
                    ]}
                />
                <section className="overflow-hidden rounded-2xl border bg-card/80 shadow-soft">
                    <table className="w-full text-sm">
                        <thead className="bg-surface-2/80 text-xs text-muted-foreground">
                            <tr>
                                <th className="px-4 py-2.5 text-left font-medium">{t('Agent')}</th>
                                <th className="px-4 py-2.5 text-right font-medium">{t('Replies sent')}</th>
                                <th className="px-4 py-2.5 text-right font-medium">{t('Avg. first response')}</th>
                                <th className="px-4 py-2.5 text-right font-medium">{t('Resolved')}</th>
                                <th className="px-4 py-2.5 text-right font-medium">{t('Open now')}</th>
                            </tr>
                        </thead>
                        <tbody className="tabular">
                            {agents.map((a) => (
                                <tr key={a.id} className="border-t">
                                    <td className="px-4 py-3 font-medium">{a.name}</td>
                                    <td className="px-4 py-3 text-right">{a.sent}</td>
                                    <td className="px-4 py-3 text-right">{duration(a.avg_response, t)}</td>
                                    <td className="px-4 py-3 text-right">{a.resolved}</td>
                                    <td className="px-4 py-3 text-right">{a.open}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </section>

                <div className="grid gap-6 lg:grid-cols-2">
                    <section className="grid content-start gap-3 rounded-2xl border bg-card/80 p-5 shadow-soft">
                        <h2 className="flex items-center gap-2 font-medium">
                            <Tag className="size-4 text-brand" />
                            {t('Chat labels')}
                        </h2>
                        <ul className="flex flex-wrap gap-1.5">
                            {labels.length === 0 && <li className="text-sm text-muted-foreground">{t('No labels yet.')}</li>}
                            {labels.map((l) => (
                                <li key={l.id} className="inline-flex items-center gap-1">
                                    <TagPill tag={l} className="h-6 px-2.5 text-xs" />
                                    {canManage && (
                                        <button type="button" aria-label={t('Delete :name', { name: l.name })} className="text-muted-foreground hover:text-destructive-foreground" onClick={() => confirm(t('Delete the label ":name"?', { name: l.name })) && router.delete(`/live-chat/labels/${l.id}`, { preserveScroll: true })}>
                                            <Trash2 className="size-3.5" />
                                        </button>
                                    )}
                                </li>
                            ))}
                        </ul>
                        {canManage && (
                            <form
                                onSubmit={(e: FormEvent) => {
                                    e.preventDefault();
                                    label.post('/live-chat/labels', { preserveScroll: true, onSuccess: () => label.reset() });
                                }}
                                className="flex flex-wrap items-center gap-2 border-t pt-3"
                            >
                                <Input value={label.data.name} onChange={(e) => label.setData('name', e.target.value)} placeholder={t('e.g. Order issue')} className="h-9 w-44 flex-1" aria-label={t('Label name')} required maxLength={40} />
                                <div className="flex gap-1" role="radiogroup" aria-label={t('Colour')}>
                                    {PALETTE.map((c) => (
                                        <button key={c} type="button" role="radio" aria-checked={label.data.color === c} aria-label={c} onClick={() => label.setData('color', c)} className={`size-5 rounded-full ${label.data.color === c ? 'ring-2 ring-foreground/60 ring-offset-2 ring-offset-background' : ''}`} style={{ background: c }} />
                                    ))}
                                </div>
                                <Button type="submit" size="sm" disabled={label.processing}>
                                    <Plus className="size-3.5" />
                                    {t('Add')}
                                </Button>
                                <InputError message={label.errors.name} className="w-full" />
                            </form>
                        )}
                    </section>

                    <section className="grid content-start gap-3 rounded-2xl border bg-card/80 p-5 shadow-soft">
                        <h2 className="flex items-center gap-2 font-medium">
                            <MessageSquareReply className="size-4 text-brand" />
                            {t('Quick replies')}
                        </h2>
                        <p className="text-xs text-muted-foreground">{t('Type / in the chat box to use them.')}</p>
                        <ul className="grid gap-2">
                            {quickReplies.length === 0 && <li className="text-sm text-muted-foreground">{t('No quick replies yet.')}</li>}
                            {quickReplies.map((r) => (
                                <li key={r.id} className="flex items-start gap-2 rounded-xl border p-3 text-sm">
                                    <code className="shrink-0 text-xs text-brand">/{r.shortcut}</code>
                                    <span className="min-w-0 flex-1">
                                        <span className="block font-medium">{r.title}</span>
                                        <span className="line-clamp-2 text-muted-foreground">{r.body}</span>
                                    </span>
                                    {canManage && (
                                        <button type="button" aria-label={t('Delete :name', { name: r.title })} className="text-muted-foreground hover:text-destructive-foreground" onClick={() => router.delete(`/live-chat/quick-replies/${r.id}`, { preserveScroll: true })}>
                                            <Trash2 className="size-3.5" />
                                        </button>
                                    )}
                                </li>
                            ))}
                        </ul>
                        {canManage && (
                            <form
                                onSubmit={(e: FormEvent) => {
                                    e.preventDefault();
                                    reply.post('/live-chat/quick-replies', { preserveScroll: true, onSuccess: () => reply.reset() });
                                }}
                                className="grid gap-2 border-t pt-3"
                            >
                                <div className="grid grid-cols-[140px_1fr] gap-2">
                                    <div className="grid gap-1">
                                        <Label htmlFor="qr-short" className="text-xs">
                                            {t('Shortcut')}
                                        </Label>
                                        <Input id="qr-short" value={reply.data.shortcut} onChange={(e) => reply.setData('shortcut', e.target.value.toLowerCase().replace(/[^a-z0-9_-]/g, ''))} placeholder="price" required />
                                    </div>
                                    <div className="grid gap-1">
                                        <Label htmlFor="qr-title" className="text-xs">
                                            {t('Title')}
                                        </Label>
                                        <Input id="qr-title" value={reply.data.title} onChange={(e) => reply.setData('title', e.target.value)} placeholder={t('Price list')} required />
                                    </div>
                                </div>
                                <Textarea value={reply.data.body} onChange={(e) => reply.setData('body', e.target.value)} rows={3} placeholder={t('Hi {{first_name|there}}, here is our price list…')} aria-label={t('Message')} required />
                                <InputError message={reply.errors.shortcut ?? reply.errors.body} />
                                <Button type="submit" size="sm" className="w-fit" disabled={reply.processing}>
                                    <Plus className="size-3.5" />
                                    {t('Add quick reply')}
                                </Button>
                            </form>
                        )}
                    </section>
                </div>
            </PageBody>
        </>
    );
}

InboxStats.layout = { breadcrumbs: [{ title: 'Live Chat', href: '/live-chat' }, { title: 'Team & settings', href: '/live-chat/stats' }] };
