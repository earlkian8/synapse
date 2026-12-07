import { ArrowDown, ArrowUp, ArrowUpDown } from 'lucide-react';
import { cn } from '@/lib/utils';
import { badgeTone, formatCell } from '../lib';
import type { LayoutSort, ReportColumn, ReportRow } from '../types';

/**
 * The report grid: a dense, bordered, sticky-headed table built for scanning long
 * runs of records. Numeric columns are right-aligned and tabular; badge columns get a
 * tone-coded chip. Designed to read like an ERP register, not a marketing card.
 *
 * The columns are the run's layout (ADR 0114); a heading sorts the whole result
 * by its column — ascending, descending, then the report's own order again.
 */
export function ReportTable({
    columns,
    rows,
    from,
    sort,
    onSort,
}: {
    columns: ReportColumn[];
    rows: ReportRow[];
    from: number;
    sort: LayoutSort | null;
    onSort: (key: string) => void;
}) {
    if (rows.length === 0) {
        return (
            <div className="rounded-lg border border-dashed border-sidebar-border/70 bg-card/50 px-4 py-16 text-center text-sm text-muted-foreground dark:border-sidebar-border">
                No rows match these filters.
            </div>
        );
    }

    return (
        <div className="overflow-x-auto rounded-lg border border-sidebar-border/70 bg-card shadow-sm dark:border-sidebar-border">
            <table className="w-full border-collapse text-[13px]">
                <thead>
                    <tr className="border-b border-border bg-muted/60">
                        <th className="sticky left-0 z-10 w-10 bg-muted/60 px-3 py-2 text-right text-[11px] font-semibold tracking-wide text-muted-foreground tabular-nums">
                            #
                        </th>
                        {columns.map((column) => {
                            const direction =
                                sort?.key === column.key
                                    ? sort.direction
                                    : null;
                            const Icon =
                                direction === 'asc'
                                    ? ArrowUp
                                    : direction === 'desc'
                                      ? ArrowDown
                                      : ArrowUpDown;

                            return (
                                <th
                                    key={column.key}
                                    aria-sort={
                                        direction === 'asc'
                                            ? 'ascending'
                                            : direction === 'desc'
                                              ? 'descending'
                                              : undefined
                                    }
                                    className={cn(
                                        'px-1.5 py-1 text-[11px] font-semibold tracking-wide whitespace-nowrap text-muted-foreground uppercase',
                                        column.align === 'right'
                                            ? 'text-right'
                                            : 'text-left',
                                    )}
                                >
                                    <button
                                        type="button"
                                        onClick={() => onSort(column.key)}
                                        title={`Sort by ${column.label}`}
                                        className={cn(
                                            'group/sort inline-flex items-center gap-1 rounded px-1.5 py-1 uppercase transition-colors hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                            column.align === 'right' &&
                                                'flex-row-reverse',
                                            direction &&
                                                'text-[#0a8f8f] dark:text-[#0ABFBF]',
                                        )}
                                    >
                                        {column.label}
                                        <Icon
                                            className={cn(
                                                'size-3 transition-opacity',
                                                direction
                                                    ? 'opacity-100'
                                                    : 'opacity-0 group-hover/sort:opacity-60 group-focus-visible/sort:opacity-60',
                                            )}
                                        />
                                    </button>
                                </th>
                            );
                        })}
                    </tr>
                </thead>
                <tbody>
                    {rows.map((row, index) => (
                        <tr
                            key={index}
                            className="border-b border-border/60 last:border-0 odd:bg-transparent even:bg-muted/25 hover:bg-muted/50"
                        >
                            <td className="px-3 py-2 text-right text-xs text-muted-foreground/70 tabular-nums">
                                {from + index}
                            </td>
                            {columns.map((column) => (
                                <Cell
                                    key={column.key}
                                    column={column}
                                    row={row}
                                />
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

function Cell({ column, row }: { column: ReportColumn; row: ReportRow }) {
    const raw = row[column.key];
    const value = formatCell(raw, column);

    if (column.type === 'badge' && value !== '—') {
        return (
            <td className="px-3 py-2 whitespace-nowrap">
                <span
                    className={cn(
                        'inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset',
                        badgeTone(value),
                    )}
                >
                    {value}
                </span>
            </td>
        );
    }

    return (
        <td
            className={cn(
                'px-3 py-2 whitespace-nowrap',
                column.align === 'right'
                    ? 'text-right tabular-nums'
                    : 'text-left',
                column.type === 'text' && column.key.includes('description')
                    ? 'max-w-md truncate whitespace-normal'
                    : '',
            )}
        >
            {value}
        </td>
    );
}
