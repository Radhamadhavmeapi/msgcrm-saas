import { Head, Link, router, useForm } from '@inertiajs/react';
import { Lock, Plus, Sparkles, Workflow } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { relativeTime } from '@/components/numbers/number-card';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTrans } from '@/hooks/use-trans';
import { triggerLabel } from '@/components/flows/trigger';
import { cn } from '@/lib/utils';

type FlowCard = { id: number; name: string; status: 'draft' | 'active' | 'paused'; trigger: Record<string, any>; version: number; published_at: string | null; entries: number; completions: number; handoffs: number; dirty: boolean; updated_at: string };

export default function Flows({ flows, templates, allowed, limit, canManage }: { flows: FlowCard[]; templates: { key: string; name: string; description: string }[]; allowed: boolean; limit: number | null; canManage: boolean }) {
    const { t, locale } = useTrans();
    const [open, setOpen] = useState(false);
    const form = useForm({ name: '', template: '' as string | null });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, template: d.template || null }));
        form.post('/flows');
    };
    const status: Record<string, string> = { draft: t('Draft'), active: t('Live'), paused: t('Paused') };

    return (
        <>
            <Head title={t('Chatbot flows')} />
            <PageBody>
                <PageHeader
                    icon={Workflow}
                    tone="violet"
                    title={t('Chatbot flows')}
                    description={t('Build WhatsApp bots visually: menus, questions, conditions, API calls and handover to your team.')}
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <Link href="/templates/gallery?tab=flows" data-test="open-flow-gallery">
                                    <Sparkles />
                                    {t('Flow gallery')}
                                </Link>
                            </Button>
                            {canManage && allowed && (
                                <Button variant="ai" onClick={() => setOpen(true)} disabled={limit !== null && flows.length >= limit}>
                                    <Plus />
                                    {t('New flow')}
                                </Button>
                            )}
                        </>
                    }
                />
                {!allowed && (
                    <div className="flex items-center gap-3 rounded-2xl border-gradient-ai p-4 text-sm">
                        <Lock className="size-5 text-ai" />
                        <span className="flex-1">{t('The flow builder is not included in your plan.')}</span>
                        <Button variant="ai" size="sm" asChild>
                            <Link href="/billing">{t('See plans')}</Link>
                        </Button>
                    </div>
                )}
                {flows.length === 0 ? (
                    <EmptyState icon={Workflow} title={t('No flows yet')} description={t('Start from a template — lead capture, FAQ, appointments or order status — and adjust it to your business.')} action={canManage && allowed ? <Button variant="ai" onClick={() => setOpen(true)}>{t('New flow')}</Button> : undefined} />
                ) : (
                    <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        {flows.map((f) => (
                            <li key={f.id} className="relative flex flex-col gap-3 rounded-2xl border bg-card/80 p-5 shadow-soft backdrop-blur-sm hover-lift">
                                <div className="flex items-start justify-between gap-2">
                                    <Link href={`/flows/${f.id}`} className="font-semibold after:absolute after:inset-0">
                                        {f.name}
                                    </Link>
                                    <Badge variant={f.status === 'active' ? 'brand' : f.status === 'paused' ? 'outline' : 'ai'}>{status[f.status]}</Badge>
                                </div>
                                <p className="text-sm text-muted-foreground">{triggerLabel(f.trigger, t)}</p>
                                <dl className="mt-auto grid grid-cols-3 gap-2 border-t pt-3 text-center text-xs text-muted-foreground">
                                    <div>
                                        <dd className="text-lg font-semibold text-foreground tabular">{f.entries}</dd>
                                        <dt>{t('started')}</dt>
                                    </div>
                                    <div>
                                        <dd className="text-lg font-semibold text-foreground tabular">{f.completions}</dd>
                                        <dt>{t('finished')}</dt>
                                    </div>
                                    <div>
                                        <dd className="text-lg font-semibold text-foreground tabular">{f.handoffs}</dd>
                                        <dt>{t('to team')}</dt>
                                    </div>
                                </dl>
                                <p className="text-[11px] text-muted-foreground">
                                    {f.version > 0 ? t('v:v published :when', { v: f.version, when: relativeTime(f.published_at, locale) ?? '' }) : t('Not published yet')}
                                    {f.dirty && ` · ${t('unpublished changes')}`}
                                </p>
                            </li>
                        ))}
                    </ul>
                )}
            </PageBody>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="rounded-2xl sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>{t('New flow')}</DialogTitle>
                        <DialogDescription>{t('Pick a starting point. You can change everything later.')}</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submit} className="grid gap-4">
                        <div className="grid gap-2">
                            <Label htmlFor="flow-name">{t('Name')}</Label>
                            <Input id="flow-name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} required autoFocus />
                            <InputError message={form.errors.name} />
                        </div>
                        <div role="radiogroup" className="grid gap-2 sm:grid-cols-2">
                            {[{ key: '', name: t('Blank flow'), description: t('Start from an empty canvas.') }, ...templates].map((tp) => (
                                <button
                                    key={tp.key}
                                    type="button"
                                    role="radio"
                                    aria-checked={(form.data.template ?? '') === tp.key}
                                    onClick={() => form.setData((d) => ({ ...d, template: tp.key, name: d.name || (tp.key ? tp.name : '') }))}
                                    className={cn('rounded-xl border p-3 text-left text-sm', (form.data.template ?? '') === tp.key ? 'border-[color-mix(in_oklab,var(--ai-to)_55%,transparent)] bg-[color-mix(in_oklab,var(--ai-from)_10%,transparent)]' : 'hover:bg-accent/50')}
                                >
                                    <span className="block font-medium">{tp.name}</span>
                                    <span className="text-xs text-muted-foreground">{tp.description}</span>
                                </button>
                            ))}
                        </div>
                        <DialogFooter>
                            <Button type="submit" variant="ai" disabled={form.processing}>
                                {t('Create and open builder')}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}

Flows.layout = { breadcrumbs: [{ title: 'Chatbot flows', href: '/flows' }] };
