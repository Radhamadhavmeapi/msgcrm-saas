import { router } from '@inertiajs/react';
import { useEcho } from '@laravel/echo-react';
import { useEffect, useState } from 'react';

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
 * slow polling fallback while the campaign is active.
 */
export function useCampaignsLive<T extends CampaignCard>(workspaceId: number | undefined, initial: T[], reloadProps: string[] = []) {
    const [items, setItems] = useState(initial);

    useEffect(() => setItems(initial), [initial]);

    useEcho<{ campaign: CampaignCard }>(
        `workspace.${workspaceId ?? 0}`,
        '.campaign.updated',
        (e) => setItems((list) => list.map((c) => (c.id === e.campaign.id ? { ...c, ...e.campaign } : c))),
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
