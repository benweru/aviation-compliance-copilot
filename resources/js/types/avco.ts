export type ApplicationStatus =
    | 'submitted'
    | 'under_review'
    | 'info_requested'
    | 'approved'
    | 'rejected'
    | 'withdrawn';

export type ApplicationRow = {
    id: number;
    reference: string;
    applicant: string;
    licence_type: string;
    status: ApplicationStatus;
    status_label: string;
    flags: number;
    days_waiting: number;
    sla_days: number;
    closed: boolean;
    submitted_at: string;
    inspector: { name: string; initials: string } | null;
};

export type ApplicationSummary = ApplicationRow & {
    licence_type_label: string;
    declared: Record<string, string | number | null>;
    decision_reason: string | null;
    decided_at: string | null;
    checked_at: string | null;
    ai_mode: 'live' | 'offline' | null;
};

export type DocumentItem = {
    id: number;
    type: string;
    label: string;
    short_label: string;
    mime: string;
    is_image: boolean;
    url: string;
    sha256: string;
    available: boolean;
};

export type HistoryItem = {
    id: number;
    from: string | null;
    to: string;
    to_status: ApplicationStatus;
    actor: string;
    reason: string | null;
    at: string;
};

export type Finding = {
    id: number;
    severity: 'blocking' | 'major' | 'minor' | 'info';
    needs_attention: boolean;
    title: string;
    detail: string;
    clause_ref: string | null;
    clause_quote: string | null;
    clause_heading: string | null;
    source: 'rule' | 'ai';
    verified: boolean;
    confidence: number | null;
};

export type FieldRow = {
    label: string;
    extracted: string | null;
    declared: string | null;
    status: 'match' | 'mismatch' | 'low' | 'missing';
    note: string | null;
    mode: string | null;
};

export type LogbookSummary = {
    pic_hours: number | null;
    solo_hours: number | null;
    cross_country_hours: number | null;
    total_hours: number | null;
    declared_hours: number;
    minimum_hours: number;
    mismatch: boolean;
    below_minimum: boolean;
    mode: string | null;
    hours: HourBar[];
} | null;

export type HourBar = {
    key: string;
    label: string;
    minimum: number;
    extracted: number | null;
    declared: number | null;
};

export type Paginated<T> = {
    data: T[];
    total: number;
    from?: number | null;
    to?: number | null;
    prev_page_url: string | null;
    next_page_url: string | null;
};

export type SharedUser = {
    id: number;
    name: string;
    email: string;
    role: 'applicant' | 'inspector' | 'admin';
    role_label: string;
    initials: string;
    is_inspector: boolean;
    is_admin: boolean;
    phone: string | null;
    organization: string | null;
    licence_reference: string | null;
    timezone: string;
    email_notifications: boolean;
};
