import { useEcho } from '@laravel/echo-react';
import { useEffect, useState } from 'react';
import type { Linking, WaNumberCard } from '@/types';

type Payload = { number: WaNumberCard; qr?: string; pairing_code?: string; expires_in?: number };

/**
 * Live number list for a workspace (private channel workspace.{id}, event number.updated).
 * Also tracks the latest QR / pairing code per number while it is being linked.
 */
export function useNumbersLive(workspaceId: number, initial: WaNumberCard[], initialLinking: Linking | null = null) {
    const [numbers, setNumbers] = useState(initial);
    const [linking, setLinking] = useState<Record<number, Linking>>(initialLinking ? { [initialLinking.number.id]: initialLinking } : {});

    // Server props win after an Inertia reload (e.g. polling fallback).
    useEffect(() => setNumbers(initial), [initial]);
    useEffect(() => {
        if (initialLinking) {
            setLinking((l) => ({ ...l, [initialLinking.number.id]: { ...l[initialLinking.number.id], ...initialLinking } }));
        }
    }, [initialLinking]);

    useEcho<Payload>(
        `workspace.${workspaceId}`,
        '.number.updated',
        (e) => {
            setNumbers((list) => (list.some((n) => n.id === e.number.id) ? list.map((n) => (n.id === e.number.id ? e.number : n)) : [e.number, ...list]));
            setLinking((l) => ({
                ...l,
                [e.number.id]: {
                    number: e.number,
                    qr: e.qr ?? (e.number.status === 'qr' ? l[e.number.id]?.qr : undefined),
                    pairing_code: e.pairing_code ?? (e.number.status === 'pairing' ? l[e.number.id]?.pairing_code : undefined),
                    expires_at: e.expires_in ? new Date(Date.now() + e.expires_in * 1000).toISOString() : l[e.number.id]?.expires_at,
                },
            }));
        },
        [workspaceId],
    );

    return { numbers, linking };
}
