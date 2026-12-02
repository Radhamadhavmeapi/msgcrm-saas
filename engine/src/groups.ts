import { phoneFromJid } from './session.js';
import type { SocketLike } from './session.js';

/** Group operations over a connected socket. Group ids are WhatsApp JIDs ending in @g.us. */
export type GroupSocket = SocketLike & {
    groupFetchAllParticipating?(): Promise<Record<string, any>>;
    groupMetadata?(jid: string): Promise<any>;
    groupCreate?(subject: string, participants: string[]): Promise<any>;
    groupUpdateSubject?(jid: string, subject: string): Promise<void>;
    groupUpdateDescription?(jid: string, description?: string): Promise<void>;
    updateProfilePicture?(jid: string, content: Buffer): Promise<void>;
    groupParticipantsUpdate?(jid: string, participants: string[], action: 'add' | 'remove' | 'promote' | 'demote'): Promise<{ status: string; jid: string }[]>;
    groupSettingUpdate?(jid: string, setting: 'announcement' | 'not_announcement' | 'locked' | 'unlocked'): Promise<void>;
    groupInviteCode?(jid: string): Promise<string | undefined>;
    groupRevokeInvite?(jid: string): Promise<string | undefined>;
    updateProfileName?(name: string): Promise<void>;
    updateProfileStatus?(status: string): Promise<void>;
    fetchStatus?(...jids: string[]): Promise<any>;
    fetchBlocklist?(): Promise<(string | undefined)[]>;
    updateBlockStatus?(jid: string, action: 'block' | 'unblock'): Promise<void>;
};

export const GROUP_JID = /^[\d-]{5,40}@g\.us$/;

function ownIds(sock: GroupSocket): string[] {
    const ids = [sock.user?.id, sock.user?.lid].filter(Boolean).map((j) => String(j).replace(/:\d+@/, '@'));

    return ids;
}

function summary(g: any, sock: GroupSocket) {
    const me = ownIds(sock);
    const self = (g.participants ?? []).find((p: any) => me.includes(String(p.id).replace(/:\d+@/, '@')) || (p.phoneNumber && me.includes(String(p.phoneNumber).replace(/:\d+@/, '@'))));

    return {
        id: String(g.id),
        subject: String(g.subject ?? ''),
        description: g.desc ? String(g.desc) : null,
        size: Number(g.size ?? g.participants?.length ?? 0),
        is_admin: Boolean(self?.admin),
        announce: Boolean(g.announce),
        locked: Boolean(g.restrict),
        created_at: g.creation ? Number(g.creation) : null,
    };
}

export async function listGroups(sock: GroupSocket) {
    const all = (await sock.groupFetchAllParticipating?.()) ?? {};

    return Object.values(all).map((g) => summary(g, sock));
}

export async function groupDetails(sock: GroupSocket, jid: string) {
    const g = await sock.groupMetadata!(jid);

    return {
        ...summary(g, sock),
        participants: (g.participants ?? []).map((p: any) => ({
            phone: phoneFromJid(p.id) ?? phoneFromJid(p.phoneNumber) ?? null,
            jid: String(p.id),
            admin: p.admin ?? null,
        })),
    };
}

export const toJid = (phone: string) => `${phone.replace(/\D/g, '')}@s.whatsapp.net`;
