import { Head, Link, useForm } from '@inertiajs/react';
import { LifeBuoy, Paperclip, Plus } from 'lucide-react';
import type { FormEvent } from 'react';
import { useRef, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { relativeTime } from '@/components/numbers/number-card';
import { PageBody, PageHeader } from '@/components/page-header';
import { PRIORITY_VARIANT, STATUS_LABEL, STATUS_VARIANT } from '@/components/support/ticket-parts';
import type { Ticket } from '@/components/support/ticket-parts';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/hooks/use-trans';

const CATEGORY: Record<string, string> = { billing: 'Billing & payments', numbers: 'WhatsApp numbers', sending: 'Sending & campaigns', technical: 'Something is not working', account: 'Account & team', other: 'Something else' };
const PRIORITY: Record<string, string> = { low: 'Low', normal: 'Normal', high: 'High', urgent: 'Urgent (sending is down)' };

function NewTicket({ open, onOpenChange, categories, priorities, handledBy }: { open: boolean; onOpenChange: (o: boolean) => void; categories: string[]; priorities: string[]; handledBy: string | null }) {
    const { t } = useTrans();
    const fileRef = useRef<HTMLInputElement>(null);
    const form = useForm<{ subject: string; category: string; priority: string; body: string; files: File[] }>({ subject: '', category: 'technical', priority: 'normal', body: '', files: [] });
    const err = form.errors as Record<string, string | undefined>;

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="rounded-2xl sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{t('Contact support')}</DialogTitle>
                    <DialogDescription>{handledBy ? t(':name support will reply here and by email.', { name: handledBy }) : t('We reply here and by email. Urgent tickets get an answer within 2 hours.')}</DialogDescription>
                </DialogHeader>
                <form className="grid gap-3" onSubmit={(e: FormEvent) => { e.preventDefault(); form.post('/support', { forceFormData: true, onSuccess: () => { form.reset(); onOpenChange(false); } }); }}>
                    <div className="grid gap-1.5"><Label htmlFor="tk-subject">{t('Subject')}</Label><Input id="tk-subject" value={form.data.subject} onChange={(e) => form.setData('subject', e.target.value)} maxLength={160} required /><InputError message={err.subject} /></div>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="grid gap-1.5"><Label>{t('About')}</Label><Select value={form.data.category} onValueChange={(v) => form.setData('category', v)}><SelectTrigger><SelectValue /></SelectTrigger><SelectContent>{categories.map((c) => <SelectItem key={c} value={c}>{t(CATEGORY[c] ?? c)}</SelectItem>)}</SelectContent></Select></div>
                        <div className="grid gap-1.5"><Label>{t('Priority')}</Label><Select value={form.data.priority} onValueChange={(v) => form.setData('priority', v)}><SelectTrigger><SelectValue /></SelectTrigger><SelectContent>{priorities.map((p) => <SelectItem key={p} value={p}>{t(PRIORITY[p] ?? p)}</SelectItem>)}</SelectContent></Select></div>
                    </div>
                    <div className="grid gap-1.5"><Label htmlFor="tk-body">{t('What happened?')}</Label><Textarea id="tk-body" rows={5} value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} placeholder={t('Steps, what you expected, and any error message.')} required /><InputError message={err.body} /></div>
                    <div className="flex flex-wrap items-center gap-2">
                        <input ref={fileRef} type="file" multiple hidden onChange={(e) => form.setData('files', [...form.data.files, ...Array.from(e.target.files ?? [])].slice(0, 5))} accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.txt,.csv,.doc,.docx,.xls,.xlsx,.zip" />
                        <Button type="button" size="sm" variant="outline" onClick={() => fileRef.current?.click()}><Paperclip className="size-3.5" />{t('Attach screenshots or files')}</Button>
                        {form.data.files.map((f) => <span key={f.name} className="text-xs text-muted-foreground">{f.name}</span>)}
                    </div>
                    <InputError message={Object.entries(err).find(([k]) => k.startsWith('files'))?.[1]} />
                    <DialogFooter><Button type="submit" variant="gradient" disabled={form.processing} data-test="ticket-submit">{t('Send to support')}</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function Support({ tickets, categories, priorities, handledBy }: { tickets: Ticket[]; categories: string[]; priorities: string[]; handledBy: string | null }) {
    const { t, locale } = useTrans();
    const [open, setOpen] = useState(() => typeof window !== 'undefined' && new URLSearchParams(window.location.search).has('new'));

    return (
        <>
            <Head title={t('Contact support')} />
            <PageBody>
                <PageHeader icon={LifeBuoy} tone="emerald" title={t('Contact support')} description={t('Open a ticket and follow the conversation. Replies also arrive by email and in the bell.')}
                    actions={<><Button variant="outline" asChild><Link href="/help">{t('Help centre')}</Link></Button><Button variant="gradient" onClick={() => setOpen(true)} data-test="new-ticket"><Plus />{t('New ticket')}</Button></>} />
                {tickets.length === 0 ? (
                    <EmptyState icon={LifeBuoy} title={t('No tickets yet')} description={t('Stuck? Check the help centre or open a ticket and we will help.')} />
                ) : (
                    <ul className="grid gap-2" data-test="ticket-list">
                        {tickets.map((x) => (
                            <li key={x.id}>
                                <Link href={`/support/${x.id}`} className="flex flex-wrap items-center gap-3 rounded-2xl border bg-card/80 p-4 shadow-soft hover:bg-accent/50">
                                    <span className="grid min-w-0 flex-1 gap-0.5">
                                        <span className="truncate font-medium">{x.subject}</span>
                                        <span className="text-xs text-muted-foreground">{x.ref} · {t(CATEGORY[x.category] ?? x.category)} · {x.user?.name} · {t('updated :when', { when: relativeTime(x.updated_at, locale) ?? '' })}</span>
                                    </span>
                                    <Badge variant={PRIORITY_VARIANT[x.priority]}>{t(x.priority)}</Badge>
                                    <Badge variant={STATUS_VARIANT[x.status]}>{x.status === 'pending' ? t('Waiting for you') : x.status === 'open' ? t('With support') : t(STATUS_LABEL[x.status] ?? x.status)}</Badge>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </PageBody>
            <NewTicket open={open} onOpenChange={setOpen} categories={categories} priorities={priorities} handledBy={handledBy} />
        </>
    );
}

Support.layout = { breadcrumbs: [{ title: 'Contact support', href: '/support' }] };
