import { Head, Link, router } from '@inertiajs/react';
import { AlarmClock, CalendarCheck, CalendarClock, CheckCircle2, ListTodo, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { TaskDialog } from '@/components/crm/task-dialog';
import type { Member, TaskCard } from '@/components/crm/types';
import { EmptyState } from '@/components/empty-state';
import { PageBody, PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTrans } from '@/hooks/use-trans';
import { formatPhone } from '@/lib/phone';
import { cn } from '@/lib/utils';

type Groups = { overdue: TaskCard[]; today: TaskCard[]; upcoming: TaskCard[]; done: TaskCard[] };

export default function Tasks({ groups, scope, userFilter, members, canSeeAll }: { groups: Groups; scope: 'mine' | 'all' | 'user'; userFilter: number | null; members: Member[]; canSeeAll: boolean }) {
    const { t, locale } = useTrans();
    const [adding, setAdding] = useState(false);
    const fmt = (iso: string) => new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { weekday: 'short', day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }).format(new Date(iso));
    const sections = [
        { key: 'overdue', title: t('Overdue'), icon: AlarmClock, tone: 'text-destructive-foreground' },
        { key: 'today', title: t('Today'), icon: CalendarCheck, tone: 'text-brand' },
        { key: 'upcoming', title: t('Upcoming'), icon: CalendarClock, tone: 'text-muted-foreground' },
        { key: 'done', title: t('Done (last 7 days)'), icon: CheckCircle2, tone: 'text-muted-foreground' },
    ] as const;
    const total = groups.overdue.length + groups.today.length + groups.upcoming.length;

    return (
        <>
            <Head title={t('My tasks')} />
            <PageBody>
                <PageHeader
                    icon={ListTodo}
                    tone="sky"
                    title={scope === 'mine' ? t('My tasks') : t('Team tasks')}
                    description={t('Follow-ups for contacts and deals. Reminders arrive in the bell menu and as push notifications.')}
                    stats={[{ label: t('Overdue'), value: groups.overdue.length }, { label: t('Today'), value: groups.today.length }, { label: t('Upcoming'), value: groups.upcoming.length }]}
                    actions={<Button variant="gradient" onClick={() => setAdding(true)}><Plus />{t('Add task')}</Button>}
                />
                {canSeeAll && (
                    <Select value={scope === 'user' ? String(userFilter) : scope} onValueChange={(v) => router.get('/tasks', v === 'mine' ? {} : v === 'all' ? { who: 'all' } : { user: v }, { preserveState: true })}>
                        <SelectTrigger className="h-9 w-56" aria-label={t('Whose tasks')}>
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="mine">{t('My tasks')}</SelectItem>
                            <SelectItem value="all">{t('Everyone')}</SelectItem>
                            {members.map((m) => <SelectItem key={m.id} value={String(m.id)}>{m.name}</SelectItem>)}
                        </SelectContent>
                    </Select>
                )}
                {total === 0 && groups.done.length === 0 ? (
                    <EmptyState icon={ListTodo} title={t('No tasks')} description={t('Add follow-ups from a contact, a deal, a chat or here.')} />
                ) : (
                    sections.map((s) =>
                        groups[s.key].length === 0 ? null : (
                            <section key={s.key} className="grid gap-2">
                                <h2 className={cn('flex items-center gap-2 text-sm font-semibold', s.tone)}>
                                    <s.icon className="size-4" />
                                    {s.title} <span className="text-muted-foreground">({groups[s.key].length})</span>
                                </h2>
                                <ul className="grid gap-2">
                                    {groups[s.key].map((x) => (
                                        <li key={x.id} className="flex items-start gap-3 rounded-xl border bg-card/80 p-3 text-sm shadow-soft">
                                            <Checkbox checked={x.done} onCheckedChange={(c) => router.patch(`/tasks/${x.id}`, { done: !!c }, { preserveScroll: true })} aria-label={t('Done')} className="mt-0.5" />
                                            <div className="min-w-0 flex-1">
                                                <p className={cn('font-medium break-words', x.done && 'text-muted-foreground line-through')}>{x.title}</p>
                                                {x.notes && <p className="text-xs whitespace-pre-wrap text-muted-foreground">{x.notes}</p>}
                                                <p className="mt-0.5 flex flex-wrap gap-x-3 text-xs text-muted-foreground">
                                                    <span className={cn(x.overdue && 'font-medium text-destructive-foreground')}>{x.due_at ? fmt(x.due_at) : t('No due date')}</span>
                                                    {x.contact && <Link href={`/contacts/${x.contact.id}`} className="hover:underline">{x.contact.name || formatPhone(x.contact.phone)}</Link>}
                                                    {x.deal && <Link href={`/deals/${x.deal.id}`} className="hover:underline">{x.deal.title}</Link>}
                                                    {scope !== 'mine' && <span>{x.assignee?.name ?? t('Unassigned')}</span>}
                                                </p>
                                            </div>
                                            <Button size="icon" variant="ghost" className="size-7" onClick={() => router.delete(`/tasks/${x.id}`, { preserveScroll: true })} aria-label={t('Delete task')}><Trash2 className="size-3.5" /></Button>
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        ),
                    )
                )}
            </PageBody>
            {adding && <TaskDialog open onClose={() => setAdding(false)} url="/tasks" members={members} />}
        </>
    );
}

Tasks.layout = { breadcrumbs: [{ title: 'My tasks', href: '/tasks' }] };
