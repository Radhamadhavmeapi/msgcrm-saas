import { NumbersDownBanner, type DownNumber } from '@/components/numbers/numbers-down-banner';
import { Head, router } from '@inertiajs/react';
import { HeartPulse, Plus, ShieldCheck, Smartphone, Timer } from 'lucide-react';
import { useEffect, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { ConnectDialog } from '@/components/numbers/connect-dialog';
import { NumberCard } from '@/components/numbers/number-card';
import { PageBody, PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Stagger, StaggerItem } from '@/components/ui/motion';
import { useNumbersLive } from '@/hooks/use-numbers-live';
import { useTrans } from '@/hooks/use-trans';
import type { Linking, WaNumberCard } from '@/types';

type Props = {
    numbers: WaNumberCard[];
    linking: Linking | null;
    limit: number | null;
    canAdd: boolean;
    canManage: boolean;
    workspaceId: number;
};

export default function Numbers({ numbers: initial, linking: initialLinking, limit, canAdd, canManage, workspaceId, downNumbers }: Props & { downNumbers?: DownNumber[] }) {
    const { t } = useTrans();
    const { numbers, linking } = useNumbersLive(workspaceId, initial, initialLinking);
    const params = typeof window !== 'undefined' ? new URLSearchParams(window.location.search) : new URLSearchParams();
    const [open, setOpen] = useState(params.has('connect') || !!initialLinking);
    const linkingId = initialLinking?.number.id ?? (Number(params.get('linking')) || null);

    useEffect(() => {
        if (initialLinking) {
            setOpen(true);
        }
    }, [initialLinking]);

    const close = (o: boolean) => {
        setOpen(o);

        if (!o && (params.has('linking') || params.has('connect'))) {
            router.get('/numbers', {}, { replace: true, preserveScroll: true });
        }
    };

    const connected = numbers.filter((n) => n.status === 'connected').length;
    const sum = (k: 'sent_today' | 'received_today') => numbers.reduce((a, n) => a + (n[k] ?? 0), 0);
    const avgHealth = numbers.length ? Math.round(numbers.reduce((a, n) => a + (n.health ?? n.health_score), 0) / numbers.length) : null;

    return (
        <>
            <Head title={t('Numbers')} />
            <PageBody>
                <NumbersDownBanner numbers={downNumbers} />
                <PageHeader
                    icon={Smartphone}
                    tone="emerald"
                    stats={
                        numbers.length > 0
                            ? [
                                  { label: t('Connected'), value: `${connected}/${numbers.length}`, hint: limit === null ? undefined : t('plan allows :limit', { limit }) },
                                  { label: t('Sent today'), value: sum('sent_today') },
                                  { label: t('Received today'), value: sum('received_today') },
                                  { label: t('Average health'), value: avgHealth ?? '—' },
                              ]
                            : undefined
                    }
                    title={t('Numbers')}
                    description={
                        limit === null
                            ? t(':connected of :total connected', { connected, total: numbers.length })
                            : t(':connected of :total connected · your plan allows :limit', { connected, total: numbers.length, limit })
                    }
                    actions={
                        canManage && (
                            <Button variant="gradient" onClick={() => setOpen(true)} disabled={!canAdd} title={!canAdd ? t('Plan limit reached') : undefined}>
                                <Plus />
                                {t('Connect number')}
                            </Button>
                        )
                    }
                />

                {!canAdd && canManage && (
                    <p className="rounded-xl border border-[color-mix(in_oklab,var(--warning)_40%,transparent)] bg-[color-mix(in_oklab,var(--warning)_10%,transparent)] px-4 py-3 text-sm">
                        {t('You are using all :limit numbers on your plan. Remove one or upgrade to add more.', { limit: limit ?? 0 })}
                    </p>
                )}

                {numbers.length === 0 ? (
                    <EmptyState
                        illustration="numbers"
                        title={t('No numbers yet')}
                        description={t('Link a WhatsApp number by scanning a QR code or with an 8-character pairing code.')}
                        action={
                            canManage && (
                                <Button variant="gradient" onClick={() => setOpen(true)}>
                                    <Plus />
                                    {t('Connect number')}
                                </Button>
                            )
                        }
                    />
                ) : (
                    <Stagger className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        {numbers.map((n) => (
                            <StaggerItem key={n.id}>
                                <NumberCard number={n} canManage={canManage} />
                            </StaggerItem>
                        ))}
                        {canManage && canAdd && (
                            <StaggerItem>
                                <button
                                    type="button"
                                    onClick={() => setOpen(true)}
                                    className="flex h-full min-h-48 w-full flex-col items-center justify-center gap-2 rounded-2xl border border-dashed bg-surface/40 p-5 text-sm text-muted-foreground transition-colors hover:border-[color-mix(in_oklab,var(--primary)_50%,transparent)] hover:bg-accent hover:text-foreground"
                                >
                                    <span className="flex size-10 items-center justify-center rounded-full bg-brand-gradient text-primary-foreground">
                                        <Plus className="size-5" />
                                    </span>
                                    <span className="font-medium">{t('Add a number')}</span>
                                    <span className="text-xs">{t('QR code or pairing code')}</span>
                                </button>
                            </StaggerItem>
                        )}
                        <StaggerItem>
                            <section className="flex h-full flex-col gap-3 rounded-2xl border-gradient-ai p-5 shadow-soft">
                                <h2 className="text-sm font-semibold">{t('Keep numbers healthy')}</h2>
                                <ul className="grid gap-2.5 text-sm text-muted-foreground">
                                    <li className="flex gap-2">
                                        <Timer className="mt-0.5 size-4 shrink-0 text-ai" />
                                        {t('Use random delays and daily caps for bulk sends.')}
                                    </li>
                                    <li className="flex gap-2">
                                        <ShieldCheck className="mt-0.5 size-4 shrink-0 text-ai" />
                                        {t('Send only to people who opted in; honour STOP replies.')}
                                    </li>
                                    <li className="flex gap-2">
                                        <HeartPulse className="mt-0.5 size-4 shrink-0 text-ai" />
                                        {t('Health drops with disconnects and failed sends; replies raise it.')}
                                    </li>
                                </ul>
                            </section>
                        </StaggerItem>
                    </Stagger>
                )}
            </PageBody>

            {canManage && <ConnectDialog open={open} onOpenChange={close} linking={linkingId ? (linking[linkingId] ?? null) : null} />}
        </>
    );
}

Numbers.layout = { breadcrumbs: [{ title: 'Numbers', href: '/numbers' }] };
