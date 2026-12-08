export type Brand = {
    app_name: string;
    logo_url: string | null;
    favicon_url: string | null;
    primary_color: string | null;
    support_email: string | null;
    support_phone: string | null;
    footer_text: string | null;
    logo_dark_url?: string | null;
    support_whatsapp?: string | null;
    terms_url?: string | null;
    privacy_url?: string | null;
    is_platform: boolean;
    logo_is_wordmark?: boolean;
    icon_url?: string | null;
    stacked_url?: string | null;
    stacked_dark_url?: string | null;
};

export type WorkspaceRole = 'owner' | 'admin' | 'manager' | 'agent' | 'viewer';

export type WorkspaceSummary = {
    id: number;
    name: string;
    role: WorkspaceRole;
};

export type CurrentWorkspace = WorkspaceSummary & {
    status: 'active' | 'suspended';
    plan: { name: string; max_numbers: number | null; max_messages_month: number | null; max_contacts?: number | null };
    usage: { numbers: number; messages: number };
    billing?: { state: 'active' | 'grace' | 'paused'; expires_at: string | null; grace_ends_at: string | null; days_left: number | null; plan_name: string | null };
    can: { manage: boolean; manage_members: boolean; billing: boolean };
    live_channel?: string;
    masked?: boolean;
    ai?: boolean;
};

export type Flash = {
    success?: string | null;
    error?: string | null;
};

export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: { url: string | null; label: string; active: boolean }[];
};
