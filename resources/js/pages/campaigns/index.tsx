import { Head, Link, router, usePage } from '@inertiajs/react';
import { Megaphone, Plus, Zap } from 'lucide-react';
import { CampaignProgress, CampaignStatus } from '@/components/campaigns/campaign-status';
import { EmptyState } from '@/components/empty-state';
import { relativeTime } from '@/components/numbers/number-card';
import { PageBody, PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { SearchInput } from '@/components/search-input';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { FilterChips } from '@/components/ui/filter-chips';
import type { CampaignCard } from '@/hooks/use-campaign-live';
import { useCampaignsLive } from '@/hooks/use-campaign-live';
import { useTrans } from '@/hooks/use-trans';
import type { CurrentWorkspace, Paginated } from '@/types';

type Props = {
    campaigns: Paginated<CampaignCard>;
    filters: { status?: string; kind?: string; search?: string };
    stats: { active: number; sent_month: number; delivered_month: number; read_month: number; replied_month: number };
    canManage: boolean;
};

const rate = (a: number, b: number) => (b ? `${Math.round((a / b) * 100)}%` : '—');

export default function Campaigns({ campaigns, filters, stats, canManage }: Props) {
    const { t, locale } = useTrans();
    const workspace = usePage().props.workspace as CurrentWorkspace | undefined;
    const rows = useCampaignsLive(workspace?.id, campaigns.data, ['campaigns', 'stats']);
    const kind: Record<string, string> = { quick: t('Quick send'), bulk: t('Bulk'), drip: t('Drip'), auto: t('Automation') };

    return (
        <>
            <Head title={t('Campaigns')} />
            <PageBody>
                <PageHeader
                    icon={Megaphone}
                    tone="rose"
                    title={t('Campaigns')}
                    description={t('Send to an audience from one or more numbers, with safe pacing, live progress and reports.')}
                    stats={[
                        { label: t('Active'), value: stats.active },
                        { label: t('Sent this month'), value: stats.sent_month.toLocaleString() },
                        { label: t('Read rate'), value: rate(stats.read_month, stats.sent_month) },
                        { label: t('Reply rate'), value: rate(stats.replied_month, stats.sent_month) },
                    ]}
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <Link href="/quick-send">
                                    <Zap />
                                    {t('Quick Send')}
                                </Link>
                            </Button>
                            {canManage && (
                                <Button variant="gradient" asChild>
                                    <Link href="/campaigns/create">
                                        <Plus />
                                        {t('New campaign')}
                                    </Link>
                                </Button>
                            )}
                        </>
                    }
                />
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <SearchInput value={filters.search ?? ''} placeholder={t('Search campaigns')} />
                    <FilterChips
                        label={t('Filter by status')}
                        value={filters.status ?? null}
                        onChange={(status) => router.get('/campaigns', { ...(status ? { status } : {}) }, { preserveState: true, replace: true })}
                        chips={[
                            { value: null, label: t('All') },
                            { value: 'active', label: t('Active') },
                            { value: 'completed', label: t('Completed') },
                            { value: 'cancelled', label: t('Cancelled') },
                        ]}
                    />
                </div>
                {rows.length === 0 ? (
                    <EmptyState
                        illustration="campaigns"
                        title={t('No campaigns yet')}
                        description={t('Pick an audience and a template, choose your numbers and a safe speed. We handle the pacing.')}
                        action={
                            canManage ? (
                                <Button variant="gradient" asChild>
                                    <Link href="/campaigns/create">{t('New campaign')}</Link>
                                </Button>
                            ) : undefined
                        }
                    />
                ) : (
                    <ul className="grid gap-3">
                        {rows.map((c) => (
                            <li key={c.id}>
                                <Link href={`/campaigns/${c.id}`} className="grid gap-3 rounded-2xl border bg-card/80 p-4 shadow-soft backdrop-blur-sm transition-colors hover:bg-accent/40 sm:grid-cols-[1fr_260px_auto] sm:items-center">
                                    <div className="min-w-0">
                                        <p className="flex items-center gap-2 truncate font-semibold">
                                            {c.name}
                                            <Badge variant="outline">{kind[c.kind]}</Badge>
                                        </p>
                                        <p className="mt-1">
                                            <CampaignStatus c={c} />
                                        </p>
                                    </div>
                                    <div className="grid gap-1.5">
                                        <CampaignProgress c={c} />
                                        <p className="flex justify-between text-xs text-muted-foreground tabular">
                                            <span>{t(':sent / :total sent', { sent: c.sent, total: c.total })}</span>
                                            <span>
                                                {t('read :r', { r: rate(c.read, c.sent) })} · {t('replied :r', { r: rate(c.replied, c.sent) })}
                                            </span>
                                        </p>
                                    </div>
                                    <span className="text-xs whitespace-nowrap text-muted-foreground">
                                        {c.status === 'scheduled' && c.scheduled_at ? t('starts :when', { when: relativeTime(c.scheduled_at, locale) ?? '' }) : relativeTime(c.created_at, locale)}
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
                <Pagination page={campaigns} />
            </PageBody>
        </>
    );
}

Campaigns.layout = { breadcrumbs: [{ title: 'Campaigns', href: '/campaigns' }] };
