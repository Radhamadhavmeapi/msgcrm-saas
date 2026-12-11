import { NumbersDownBanner, type DownNumber } from '@/components/numbers/numbers-down-banner';
import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    BrainCircuit,
    CheckCircle2,
    Circle,
    Eye,
    MessageSquareReply,
    Send,
    ShieldCheck,
    Smartphone,
    Sparkles,
} from 'lucide-react';
import { Area, AreaChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { EmptyState } from '@/components/empty-state';
import { GetAppCard, type GetApp } from '@/components/get-app-card';
import { PageBody, PageHeader } from '@/components/page-header';
import { StatCard } from '@/components/stat-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { LiveDot } from '@/components/ui/live-dot';
import type { LiveStatus } from '@/components/ui/live-dot';
import { Stagger, StaggerItem } from '@/components/ui/motion';
import { ProgressRing } from '@/components/ui/progress-ring';
import { ProductTour } from '@/components/product-tour';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

type Kpi = { value: number | null; change: number | null; trend: number[] };
type Point = { date: string; sent: number; delivered: number; read: number; replies: number };

type Props = {
    kpis: { sent: Kpi; delivered_rate: Kpi; read_rate: Kpi; replies: Kpi; active_numbers: Kpi };
    series: Point[];
    numbers: { id: number; name: string | null; phone: string | null; status: LiveStatus; last_seen: string | null }[];
    campaigns: { id: number; name: string; status: string; sent: number; delivered_rate: number | null }[];
    checklist: { key: keyof typeof checklistText; done: boolean; href: string }[];
    tourDone: boolean;
};

const checklistText = {
    connect_number: { title: 'Connect a WhatsApp number', description: 'Scan a QR code or enter a pairing code.' },
    import_contacts: { title: 'Import your contacts', description: 'Upload a CSV or Excel file.' },
    create_template: { title: 'Create a message template', description: 'Text, media, poll or location — reuse it anywhere.' },
    first_campaign: { title: 'Send your first campaign', description: 'Pick a template, an audience and go.' },
    auto_reply: { title: 'Set up an auto-reply', description: 'Welcome message, away message or keyword replies.' },
    invite_team: { title: 'Invite your team', description: 'Share Live Chat with agents.' },
} as const;

function Card({ className, children }: { className?: string; children: React.ReactNode }) {
    return <section className={cn('rounded-2xl border bg-card/80 p-5 shadow-soft backdrop-blur-sm', className)}>{children}</section>;
}

function CardTitle({ children, action }: { children: React.ReactNode; action?: React.ReactNode }) {
    return (
        <div className="mb-4 flex items-center justify-between gap-2">
            <h2 className="text-sm font-semibold">{children}</h2>
            {action}
        </div>
    );
}

function greeting(t: (k: string) => string): string {
    const h = new Date().getHours();

    return h < 12 ? t('Good morning') : h < 17 ? t('Good afternoon') : t('Good evening');
}

export default function Dashboard({ kpis, series, numbers, campaigns, checklist, tourDone, downNumbers, getApp = null }: Props & { downNumbers?: DownNumber[]; getApp?: GetApp }) {
    const { t, locale } = useTrans();
    const { auth, workspace } = usePage().props;
    const nf = new Intl.NumberFormat(locale === 'hi' ? 'hi-IN' : 'en-IN');
    const fmtNum = (n: number) => nf.format(Math.round(n));
    const fmtPct = (n: number) => n.toFixed(1);
    const day = (d: string) => new Intl.DateTimeFormat(locale === 'hi' ? 'hi-IN' : 'en-IN', { day: 'numeric', month: 'short' }).format(new Date(d));
    const done = checklist.filter((c) => c.done).length;
    const hasTraffic = series.some((p) => p.sent > 0 || p.replies > 0);

    return (
        <>
            <Head title={t('Dashboard')} />
            {!tourDone && <ProductTour />}
            <PageBody>
                <NumbersDownBanner numbers={downNumbers} />
                <PageHeader
                    eyebrow={workspace?.name}
                    title={
                        <>
                            {greeting(t)}, <span className="text-gradient">{auth.user.name.split(' ')[0]}</span>
                        </>
                    }
                    description={t("Here's what's happening in your workspace.")}
                    actions={
                        <>
                            <Button asChild variant="outline">
                                <Link href="/campaigns">{t('New campaign')}</Link>
                            </Button>
                            <Button asChild variant="gradient">
                                <Link href="/numbers?connect=1">
                                    <Smartphone />
                                    {t('Connect number')}
                                </Link>
                            </Button>
                        </>
                    }
                />

                <Stagger className="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-3 xl:grid-cols-5">
                    <StaggerItem>
                        <StatCard label={t('Messages sent')} value={kpis.sent.value} format={fmtNum} change={kpis.sent.change} trend={kpis.sent.trend} icon={Send} />
                    </StaggerItem>
                    <StaggerItem>
                        <StatCard label={t('Delivered')} value={kpis.delivered_rate.value} format={fmtPct} suffix="%" change={kpis.delivered_rate.change} trend={kpis.delivered_rate.trend} icon={CheckCircle2} />
                    </StaggerItem>
                    <StaggerItem>
                        <StatCard label={t('Read')} value={kpis.read_rate.value} format={fmtPct} suffix="%" change={kpis.read_rate.change} trend={kpis.read_rate.trend} icon={Eye} />
                    </StaggerItem>
                    <StaggerItem>
                        <StatCard label={t('Replies')} value={kpis.replies.value} format={fmtNum} change={kpis.replies.change} trend={kpis.replies.trend} icon={MessageSquareReply} tone="ai" />
                    </StaggerItem>
                    <StaggerItem className="col-span-2 lg:col-span-1">
                        <StatCard
                            label={t('Active numbers')}
                            value={kpis.active_numbers.value}
                            format={fmtNum}
                            sub={workspace ? t('of :limit on your plan', { limit: workspace.plan.max_numbers ?? '∞' }) : undefined}
                            trend={kpis.active_numbers.trend}
                            icon={Smartphone}
                        />
                    </StaggerItem>
                </Stagger>

                <GetAppCard app={getApp} />

                <div className="grid gap-4 lg:grid-cols-3">
                    <Card className="lg:col-span-2">
                        <CardTitle
                            action={
                                <div className="flex items-center gap-3 text-xs text-muted-foreground">
                                    <span className="flex items-center gap-1.5">
                                        <span className="size-2 rounded-full bg-chart-1" />
                                        {t('Sent')}
                                    </span>
                                    <span className="flex items-center gap-1.5">
                                        <span className="size-2 rounded-full bg-chart-2" />
                                        {t('Replies')}
                                    </span>
                                </div>
                            }
                        >
                            {t('Messages, last 14 days')}
                        </CardTitle>
                        <div className="relative h-64">
                            <ResponsiveContainer width="100%" height="100%">
                                <AreaChart data={series} margin={{ left: -18, right: 6, top: 6 }}>
                                    <defs>
                                        <linearGradient id="dash-sent" x1="0" x2="0" y1="0" y2="1">
                                            <stop offset="0%" stopColor="var(--chart-1)" stopOpacity={0.35} />
                                            <stop offset="100%" stopColor="var(--chart-1)" stopOpacity={0} />
                                        </linearGradient>
                                        <linearGradient id="dash-replies" x1="0" x2="0" y1="0" y2="1">
                                            <stop offset="0%" stopColor="var(--chart-2)" stopOpacity={0.3} />
                                            <stop offset="100%" stopColor="var(--chart-2)" stopOpacity={0} />
                                        </linearGradient>
                                    </defs>
                                    <CartesianGrid vertical={false} stroke="var(--border)" />
                                    <XAxis dataKey="date" tickFormatter={day} tickLine={false} axisLine={false} tick={{ fill: 'var(--muted-foreground)', fontSize: 11 }} minTickGap={24} />
                                    <YAxis allowDecimals={false} tickLine={false} axisLine={false} tick={{ fill: 'var(--muted-foreground)', fontSize: 11 }} width={44} />
                                    <Tooltip
                                        labelFormatter={(d) => day(String(d))}
                                        contentStyle={{ background: 'var(--popover)', border: '1px solid var(--border-strong)', borderRadius: 12, color: 'var(--popover-foreground)', fontSize: 12 }}
                                        cursor={{ stroke: 'var(--border-strong)' }}
                                    />
                                    <Area type="monotone" dataKey="sent" name={t('Sent')} stroke="var(--chart-1)" strokeWidth={2} fill="url(#dash-sent)" />
                                    <Area type="monotone" dataKey="replies" name={t('Replies')} stroke="var(--chart-2)" strokeWidth={2} fill="url(#dash-replies)" />
                                </AreaChart>
                            </ResponsiveContainer>
                            {!hasTraffic && (
                                <div className="absolute inset-0 flex items-center justify-center">
                                    <p className="rounded-full border bg-popover/90 px-4 py-2 text-xs text-muted-foreground shadow-soft backdrop-blur">
                                        {t('Your message activity will appear here once you start sending.')}
                                    </p>
                                </div>
                            )}
                        </div>
                    </Card>

                    {checklist.length > 0 && done < checklist.length && (
                    <Card>
                        <CardTitle
                            action={
                                <button type="button" className="text-xs text-muted-foreground hover:text-foreground" onClick={() => router.post('/onboarding', { checklist_hidden: true }, { preserveScroll: true })}>
                                    {t('Hide')}
                                </button>
                            }
                        >
                            {t('Get started')}
                        </CardTitle>
                        <div className="mb-4 flex items-center gap-4">
                            <ProgressRing value={done / checklist.length} size={68} />
                            <div>
                                <p className="text-sm font-medium">{t(':done of :total steps done', { done, total: checklist.length })}</p>
                                <p className="text-xs text-muted-foreground">{t('Finish setup to send your first campaign.')}</p>
                            </div>
                        </div>
                        <div className="grid gap-2">
                            {checklist.map((item) => (
                                <Link
                                    key={item.key}
                                    href={item.href}
                                    className="group flex items-center gap-3 rounded-xl border bg-surface/50 p-3 transition-colors hover:border-[color-mix(in_oklab,var(--primary)_40%,transparent)] hover:bg-accent"
                                >
                                    {item.done ? <CheckCircle2 className="size-5 shrink-0 text-brand" /> : <Circle className="size-5 shrink-0 text-muted-foreground" />}
                                    <div className="grid flex-1 gap-0.5">
                                        <span className={cn('text-sm font-medium', item.done && 'text-muted-foreground line-through')}>{t(checklistText[item.key].title)}</span>
                                        <span className="text-xs text-muted-foreground">{t(checklistText[item.key].description)}</span>
                                    </div>
                                    <ArrowRight className="size-4 text-muted-foreground transition-transform group-hover:translate-x-0.5" />
                                </Link>
                            ))}
                        </div>
                    </Card>
                    )}
                </div>

                <div className="grid gap-4 lg:grid-cols-3">
                    <Card>
                        <CardTitle
                            action={
                                <Button asChild variant="ghost" size="sm" className="h-7 text-xs">
                                    <Link href="/numbers">{t('View all')}</Link>
                                </Button>
                            }
                        >
                            {t('Number health')}
                        </CardTitle>
                        {numbers.length === 0 ? (
                            <EmptyState
                                illustration="numbers"
                                title={t('No numbers yet')}
                                description={t('Connect a number to see its health here.')}
                                className="border-0 bg-transparent py-4"
                                action={
                                    <Button asChild size="sm" variant="gradient">
                                        <Link href="/numbers?connect=1">{t('Connect number')}</Link>
                                    </Button>
                                }
                            />
                        ) : (
                            <ul className="grid gap-2">
                                {numbers.map((n) => (
                                    <li key={n.id}>
                                        <Link href={`/numbers/${n.id}`} className="flex items-center gap-3 rounded-xl border bg-surface/50 p-3 hover:bg-accent">
                                            <LiveDot status={n.status} label={t(`status.${n.status}`)} />
                                            <div className="grid min-w-0 flex-1">
                                                <span className="truncate text-sm font-medium">{n.name || n.phone || t('New number')}</span>
                                                <span className="truncate text-xs text-muted-foreground tabular">{n.phone ?? t(`status.${n.status}`)}</span>
                                            </div>
                                            <Badge variant={n.status === 'connected' ? 'success' : n.status === 'disconnected' ? 'danger' : 'muted'}>{t(`status.${n.status}`)}</Badge>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>

                    <Card>
                        <CardTitle>{t('Recent campaigns')}</CardTitle>
                        {campaigns.length === 0 ? (
                            <EmptyState
                                illustration="campaigns"
                                title={t('No campaigns yet')}
                                description={t('Your latest campaigns and their delivery stats will show here.')}
                                className="border-0 bg-transparent py-4"
                            />
                        ) : (
                            <ul className="grid gap-2">
                                {campaigns.map((c) => (
                                    <li key={c.id} className="flex items-center justify-between rounded-xl border bg-surface/50 p-3 text-sm">
                                        <span className="truncate font-medium">{c.name}</span>
                                        <span className="text-xs text-muted-foreground tabular">{nf.format(c.sent)}</span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>

                    <section className="relative overflow-hidden rounded-2xl border-gradient-ai p-5 shadow-soft">
                        <div className="pointer-events-none absolute -top-16 -right-16 size-48 rounded-full bg-ai-gradient opacity-20 blur-3xl" />
                        <div className="mb-4 flex items-center justify-between">
                            <h2 className="flex items-center gap-2 text-sm font-semibold">
                                <BrainCircuit className="size-4 text-ai" />
                                <span className="text-gradient-ai">{t('AI assistant')}</span>
                            </h2>
                            <Link href="/ai" className="text-xs font-medium text-ai hover:underline">{t('Open AI')}</Link>
                        </div>
                        <ul className="grid gap-3 text-sm">
                            {[
                                { icon: MessageSquareReply, text: 'AI auto-reply per number, answering from your knowledge base and handing over to Live Chat when unsure.' },
                                { icon: Sparkles, text: 'Writing assistant in Templates, Quick Send and Live Chat: improve, shorten, translate, Hinglish.' },
                                { icon: ShieldCheck, text: 'Chat summaries on contact profiles, with monthly AI usage shown in Billing.' },
                            ].map((i) => (
                                <li key={i.text} className="flex gap-3 rounded-xl border bg-surface/40 p-3">
                                    <i.icon className="mt-0.5 size-4 shrink-0 text-ai" />
                                    <span className="text-muted-foreground">{t(i.text)}</span>
                                </li>
                            ))}
                        </ul>
                    </section>
                </div>
            </PageBody>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'Dashboard', href: '/dashboard' }],
};
