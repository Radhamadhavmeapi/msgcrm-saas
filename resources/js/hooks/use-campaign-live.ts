import { router } from '@inertiajs/react';
import { useEcho } from '@laravel/echo-react';
import { useEffect, useRef, useState } from 'react';

export type CampaignCard = {
    id: number;
    name: string;
    kind: 'quick' | 'bulk' | 'drip' | 'auto';
    status: 'draft' | 'scheduled' | 'running' | 'paused' | 'completed' | 'cancelled';
    status_reason: string | null;
    total: number;
    sent: number;
    delivered: number;
    read: number;
    replied: number;
    failed: number;
    skipped: number;
    pending: number;
    scheduled_at: string | null;
    started_at: string | null;
    completed_at: string | null;
    paused_until: string | null;
    created_at: string;
};

/**
 * Live campaign counters over Reverb (event campaign.updated on the workspace channel), with a
 * slow polling fallback while the campaign is active. When `reloadProps` is given (detail page),
 * every live event also reloads those props shortly after, so tables (recipients, per number)
 * follow the counters instead of freezing when a campaign completes between two polls.
 */
export function useCampaignsLive<T extends CampaignCard>(workspaceId: number | undefined, initial: T[], reloadProps: string[] = []) {
    const [items, setItems] = useState(initial);
    const pending = useRef<ReturnType<typeof setTimeout> | null>(null);

    useEffect(() => setItems(initial), [initial]);
    useEffect(() => () => void (pending.current && clearTimeout(pending.current)), []);

    useEcho<{ campaign: CampaignCard }>(
        `workspace.${workspaceId ?? 0}`,
        '.campaign.updated',
        (e) => {
            setItems((list) => list.map((c) => (c.id === e.campaign.id ? { ...c, ...e.campaign } : c)));

            if (reloadProps.length > 0 && initial.some((c) => c.id === e.campaign.id) && !pending.current) {
                pending.current = setTimeout(() => {
                    pending.current = null;
                    router.reload({ only: reloadProps });
                }, 1500);
            }
        },
        [workspaceId],
    );

    const active = items.some((c) => ['scheduled', 'running', 'paused'].includes(c.status));

    useEffect(() => {
        if (!active || reloadProps.length === 0) {
            return;
        }

        const id = setInterval(() => router.reload({ only: reloadProps }), 10000);

        return () => clearInterval(id);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [active]);

    return items;
}
