export type NumberStatus = 'pending' | 'qr' | 'pairing' | 'connecting' | 'connected' | 'disconnected' | 'logged_out' | 'waiting_qr';

export type WaNumberCard = {
    id: number;
    name: string | null;
    nickname?: string | null;
    color?: string;
    colors?: string[];
    phone: string | null;
    status: NumberStatus;
    connect_method: 'qr' | 'pairing_code';
    last_error: string | null;
    connected_at: string | null;
    last_seen_at: string | null;
    hourly_cap: number | null;
    daily_cap: number | null;
    health_score: number;
    avatar_url?: string | null;
    health?: number;
    unlinked?: boolean;
    sent_today?: number;
    received_today?: number;
    sending_paused?: boolean;
    safety?: import('@/components/numbers/safety-shield').NumberSafety;
    uptime_7d?: number | null;
    disconnects_week?: number;
    sent_hour?: number;
};

export type Linking = {
    number: WaNumberCard;
    qr?: string;
    pairing_code?: string;
    expires_in?: number;
    expires_at?: string;
};
