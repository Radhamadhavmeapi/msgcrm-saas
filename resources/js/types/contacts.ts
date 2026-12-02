export type TagRef = { id: number; name: string; color: string };
export type StageRef = { id: number; name: string; color: string };
export type MemberRef = { id: number; name: string };
export type FieldDef = { id: number; key: string; label: string; type: 'text' | 'number' | 'date' | 'dropdown' | 'checkbox'; options: string[] | null };
export type SegmentRef = { id: number; name: string; type: 'static' | 'dynamic' };

export type ContactRow = {
    id: number;
    phone: string;
    name: string | null;
    email: string | null;
    company: string | null;
    stage: StageRef | null;
    owner: MemberRef | null;
    tags: TagRef[];
    opted_out: boolean;
    on_whatsapp: boolean | null;
    source: string;
    score?: number;
    company_id?: number | null;
    last_message_at: string | null;
    created_at: string | null;
};

export type ContactLookups = {
    tags: TagRef[];
    stages: StageRef[];
    members: MemberRef[];
    fields: FieldDef[];
    segments: SegmentRef[];
    canManage: boolean;
    limit: number | null;
};

export type ContactFilters = {
    search?: string;
    tags?: string[];
    stage?: string;
    owner?: string;
    status?: string;
    whatsapp?: string;
    last_message?: string;
    replied?: string;
    field?: string;
    field_value?: string;
    created_from?: string;
    created_to?: string;
    segment?: number | null;
    not_replied_days?: string;
    heat?: string;
    no_deal?: string;
    has_open_deal?: string;
    overdue_tasks?: string;
    source?: string;
    company_id?: string;
    sort?: string;
    dir?: 'asc' | 'desc';
};
