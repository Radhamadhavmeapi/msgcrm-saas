import { Head, router, useForm } from '@inertiajs/react';
import { Bell, Megaphone, Pencil, Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { useAsk } from '@/components/admin/confirm-dialog';
import { useTrans } from '@/hooks/use-trans';

type Item = { id: number; title: string; body: string | null; level: 'info' | 'success' | 'warning'; plan_ids: number[] | null; show_banner: boolean; is_active: boolean; starts_at: string | null; ends_at: string | null; notified_at: string | null; live: boolean };
type Plan = { id: number; name: string };

function Editor({ item, plans, onClose }: { item: Item | null; plans: Plan[]; onClose: () => void }) {
    const { t } = useTrans();
    const form = useForm({
        title: item?.title ?? '',
        body: item?.body ?? '',
        level: item?.level ?? 'info',
        plan_ids: item?.plan_ids ?? ([] as number[]),
        show_banner: item?.show_banner ?? true,
        is_active: item?.is_active ?? true,
        starts_at: item?.starts_at ?? '',
        ends_at: item?.ends_at ?? '',
        notify: false,
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, plan_ids: d.plan_ids.length ? d.plan_ids : null, starts_at: d.starts_at || null, ends_at: d.ends_at || null }));
        const opts = { preserveScroll: true, onSuccess: onClose };
        item ? form.patch(`/admin/announcements/${item.id}`, opts) : form.post('/admin/announcements', opts);
    };

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="rounded-2xl sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{item ? t('Edit announcement') : t('New announcement')}</DialogTitle>
                    <DialogDescription>{t('Shown as a banner in the app; can also be sent as a notification.')}</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4">
                    <div className="grid gap-2">
                        <Label htmlFor="a-title">{t('Title')}</Label>
                        <Input id="a-title" value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} required />
                        <InputError message={form.errors.title} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="a-body">{t('Message')}</Label>
                        <Textarea id="a-body" rows={3} value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} />
                    </div>
                    <div className="grid gap-4 sm:grid-cols-3">
                        <div className="grid gap-2">
                            <Label>{t('Type')}</Label>
                            <Select value={form.data.level} onValueChange={(v) => form.setData('level', v as Item['level'])}>
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="info">{t('Info')}</SelectItem>
                                    <SelectItem value="success">{t('Good news')}</SelectItem>
                                    <SelectItem value="warning">{t('Warning')}</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="a-start">{t('Starts')}</Label>
                            <Input id="a-start" type="datetime-local" value={form.data.starts_at} onChange={(e) => form.setData('starts_at', e.target.value)} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="a-end">{t('Ends')}</Label>
                            <Input id="a-end" type="datetime-local" value={form.data.ends_at} onChange={(e) => form.setData('ends_at', e.target.value)} />
                            <InputError message={form.errors.ends_at} />
                        </div>
                    </div>
                    <div className="grid gap-2">
                        <Label>{t('Audience')}</Label>
                        <div className="flex flex-wrap gap-3 rounded-xl border p-3 text-sm">
                            <span className="text-muted-foreground">{form.data.plan_ids.length === 0 ? t('Everyone') : t('Only these plans:')}</span>
                            {plans.map((p) => (
                                <label key={p.id} className="flex items-center gap-1.5">
                                    <Checkbox
                                        checked={form.data.plan_ids.includes(p.id)}
                                        onCheckedChange={(v) => form.setData('plan_ids', v ? [...form.data.plan_ids, p.id] : form.data.plan_ids.filter((x) => x !== p.id))}
                                    />
                                    {p.name}
                                </label>
                            ))}
                        </div>
                    </div>
                    <div className="flex flex-wrap gap-5 text-sm">
                        <label className="flex items-center gap-2">
                            <Checkbox checked={form.data.show_banner} onCheckedChange={(v) => form.setData('show_banner', v === true)} />
                            {t('Show banner')}
                        </label>
                        <label className="flex items-center gap-2">
                            <Checkbox checked={form.data.is_active} onCheckedChange={(v) => form.setData('is_active', v === true)} />
                            {t('Active')}
                        </label>
                        {!item?.notified_at && (
                            <label className="flex items-center gap-2">
                                <Checkbox checked={form.data.notify} onCheckedChange={(v) => form.setData('notify', v === true)} />
                                {t('Also send as notification')}
                            </label>
                        )}
                    </div>
                    <DialogFooter>
                        <Button type="submit" variant="gradient" disabled={form.processing}>
                            {form.processing && <Spinner />}
                            {t('Save')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function Announcements({ announcements, plans }: { announcements: Item[]; plans: Plan[] }) {
    const ask = useAsk();
    const { t } = useTrans();
    const [editing, setEditing] = useState<Item | 'new' | null>(null);
    const planName = (ids: number[] | null) => (ids?.length ? ids.map((id) => plans.find((p) => p.id === id)?.name ?? `#${id}`).join(', ') : t('Everyone'));

    return (
        <>
            <Head title={t('Announcements')} />
            <PageBody>
                <PageHeader icon={Megaphone} tone="rose"
                    title={t('Announcements')}
                    description={t('Banners and notifications for all customers or selected plans.')}
                    actions={
                        <Button variant="gradient" onClick={() => setEditing('new')}>
                            <Plus />
                            {t('New announcement')}
                        </Button>
                    }
                />
                {announcements.length === 0 ? (
                    <EmptyState illustration="campaigns" title={t('No announcements yet')} />
                ) : (
                    <div className="grid gap-3">
                        {announcements.map((a) => (
                            <div key={a.id} className="flex flex-wrap items-start gap-3 rounded-2xl border bg-card/80 p-4 shadow-soft">
                                <div className="flex size-9 items-center justify-center rounded-xl bg-[color-mix(in_oklab,var(--primary)_12%,transparent)] text-brand">
                                    <Megaphone className="size-4" />
                                </div>
                                <div className="grid min-w-0 flex-1 gap-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="font-medium">{a.title}</span>
                                        {a.live ? <Badge variant="success">{t('Live')}</Badge> : <Badge variant="muted">{a.is_active ? t('Scheduled') : t('Off')}</Badge>}
                                        {a.notified_at && (
                                            <Badge variant="brand" className="gap-1">
                                                <Bell className="size-3" />
                                                {t('Notified')}
                                            </Badge>
                                        )}
                                    </div>
                                    {a.body && <p className="text-sm text-muted-foreground">{a.body}</p>}
                                    <p className="text-xs text-muted-foreground">{planName(a.plan_ids)}</p>
                                </div>
                                <div className="flex gap-1">
                                    <Button size="icon" variant="ghost" className="size-8" aria-label={t('Edit')} onClick={() => setEditing(a)}>
                                        <Pencil className="size-4" />
                                    </Button>
                                    <Button size="icon" variant="ghost" className="size-8 text-destructive-foreground" aria-label={t('Delete')} onClick={() => ask(t('Delete :name?', { name: a.title }), () => router.delete(`/admin/announcements/${a.id}`, { preserveScroll: true }))}>
                                        <Trash2 className="size-4" />
                                    </Button>
                                </div>
                            </div>
                        ))}
                    </div>
                )}
            </PageBody>
            {editing && <Editor key={editing === 'new' ? 'new' : editing.id} item={editing === 'new' ? null : editing} plans={plans} onClose={() => setEditing(null)} />}
        </>
    );
}

Announcements.layout = { breadcrumbs: [{ title: 'Announcements', href: '/admin/announcements' }] };
