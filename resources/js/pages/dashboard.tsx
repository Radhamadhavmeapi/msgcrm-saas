import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    CheckCircle2,
    Circle,
    HeartPulse,
    Megaphone,
    MessageSquareText,
    Smartphone,
    Users,
} from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageBody, PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { useTrans } from '@/hooks/use-trans';

type Props = {
    stats: {
        messages_this_month: number;
        message_limit: number | null;
        active_numbers: number;
        contacts: number;
        campaigns: number;
    };
    checklist: { key: 'connect_number' | 'import_contacts' | 'first_campaign'; done: boolean; href: string }[];
};

const checklistText = {
    connect_number: {
        title: 'Connect a WhatsApp number',
        description: 'Scan a QR code or enter a pairing code.',
    },
    import_contacts: {
        title: 'Import your contacts',
        description: 'Upload a CSV or Excel file.',
    },
    first_campaign: {
        title: 'Send your first campaign',
        description: 'Pick a template, an audience and go.',
    },
} as const;

export default function Dashboard({ stats, checklist }: Props) {
    const { t, locale } = useTrans();
    const { auth } = usePage().props;
    const nf = new Intl.NumberFormat(locale === 'hi' ? 'hi-IN' : 'en-IN');
    const done = checklist.filter((c) => c.done).length;

    const cards = [
        {
            label: 'Messages this month',
            value: nf.format(stats.messages_this_month),
            sub: stats.message_limit === null
                ? t('of Unlimited')
                : t('of :limit', { limit: nf.format(stats.message_limit) }),
            icon: MessageSquareText,
        },
        { label: 'Active numbers', value: nf.format(stats.active_numbers), sub: t('connected'), icon: Smartphone },
        { label: 'Contacts', value: nf.format(stats.contacts), sub: t('in this workspace'), icon: Users },
        { label: 'Campaigns', value: nf.format(stats.campaigns), sub: t('this month'), icon: Megaphone },
    ];

    return (
        <>
            <Head title={t('Dashboard')} />
            <PageBody>
                <PageHeader
                    title={t('Welcome, :name', { name: auth.user.name.split(' ')[0] })}
                    description={t("Here's what's happening in your workspace.")}
                />

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    {cards.map((c) => (
                        <Card key={c.label} className="gap-2 py-5">
                            <CardHeader className="flex flex-row items-center justify-between px-5">
                                <CardDescription className="font-medium">{t(c.label)}</CardDescription>
                                <div className="flex size-8 items-center justify-center rounded-lg bg-primary/10 text-primary">
                                    <c.icon className="size-4" />
                                </div>
                            </CardHeader>
                            <CardContent className="px-5">
                                <p className="text-2xl font-semibold tabular-nums">{c.value}</p>
                                <p className="text-xs text-muted-foreground">{c.sub}</p>
                            </CardContent>
                        </Card>
                    ))}
                </div>

                <div className="grid gap-4 lg:grid-cols-5">
                    <Card className="lg:col-span-3">
                        <CardHeader>
                            <CardTitle>{t('Get started')}</CardTitle>
                            <CardDescription>
                                {t(':done of :total steps done', { done, total: checklist.length })}
                            </CardDescription>
                            <div className="mt-2 h-1.5 overflow-hidden rounded-full bg-muted">
                                <div
                                    className="h-full rounded-full bg-primary transition-all"
                                    style={{ width: `${(done / checklist.length) * 100}%` }}
                                />
                            </div>
                        </CardHeader>
                        <CardContent className="grid gap-2">
                            {checklist.map((item, i) => (
                                <Link
                                    key={item.key}
                                    href={item.href}
                                    className="group flex items-center gap-3 rounded-lg border p-3 transition-colors hover:border-primary/40 hover:bg-accent/40"
                                >
                                    {item.done ? (
                                        <CheckCircle2 className="size-5 shrink-0 text-primary" />
                                    ) : (
                                        <Circle className="size-5 shrink-0 text-muted-foreground" />
                                    )}
                                    <div className="grid flex-1 gap-0.5">
                                        <span className="text-sm font-medium">
                                            {i + 1}. {t(checklistText[item.key].title)}
                                        </span>
                                        <span className="text-xs text-muted-foreground">
                                            {t(checklistText[item.key].description)}
                                        </span>
                                    </div>
                                    <ArrowRight className="size-4 text-muted-foreground transition-transform group-hover:translate-x-0.5" />
                                </Link>
                            ))}
                        </CardContent>
                    </Card>

                    <Card className="lg:col-span-2">
                        <CardHeader>
                            <CardTitle>{t('Number health')}</CardTitle>
                            <CardDescription>{t('Status of your connected numbers.')}</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <EmptyState
                                icon={HeartPulse}
                                title={t('No numbers yet')}
                                description={t('Connect a number to see its health here.')}
                                action={
                                    <Button asChild size="sm">
                                        <Link href="/numbers">{t('Connect number')}</Link>
                                    </Button>
                                }
                                className="py-8"
                            />
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Recent campaigns')}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <EmptyState
                            icon={Megaphone}
                            title={t('No campaigns yet')}
                            description={t('Your latest campaigns and their delivery stats will show here.')}
                            className="py-8"
                        />
                    </CardContent>
                </Card>
            </PageBody>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'Dashboard', href: '/dashboard' }],
};
