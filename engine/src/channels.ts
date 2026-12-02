/** WhatsApp Channels (newsletters) over a connected socket, limited to what Baileys 7 supports. */
export type ChannelSocket = {
    newsletterCreate?(name: string, description?: string): Promise<any>;
    newsletterMetadata?(type: 'invite' | 'jid', key: string): Promise<any>;
    newsletterSubscribers?(jid: string): Promise<any>;
    newsletterUpdateName?(jid: string, name: string): Promise<unknown>;
    newsletterUpdateDescription?(jid: string, description: string): Promise<unknown>;
    newsletterUpdatePicture?(jid: string, content: Buffer): Promise<unknown>;
    newsletterFetchMessages?(jid: string, count: number, since?: number, after?: number): Promise<any>;
};

export const CHANNEL_JID = /^\d{5,30}@newsletter$/;

const num = (v: unknown) => {
    const n = Number(v);

    return Number.isFinite(n) ? n : null;
};

/** Normalises the create / metadata responses (the shapes differ). */
export function channelSummary(m: any) {
    if (!m || typeof m !== 'object') {
        return null;
    }
    const t = m.thread_metadata ?? {};

    return {
        id: String(m.id ?? ''),
        name: String(m.name ?? t.name?.text ?? ''),
        description: (m.description ?? t.description?.text ?? null) || null,
        invite: m.invite ?? t.invite ?? null,
        subscribers: num(m.subscribers ?? t.subscribers_count),
        role: String(m.viewer_metadata?.role ?? m.role ?? (m.owner === undefined && m.mute_state !== undefined ? 'OWNER' : '')).toUpperCase() || null,
        verified: String(t.verification ?? m.verification ?? '').toUpperCase() === 'VERIFIED',
    };
}

/** "https://whatsapp.com/channel/<code>" or the bare code. */
export function inviteCode(input: string): string | null {
    const m = String(input).trim().match(/(?:whatsapp\.com\/channel\/)?([A-Za-z0-9]{10,40})\/?$/);

    return m ? (m[1] as string) : null;
}

/** Reaction counts of the latest posts from a newsletter message_updates node. */
export function parseReactions(node: any): { server_id: string; reactions: { code: string; count: number }[]; views: number | null }[] {
    const children = (n: any, tag: string): any[] => (Array.isArray(n?.content) ? n.content.filter((c: any) => c?.tag === tag) : []);
    const updates = children(node, 'message_updates')[0] ?? node;
    const messages = children(updates, 'messages')[0] ?? updates;

    return children(messages, 'message').map((msg: any) => {
        const reactions = children(children(msg, 'reactions')[0], 'reaction').map((r: any) => ({ code: String(r.attrs?.code ?? ''), count: Number(r.attrs?.count ?? 0) })).filter((r) => r.code);
        const views = children(msg, 'views_count')[0]?.attrs?.count;

        return { server_id: String(msg.attrs?.server_id ?? ''), reactions, views: views !== undefined ? Number(views) : null };
    }).filter((m: { server_id: string }) => m.server_id);
}
