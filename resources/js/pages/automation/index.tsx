import { Head, Link, router } from '@inertiajs/react';
import { Bot, CalendarClock, Cake, GitBranch, KeyRound, MessageCircleReply, Pause, Play, Plus, Sparkles, Trash2, Wand2 } from 'lucide-react';
import { useState } from 'react';
import { GreetingForm, NumberReplies, ScheduleDialog } from '@/components/automation/forms';
import { RecipesGallery } from '@/components/automation/recipes';
import type { RuleDraft } from '@/components/automation/rule-builder';
import { RuleBuilder } from '@/components/automation/rule-builder';
import { RuleList } from '@/components/automation/rule-list';
import type { AutomationProps, Rule } from '@/components/automation/shared';
import { numberLabel, SelectBox } from '@/components/automation/shared';
import { TestBox } from '@/components/automation/test-box';
import { EmptyState } from '@/components/empty-state';
import { relativeTime } from '@/components/numbers/number-card';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Switch } from '@/components/ui/switch';
import { useTrans } from '@/hooks/use-trans';

export default function AutomationPage(p: AutomationProps) {
    const { t, locale } = useTrans();
    const [editing, setEditing] = useState<{ rule: Rule | null; draft?: RuleDraft | null } | null>(null);
    const [scheduling, setScheduling] = useState(false);
    const [numberId, setNumberId] = useState(p.numbers[0]?.id ?? 0);
    const tabs = [
        { id: 'keywords', label: t('Keyword replies'), icon: KeyRound, count: p.rules.length },
        { id: 'welcome', label: t('Welcome & away'), icon: MessageCircleReply },
        { id: 'schedules', label: t('Schedules'), icon: CalendarClock, count: p.scheduled.length + p.greetings.length },
        { id: 'flows', label: t('Flows'), icon: GitBranch, count: p.flows.length },
        { id: 'recipes', label: t('Recipes'), icon: Wand2 },
    ];
    const recLabel: Record<string, string> = { once: t('Once'), daily: t('Every day'), weekly: t('Every week'), monthly: t('Every month') };
    const number = p.numbers.find((n) => n.id === numberId);
    const active = p.rules.filter((r) => r.is_active).length;
    const fired = p.rules.reduce((s, r) => s + r.fired_7d, 0);
    const flowTrigger: Record<string, string> = { keyword: t('Keywords'), first_message: t('New contact'), any_message: t('Any message'), button_reply: t('Button reply'), campaign_reply: t('Campaign reply'), webhook: t('Webhook') };

    return (
        <>
            <Head title={t('Automation')} />
            <PageBody>
                <PageHeader
                    icon={Bot}
                    tone="violet"
                    title={t('Automation')}
                    description={t('Answer common questions instantly, greet new customers, cover your off-hours and send messages on a schedule.')}
                    stats={[
                        { label: t('Rules on'), value: `${active}/${p.rules.length}` },
                        { label: t('Fired in 7 days'), value: fired.toLocaleString() },
                        { label: t('Active schedules'), value: p.scheduled.filter((s) => s.status === 'active').length },
                    ]}
                    actions={
                        p.canManage && (
                            <>
                                <Button variant="outline" asChild>
                                    <Link href="/automation/recipes">
                                        <Wand2 />
                                        {t('Recipes')}
                                    </Link>
                                </Button>
                                <Button variant="gradient" onClick={() => setEditing({ rule: null })}>
                                    <Plus />
                                    {t('New rule')}
                                </Button>
                            </>
                        )
                    }
                />
                <nav role="tablist" aria-label={t('Automation')} className="-mx-1 flex gap-1 overflow-x-auto px-1">
                    {tabs.map((tab) => (
                        <Link key={tab.id} href={`/automation/${tab.id}`} role="tab" aria-selected={p.tab === tab.id} preserveScroll data-tone="ai" className="nav-item nav-tab inline-flex h-9 shrink-0 items-center gap-2 rounded-xl px-3 text-sm text-muted-foreground">
                            <tab.icon className="size-4" />
                            {tab.label}
                            {!!tab.count && <span className="rounded-full bg-muted px-1.5 text-[11px] tabular">{tab.count}</span>}
                        </Link>
                    ))}
                </nav>

                {p.tab === 'keywords' && (
                    <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_340px]">
                        <section className="grid content-start gap-3">
                            <p className="text-sm text-muted-foreground">{t('Rules run from the top when a message arrives. STOP / START are always handled first, and chatbot flows answer before rules.')}</p>
                            {p.rules.length === 0 ? (
                                <EmptyState
                                    icon={KeyRound}
                                    title={t('No rules yet')}
                                    description={t('Start from a recipe, e.g. reply with your price list when someone asks “price”.')}
                                    action={
                                        p.canManage && (
                                            <div className="flex flex-wrap justify-center gap-2">
                                                <Button variant="gradient" asChild>
                                                    <Link href="/automation/recipes">
                                                        <Wand2 />
                                                        {t('Browse recipes')}
                                                    </Link>
                                                </Button>
                                                <Button variant="outline" onClick={() => setEditing({ rule: null })}>
                                                    <Plus />
                                                    {t('Start from scratch')}
                                                </Button>
                                            </div>
                                        )
                                    }
                                />
                            ) : (
                                <RuleList p={p} onEdit={(r) => setEditing({ rule: r })} />
                            )}
                        </section>
                        <TestBox p={p} />
                    </div>
                )}

                {p.tab === 'welcome' &&
                    (p.numbers.length === 0 ? (
                        <EmptyState
                            icon={MessageCircleReply}
                            title={t('Connect a number first')}
                            description={t('Welcome and away messages are set per WhatsApp number.')}
                            action={
                                <Button variant="gradient" asChild>
                                    <Link href="/numbers">{t('Numbers')}</Link>
                                </Button>
                            }
                        />
                    ) : (
                        <div className="grid gap-4">
                            <p className="text-sm text-muted-foreground">{t('Per number: greet first-time contacts, cover closed hours and holidays, and reply to missed calls. Keyword rules run before these.')}</p>
                            {p.numbers.length > 1 && (
                                <div className="w-72">
                                    <SelectBox label={t('Number')} value={String(numberId)} onChange={(v) => setNumberId(Number(v))} options={p.numbers.map((n) => ({ value: String(n.id), label: numberLabel(n) }))} />
                                </div>
                            )}
                            {number && <NumberReplies key={number.id} n={number} p={p} />}
                        </div>
                    ))}

                {p.tab === 'schedules' && (
                    <div className="grid gap-6">
                        <section className="grid gap-3">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <h2 className="font-semibold">{t('Scheduled & recurring messages')}</h2>
                                    <p className="text-sm text-muted-foreground">{t('One-off or repeating messages to a segment or specific numbers.')}</p>
                                </div>
                                {p.canManage && (
                                    <Button variant="gradient" onClick={() => setScheduling(true)}>
                                        <Plus />
                                        {t('New schedule')}
                                    </Button>
                                )}
                            </div>
                            {p.scheduled.length === 0 ? (
                                <EmptyState icon={CalendarClock} title={t('Nothing scheduled')} description={t('Example: every Monday at 10:00, send this week\'s offers to the "Regulars" segment.')} />
                            ) : (
                                <ul className="grid gap-2">
                                    {p.scheduled.map((s) => (
                                        <li key={s.id} className="flex flex-wrap items-center gap-3 rounded-2xl border bg-card/80 p-4 shadow-soft">
                                            <div className="min-w-0 flex-1">
                                                <p className="flex items-center gap-2 font-medium">
                                                    {s.name}
                                                    <Badge variant={s.status === 'active' ? 'brand' : 'outline'}>{s.status === 'active' ? t('Active') : s.status === 'paused' ? t('Paused') : t('Done')}</Badge>
                                                </p>
                                                <p className="text-sm text-muted-foreground">
                                                    {recLabel[s.recurrence]} · {s.time} ({s.timezone}) · {t(':n runs', { n: s.runs })}
                                                </p>
                                                {s.next_run_at && s.status === 'active' && <p className="text-xs text-muted-foreground">{t('Next: :when', { when: relativeTime(s.next_run_at, locale) ?? '' })}</p>}
                                            </div>
                                            {p.canManage && (
                                                <div className="flex gap-1">
                                                    {s.status !== 'done' && (
                                                        <Button variant="ghost" size="icon" className="size-8" onClick={() => router.post(`/automation/scheduled/${s.id}/toggle`, {}, { preserveScroll: true })} aria-label={s.status === 'active' ? t('Pause') : t('Resume')}>
                                                            {s.status === 'active' ? <Pause className="size-4" /> : <Play className="size-4" />}
                                                        </Button>
                                                    )}
                                                    <Button variant="ghost" size="icon" className="size-8" onClick={() => confirm(t('Delete ":name"?', { name: s.name })) && router.delete(`/automation/scheduled/${s.id}`, { preserveScroll: true })} aria-label={t('Delete :name', { name: s.name })}>
                                                        <Trash2 className="size-4" />
                                                    </Button>
                                                </div>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>

                        <section id="birthday" className="grid scroll-mt-20 gap-3">
                            <div>
                                <h2 className="flex items-center gap-2 font-semibold">
                                    <Cake className="size-4 text-[var(--tile-rose)]" />
                                    {t('Birthdays & anniversaries')}
                                </h2>
                                <p className="text-sm text-muted-foreground">{t('A yearly message on the date saved in a contact field.')}</p>
                            </div>
                            {p.greetings.length > 0 && (
                                <ul className="grid gap-2">
                                    {p.greetings.map((g) => (
                                        <li key={g.id} className="flex items-center gap-3 rounded-2xl border bg-card/80 p-4 shadow-soft">
                                            <Cake className="size-5 text-[var(--tile-rose)]" />
                                            <div className="min-w-0 flex-1">
                                                <p className="font-medium">{g.name}</p>
                                                <p className="text-sm text-muted-foreground">
                                                    {t('Field :field at :time', { field: p.dateFields.find((f) => f.key === g.field_key)?.label ?? g.field_key, time: g.time })} · {t(':n sent so far', { n: g.sent_total })}
                                                </p>
                                            </div>
                                            {p.canManage && (
                                                <>
                                                    <Switch checked={g.is_active} onCheckedChange={(v) => router.put(`/automation/greetings/${g.id}`, { ...g, is_active: v } as unknown as Record<string, string>, { preserveScroll: true })} aria-label={t('Active')} />
                                                    <Button variant="ghost" size="icon" className="size-8" onClick={() => confirm(t('Delete ":name"?', { name: g.name })) && router.delete(`/automation/greetings/${g.id}`, { preserveScroll: true })} aria-label={t('Delete :name', { name: g.name })}>
                                                        <Trash2 className="size-4" />
                                                    </Button>
                                                </>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}
                            {p.canManage && <GreetingForm p={p} />}
                        </section>
                    </div>
                )}

                {p.tab === 'flows' && (
                    <section className="grid gap-3">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <p className="max-w-2xl text-sm text-muted-foreground">{t('Chatbot flows hold a whole conversation: menus, questions, conditions and hand-off. A rule can start one with “Start a chatbot flow”.')}</p>
                            <Button variant="gradient" asChild>
                                <Link href="/flows">
                                    <GitBranch />
                                    {t('Open flow builder')}
                                </Link>
                            </Button>
                        </div>
                        {p.flows.length === 0 ? (
                            <EmptyState
                                icon={GitBranch}
                                title={t('No flows yet')}
                                description={t('Start from a template: lead capture, FAQ bot, appointment booking or order status.')}
                                action={
                                    <Button variant="outline" asChild>
                                        <Link href="/flows">{t('Browse flow templates')}</Link>
                                    </Button>
                                }
                            />
                        ) : (
                            <ul className="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                                {p.flows.map((f) => (
                                    <li key={f.id}>
                                        <Link href={`/flows/${f.id}`} className="flex h-full flex-col gap-1.5 rounded-2xl border bg-card/80 p-4 shadow-soft transition-shadow hover:shadow-md">
                                            <span className="flex items-center gap-2 font-medium">
                                                <GitBranch className="size-4 shrink-0 text-brand" />
                                                <span className="truncate">{f.name}</span>
                                                <Badge variant={f.status === 'active' ? 'brand' : 'outline'} className="ml-auto">
                                                    {f.status === 'active' ? t('Live') : t('Draft')}
                                                </Badge>
                                            </span>
                                            <span className="text-xs text-muted-foreground">
                                                {t('Starts on: :what', { what: flowTrigger[f.trigger?.type ?? ''] ?? '—' })}
                                                {f.trigger?.type === 'keyword' && f.trigger?.keywords?.length ? ` (${(f.trigger.keywords as string[]).join(', ')})` : ''} · {t(':n entries', { n: f.entries })}
                                            </span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                )}

                {p.tab === 'recipes' && (
                    <section className="grid gap-3">
                        <p className="flex items-center gap-2 text-sm text-muted-foreground">
                            <Sparkles className="size-4 text-ai" />
                            {t('Pick a recipe: the rule builder opens already filled in. Change anything, then save.')}
                        </p>
                        <RecipesGallery p={p} onUse={(draft) => setEditing({ rule: null, draft })} />
                    </section>
                )}
            </PageBody>
            {editing && (
                <RuleBuilder
                    key={editing.rule?.id ?? `new-${editing.draft?.name ?? ''}`}
                    rule={editing.rule}
                    draft={editing.draft}
                    open
                    onOpenChange={(o) => !o && setEditing(null)}
                    p={p}
                    onSaved={() => p.tab !== 'keywords' && router.visit('/automation/keywords')}
                />
            )}
            <ScheduleDialog open={scheduling} onOpenChange={setScheduling} p={p} />
        </>
    );
}

AutomationPage.layout = { breadcrumbs: [{ title: 'Automation', href: '/automation' }] };
