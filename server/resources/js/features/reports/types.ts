/** Shapes for the Reports analytics workspace (see App\Support\Reports + ReportController). */

export type FilterOption = { value: string; label: string };

export type ReportFilter = {
    key: string;
    type: 'select' | 'daterange' | 'month' | 'search';
    label: string;
    options?: FilterOption[];
    default?: string | { start: string; end: string };
    placeholder?: string;
};

export type ReportColumn = {
    key: string;
    label: string;
    align?: 'left' | 'right';
    type?: 'text' | 'number' | 'date' | 'badge';
    /** An extra a layout may add; not shown until chosen (ADR 0114). */
    optional?: boolean;
};

/** One column of a layout: a null label is the report's own heading. */
export type LayoutColumn = { key: string; label: string | null };

export type LayoutSort = { key: string; direction: 'asc' | 'desc' };

export type PaperSize = 'a4' | 'letter' | 'legal';

export type PdfOptions = {
    paper: PaperSize;
    orientation: 'auto' | 'portrait' | 'landscape';
    letterhead: boolean;
    filters: boolean;
    summary: boolean;
    charts: boolean;
    row_numbers: boolean;
    page_numbers: boolean;
    signature: boolean;
};

export type CsvOptions = {
    delimiter: 'comma' | 'semicolon' | 'tab';
    bom: boolean;
};

/** How a report is laid out — read through App\Support\Reports\Layouts\LayoutSettings. */
export type LayoutSettings = {
    columns: LayoutColumn[];
    sort: LayoutSort | null;
    title: string;
    pdf: PdfOptions;
    csv: CsvOptions;
    excel: { about_sheet: boolean };
};

/** The layout the run on screen uses, and the saved one it starts from (if any). */
export type CurrentLayout = {
    id: string | null;
    name: string | null;
    shared: boolean;
    can_edit: boolean;
    /** Changed since it was saved (or from standard) and not kept yet. */
    modified: boolean;
    settings: LayoutSettings;
};

export type SavedLayout = {
    id: string;
    name: string;
    shared: boolean;
    mine: boolean;
    owner: string | null;
    can_edit: boolean;
    is_default: boolean;
};

export type ExportFormat = 'pdf' | 'xlsx' | 'csv';

export type SummaryStat = { label: string; value: string };

export type ChartPoint = { label: string; value: number };

export type ChartSpec = {
    type: 'donut' | 'bars';
    title: string;
    segments?: ChartPoint[];
    bars?: ChartPoint[];
};

export type MlSignal = {
    key: string;
    label: string;
    tone: 'rose' | 'teal' | 'amber';
    href: string;
    value: string;
    detail: string;
    breakdown: Record<string, number>;
};

export type Insights = {
    available: boolean;
    reason?: string;
    retryable?: boolean;
    headline?: string;
    whats_happening?: string;
    what_happened?: string;
    why?: string;
    recommendations?: string[];
    generated_at?: string;
};

export type Paginator = {
    current_page: number;
    last_page: number;
    per_page: number;
    from: number;
    to: number;
    total: number;
};

export type ReportRow = Record<string, string | number>;

export type ReportListItem = {
    key: string;
    name: string;
    description: string;
    group: string;
};

export type ActiveReport = {
    key: string;
    name: string;
    description: string;
    group: string;
    filters: ReportFilter[];
    /** The layout's columns, in order, under its headings. */
    columns: ReportColumn[];
    /** Every column the report has, its extras included. */
    available_columns: ReportColumn[];
    layout: CurrentLayout;
    standard_layout: LayoutSettings;
    layouts: SavedLayout[];
    default_layout: string | null;
    can_share_layouts: boolean;
    pdf_row_limit: number;
    applied: Record<string, string>;
    rows: ReportRow[];
    summary: SummaryStat[];
    charts: ChartSpec[];
    signals: MlSignal[];
    ai_enabled: boolean;
    meta: Paginator;
};

export type ReportsWorkspaceProps = {
    reports: ReportListItem[];
    active: ActiveReport | null;
};
