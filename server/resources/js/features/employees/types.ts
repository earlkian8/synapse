import type { BandTone } from '@/features/performance/types';

export type EmploymentStatus =
    'active' | 'on_leave' | 'suspended' | 'resigned' | 'terminated';

export type EmployeeStatus = EmploymentStatus | 'archived';

export type EmploymentType =
    'regular' | 'probationary' | 'contractual' | 'part_time';

export type SortDirection = 'asc' | 'desc';

export type DepartmentRef = { id: number; name: string; code: string };
export type PositionRef = { id: number; title: string };
export type ManagerRef = { id: number; full_name: string; employee_no: string };
export type ScheduleRef = {
    id: number;
    name: string;
    type?: 'fixed' | 'flexible' | 'hours_only';
    cycle_length_days?: number;
};

/** One stretch of this person's schedule history (ADR 0037). */
export type ScheduleAssignment = {
    hashid: string;
    schedule: { id: number | null; name: string | null; type: string | null };
    effective_from: string;
    effective_to: string | null;
    cycle_offset: number;
    /** A policy that singles this person out while it runs (ADR 0038). */
    policy: { id: number; name: string | null } | null;
    assigned_by: string | null;
};
export type UserRef = { id: number; email: string };

export type EmployeeDocument = {
    id: number;
    title: string;
    type: string;
    url: string | null;
    uploaded_by?: string | null;
    created_human: string | null;
};

export type EmployeeCertification = {
    id: number;
    name: string;
    issuer: string | null;
    issued_date: string | null;
    expiry_date: string | null;
    is_expired: boolean;
    url: string | null;
    /** Earned by completing training (ADR 0075): withdrawn there, not here. */
    from_training: boolean;
    certificate_no: string | null;
};

export type EmployeePromotion = {
    id: number;
    from_position: string | null;
    to_position: string | null;
    from_salary: string | null;
    to_salary: string | null;
    effective_date: string | null;
    reason: string | null;
};

/** A read-only summary of one of the employee's performance evaluations. */
export type EmployeePerformanceEvaluation = {
    hashid: string;
    status: 'draft' | 'submitted' | 'acknowledged';
    overall_score: number | null;
    overall_percent: number | null;
    result_label: string | null;
    result_tone: BandTone | null;
    template_name: string | null;
    submitted_at: string | null;
    period: {
        name: string;
        start_date: string | null;
        end_date: string | null;
    } | null;
};

/** A read-only summary of one of the employee's training enrollments. */
export type EmployeeTraining = {
    status: 'requested' | 'enrolled' | 'completed' | 'dropped' | 'declined';
    score: number | null;
    program: {
        hashid: string;
        name: string;
        provider: string | null;
        status: 'upcoming' | 'ongoing' | 'completed';
    } | null;
};

/** A read-only summary of one of the employee's recognitions. */
export type EmployeeAwardSummary = {
    id: number;
    awarded_on: string | null;
    reason: string | null;
    award_type: {
        name: string;
        color: string | null;
    } | null;
};

/** A read-only summary of one of the employee's event invitations. */
export type EmployeeEventSummary = {
    id: number;
    response: 'invited' | 'accepted' | 'declined' | 'tentative';
    event: {
        hashid: string;
        title: string;
        type: 'event' | 'meeting';
        starts_at: string | null;
        status: 'upcoming' | 'ongoing' | 'past';
    };
};

/** A read-only summary of the employee's offboarding (exit), if any. */
export type EmployeeOffboardingSummary = {
    hashid: string;
    type: 'resignation' | 'termination' | 'retirement' | 'end_of_contract';
    status: 'initiated' | 'clearance' | 'completed' | 'cancelled';
    last_working_day: string | null;
    clearance: { total: number; cleared: number; percent: number };
};

export type ManagedEmployee = {
    id: number;
    employee_no: string;
    first_name: string;
    middle_name: string | null;
    last_name: string;
    suffix: string | null;
    full_name: string;
    initials: string;
    birth_date: string | null;
    gender: string | null;
    civil_status: string | null;
    email: string | null;
    phone: string | null;
    address: string | null;
    photo: string | null;

    department: DepartmentRef | null;
    position: PositionRef | null;
    manager: ManagerRef | null;
    work_schedule: ScheduleRef | null;
    user: UserRef | null;

    /** Whether this person can sign in to the app yet (ADR 0026). */
    app_access: AppAccess;

    department_id: number | null;
    position_id: number | null;
    manager_id: number | null;
    work_schedule_id: number | null;
    user_id: number | null;

    employment_type: EmploymentType;
    employment_status: EmploymentStatus;
    status: EmployeeStatus;
    date_hired: string | null;
    date_regularized: string | null;
    tenure_human: string | null;

    /** Monthly-rated or daily-rated (ADR 0118): what `basic_salary` is a rate of. */
    pay_basis: 'monthly' | 'daily';
    basic_salary: string | null;
    bank_name: string | null;
    bank_account_no: string | null;
    tin: string | null;
    sss_no: string | null;
    philhealth_no: string | null;
    pagibig_no: string | null;

    documents_count?: number;
    certifications_count?: number;

    created_human: string | null;
    deleted_at: string | null;
};

