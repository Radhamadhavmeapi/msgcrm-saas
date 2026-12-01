import { Head, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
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

export default function Numbers({ numbers: initial, linking: initialLinking, limit, canAdd, canManage, workspaceId }: Props) {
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

    return (
        <>
            <Head title={t('Numbers')} />
            <PageBody>
                <PageHeader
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
                                <NumberCard number={n} />
                            </StaggerItem>
                        ))}
                    </Stagger>
                )}
            </PageBody>

            {canManage && <ConnectDialog open={open} onOpenChange={close} linking={linkingId ? (linking[linkingId] ?? null) : null} />}
        </>
    );
}

Numbers.layout = { breadcrumbs: [{ title: 'Numbers', href: '/numbers' }] };
