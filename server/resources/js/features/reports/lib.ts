import {
    BarChart3,
    CalendarCheck,
    ClipboardList,
    ScrollText,
    Sparkles,
    Users,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type {
    ActiveReport,
    ExportFormat,
    LayoutSettings,
    PaperSize,
    ReportColumn,
} from './types';

/**
 * Map a badge label to a tone class set. Keyed on the canonical states across the
 * app (employment, leave, recruitment, movement) so a status reads the same colour
 * wherever it appears.
 */
export function badgeTone(value: string): string {
    const v = value.toLowerCase();

    // The predictive reports' tiers and bands, matched whole: "High" is good news
    // for readiness and "High risk" is bad news for attrition.
    const exact: Record<string, 'green' | 'amber' | 'red' | 'slate'> = {
        'high risk': 'red',
        'at watch': 'amber',
        stable: 'green',
        high: 'green',
        medium: 'amber',
        low: 'slate',
        exceeds: 'green',
        'below target': 'amber',
    };

    if (exact[v] === 'slate') {
        return 'bg-slate-500/10 text-slate-600 ring-slate-500/20 dark:text-slate-300';
    }

    const green = [
        'active',
        'approved',
        'hired',
        'completed',
        'present',
        'regular',
        'created',
    ];
    const amber = [
        'pending',
        'late',
        'on leave',
        'probationary',
        'screening',
        'interview',
        'offer',
        'updated',
    ];
    const red = [
        'rejected',
        'absent',
        'terminated',
        'resigned',
        'suspended',
        'separated',
        'cancelled',
        'deleted',
    ];

    if (exact[v] === 'green' || green.some((t) => v.includes(t))) {
        return 'bg-emerald-500/10 text-emerald-700 ring-emerald-500/20 dark:text-emerald-400';
    }

    if (exact[v] === 'red' || red.some((t) => v.includes(t))) {
        return 'bg-rose-500/10 text-rose-700 ring-rose-500/20 dark:text-rose-400';
    }

    if (exact[v] === 'amber' || amber.some((t) => v.includes(t))) {
        return 'bg-amber-500/10 text-amber-700 ring-amber-500/20 dark:text-amber-400';
    }

    return 'bg-[#0ABFBF]/10 text-[#0a8f8f] ring-[#0ABFBF]/20 dark:text-[#0ABFBF]';
}

/** Format a cell value for display. Empty/placeholder values read as an en-dash. */
export function formatCell(
    value: string | number | undefined,
    column: ReportColumn,
): string {
    if (value === undefined || value === null || value === '') {
        return '—';
    }

    if (column.type === 'number' && typeof value === 'number') {
        return value.toLocaleString();
    }

    return String(value);
}

/**
 * The query that reopens the run's layout (ADR 0114): the saved layout by id —
 * or `standard`, when the person has a default to opt out of — and, while it
 * has unsaved changes, the changed layout itself as `view`.
 */
export function layoutParams(active: ActiveReport): Record<string, string> {
    const params: Record<string, string> = {};

    if (active.layout.id) {
        params.layout = active.layout.id;
    } else if (active.default_layout) {
        params.layout = 'standard';
    }

    if (active.layout.modified) {
        params.view = JSON.stringify(active.layout.settings);
    }

    return params;
}

/** Build a download URL for the run: its filters and its layout, in one format. */
export function exportUrl(active: ActiveReport, format: ExportFormat): string {
    const params = new URLSearchParams({ format });

    for (const [name, value] of Object.entries(active.applied)) {
        if (value !== '' && value !== 'all') {
            params.set(name, value);
        }
    }

    for (const [name, value] of Object.entries(layoutParams(active))) {
        params.set(name, value);
    }

    return `/reports/${active.key}/export?${params.toString()}`;
}

/**
 * A layout as the server will keep it: headings trimmed, and a heading that is
 * empty or the report's own stored as none — so comparing two layouts compares
 * what they do, not how they were typed.
 */
export function normalizeLayout(
    settings: LayoutSettings,
    available: ReportColumn[],
): LayoutSettings {
    const own = new Map(available.map((column) => [column.key, column.label]));

    return {
        ...settings,
        title: settings.title.trim(),
        columns: settings.columns.map((column) => {
            const label = column.label?.trim().replace(/\s+/g, ' ') ?? '';

            return {
                key: column.key,
                label:
                    label === '' || label === own.get(column.key)
                        ? null
                        : label,
            };
        }),
    };
}

export function sameLayout(a: LayoutSettings, b: LayoutSettings): boolean {
    return JSON.stringify(a) === JSON.stringify(b);
}

/** The printed page's width and height in millimetres, portrait. */
export const PAPER_SIZES: Record<
    PaperSize,
    { label: string; width: number; height: number }
> = {
    a4: { label: 'A4', width: 210, height: 297 },
    letter: { label: 'Letter', width: 216, height: 279 },
    legal: { label: 'Legal', width: 216, height: 356 },
};

/** Mirrors LayoutSettings::orientation(): `auto` turns landscape past six columns. */
export function pdfOrientation(
    settings: LayoutSettings,
): 'portrait' | 'landscape' {
    if (settings.pdf.orientation !== 'auto') {
        return settings.pdf.orientation;
    }

    return settings.columns.length > 6 ? 'landscape' : 'portrait';
}

/** An icon for a report's section, used on the hub. */
export function groupIcon(group: string): LucideIcon {
    switch (group) {
        case 'Workforce':
            return Users;
        case 'Attendance':
            return CalendarCheck;
        case 'Leave':
            return ClipboardList;
        case 'Recruitment':
            return BarChart3;
        case 'System':
            return ScrollText;
        case 'Analytics':
            return Sparkles;
        default:
            return BarChart3;
    }
}