/** The full record fetched for the detail drawer (includes sub-records). */
export type EmployeeDetail = ManagedEmployee & {
    schedule_history: ScheduleAssignment[];
    documents: EmployeeDocument[];
    certifications: EmployeeCertification[];
    promotions: EmployeePromotion[];
    performance_evaluations: EmployeePerformanceEvaluation[];
    training_enrollments: EmployeeTraining[];
    awards: EmployeeAwardSummary[];
    events: EmployeeEventSummary[];
    offboarding: EmployeeOffboardingSummary | null;
};

/** Top-level extras returned alongside `data` by the employee show endpoint. */
export type EmployeeDetailResponse = {
    data: EmployeeDetail;
};

export type EmployeeStats = {
    total: number;
    active: number;
    regular: number;
    probationary: number;
    on_leave: number;
    new_this_month: number;
    archived: number;
};

export type EmployeeOptions = {
    departments: DepartmentRef[];
    positions: { id: number; title: string; department_id: number | null }[];
    schedules: ScheduleRef[];
    /** The attendance policies an assignment can name. */
    policies: { id: number; name: string }[];
    managers: ManagerRef[];
    users: { id: number; full_name: string; email: string }[];
};

export type EmployeePermissions = {
    create: boolean;
    update: boolean;
    delete: boolean;
    restore: boolean;
    forceDelete: boolean;
    export: boolean;
    manageDocuments: boolean;
    invite: boolean;
};

/**
 * How far a roster line has got towards somebody signing in (ADR 0026):
 * `active` — claimed, `invited` — waiting on them, `none` — nobody asked yet.
 */
export type AppAccess = 'active' | 'invited' | 'none';

// ── App access (ADR 0026) ──────────────────────────────────────────────────

/** A roster line nobody has claimed — the invite backlog, and the pool HR picks
 *  from when approving a join request. */
export type UnlinkedEmployee = {
    id: number;
    full_name: string;
    employee_no: string;
    email: string | null;
    initials: string;
    photo: string | null;
    position: string | null;
    department: string | null;
    app_access: AppAccess;
};

/** An invitation that is still redeemable. */
export type OutstandingInvitation = {
    id: number;
    email: string;
    code: string;
    status: string;
    expires_at: string | null;
    expires_human: string | null;
    created_at: string | null;
    invited_by?: string | null;
    employee: {
        id: number;
        full_name: string;
        employee_no: string;
        initials: string;
        photo: string | null;
        position: string | null;
        department: string | null;
    } | null;
};

/** Somebody who used the company join code and needs to be placed on the roster. */
export type JoinRequest = {
    id: number;
    status: string;
    requested_at: string | null;
    requested_human: string | null;
    user: {
        id: number;
        full_name: string;
        email: string;
        avatar: string | null;
    } | null;
};

export type EmployeeAccessPageProps = {
    requests: JoinRequest[];
    invitations: OutstandingInvitation[];
    unlinked: UnlinkedEmployee[];
    joinCode: { code: string | null; enabled: boolean };
    can: { invite: boolean; manageJoinCode: boolean };
};

export type EmployeesFilters = {
    search: string;
    status: string;
    type: string;
    department: number | null;
    sort: string;
    direction: SortDirection;
    per_page: number;
};

export type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

export type PaginationMeta = {
    current_page: number;
    from: number | null;
    to: number | null;
    last_page: number;
    per_page: number;
    total: number;
    links: PaginationLink[];
};

export type Paginated<T> = {
    data: T[];
    meta: PaginationMeta;
    links: {
        first: string | null;
        last: string | null;
        prev: string | null;
        next: string | null;
    };
};

export type EmployeesPageProps = {
    employees: Paginated<ManagedEmployee>;
    stats: EmployeeStats;
    options: EmployeeOptions;
    can: EmployeePermissions;
    filters: EmployeesFilters;
};

export type BulkEmployeeAction =
    'archive' | 'restore' | 'delete' | 'set-status' | 'invite';
