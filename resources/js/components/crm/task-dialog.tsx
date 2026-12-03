import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/hooks/use-trans';
import type { Member } from './types';

const tomorrow10 = () => {
    const d = new Date(Date.now() + 86400000);
    d.setHours(10, 0, 0, 0);
    const p = (n: number) => String(n).padStart(2, '0');

    return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}T10:00`;
};

/** New follow-up task with due date, reminder and assignee. Posts to `url` (deal, contact or /tasks). */
export function TaskDialog({ open, onClose, url, members, extra = {}, title }: { open: boolean; onClose: () => void; url: string; members: Member[]; extra?: Record<string, unknown>; title?: string }) {
    const { t } = useTrans();
    const form = useForm({ title: title ?? '', notes: '', due_at: tomorrow10(), remind_minutes: '0', user_id: '' });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((x) => ({ ...x, ...extra, user_id: x.user_id ? Number(x.user_id) : null, remind_minutes: Number(x.remind_minutes), due_at: x.due_at || null }) as unknown as typeof x);
        form.post(url, { preserveScroll: true, onSuccess: () => { form.reset(); onClose(); } });
    };

    return (
        <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="rounded-2xl sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{t('Add task')}</DialogTitle>
                    <DialogDescription>{t('You get a reminder in the app and as a push notification.')}</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4">
                    <div className="grid gap-2">
                        <Label htmlFor="task-title">{t('Task')}</Label>
                        <Input id="task-title" value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} placeholder={t('e.g. Share the quotation on WhatsApp')} required autoFocus />
                        <InputError message={form.errors.title} />
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="task-due">{t('Due')}</Label>
                            <Input id="task-due" type="datetime-local" value={form.data.due_at} onChange={(e) => form.setData('due_at', e.target.value)} />
                        </div>
                        <div className="grid gap-2">
                            <Label>{t('Remind me')}</Label>
                            <Select value={form.data.remind_minutes} onValueChange={(v) => form.setData('remind_minutes', v)}>
                                <SelectTrigger aria-label={t('Remind me')}>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="0">{t('At the due time')}</SelectItem>
                                    <SelectItem value="15">{t('15 minutes before')}</SelectItem>
                                    <SelectItem value="60">{t('1 hour before')}</SelectItem>
                                    <SelectItem value="1440">{t('1 day before')}</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                    <div className="grid gap-2">
                        <Label>{t('Assign to')}</Label>
                        <Select value={form.data.user_id || 'default'} onValueChange={(v) => form.setData('user_id', v === 'default' ? '' : v)}>
                            <SelectTrigger aria-label={t('Assign to')}>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="default">{t('Me / the deal owner')}</SelectItem>
                                {members.map((m) => (
                                    <SelectItem key={m.id} value={String(m.id)}>
                                        {m.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="task-notes">{t('Notes (optional)')}</Label>
                        <Textarea id="task-notes" rows={2} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} />
                    </div>
                    <DialogFooter>
                        <Button type="submit" variant="gradient" disabled={form.processing}>
                            {t('Add task')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
