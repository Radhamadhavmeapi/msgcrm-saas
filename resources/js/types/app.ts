export type Brand = {
    app_name: string;
    logo_url: string | null;
    favicon_url: string | null;
    primary_color: string | null;
    support_email: string | null;
    support_phone: string | null;
    footer_text: string | null;
    is_platform: boolean;
};

export type WorkspaceRole = 'owner' | 'admin' | 'agent';

export type WorkspaceSummary = {
    id: number;
    name: string;
    role: WorkspaceRole;
};

export type CurrentWorkspace = WorkspaceSummary & {
    status: 'active' | 'suspended';
    can: { manage: boolean; manage_members: boolean; billing: boolean };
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
