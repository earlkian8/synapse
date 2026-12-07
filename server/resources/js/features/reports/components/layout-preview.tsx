import { cn } from '@/lib/utils';
import { PAPER_SIZES, pdfOrientation } from '../lib';
import type { LayoutSettings, ReportColumn } from '../types';
import { columnByKey } from '../use-layout-draft';

/** How many make-believe rows the page shows. */
const ROWS = 16;

/**
 * A miniature of the PDF the layout prints (ADR 0114): the page at its real
 * proportions, turned as the layout turns it, with the letterhead, the filters
 * line, the totals, the charts, the columns — at their share of the width, under
 * their headings — the page number and the signatures, each only when chosen.
 * It answers "how will this print?" before anything is downloaded.
 *
 * Paper stays white in dark mode: it is a picture of a sheet of paper.
 */
export function LayoutPreview({
    settings,
    available,
    reportName,
    hasCharts,
    hasSummary,
}: {
    settings: LayoutSettings;
    available: ReportColumn[];
    reportName: string;
    hasCharts: boolean;
    hasSummary: boolean;
}) {
    const paper = PAPER_SIZES[settings.pdf.paper];
    const orientation = pdfOrientation(settings);
    const landscape = orientation === 'landscape';
    const pdf = settings.pdf;

    const columns = settings.columns.map((column) => {
        const definition = columnByKey(available, column.key);
        const label = column.label?.trim() || definition?.label || column.key;

        return {
            key: column.key,
            label,
            right: definition?.align === 'right',
            weight: Math.min(
                36,
                Math.max(5, label.length, typicalLength(definition?.type)),
            ),
        };
    });
    const totalWeight = columns.reduce((sum, c) => sum + c.weight, 0) || 1;

    return (
        <figure className="flex flex-col items-center gap-3">
            <div className="flex h-[20rem] w-full items-center justify-center rounded-lg bg-[repeating-linear-gradient(135deg,transparent_0_6px,rgb(148_163_184/0.08)_6px_7px)] p-4">
                <div
                    aria-hidden
                    className="flex max-h-full max-w-full flex-col overflow-hidden bg-white text-[#0F2044] shadow-[0_1px_2px_rgb(15_32_68/0.12),0_8px_24px_-6px_rgb(15_32_68/0.25)] ring-1 ring-black/5 transition-[aspect-ratio,width] duration-300 motion-reduce:transition-none"
                    style={{
                        aspectRatio: landscape
                            ? `${paper.height} / ${paper.width}`
                            : `${paper.width} / ${paper.height}`,
                        width: landscape ? '100%' : 'auto',
                        height: landscape ? 'auto' : '100%',
                        padding: '5% 4.5% 4%',
                    }}
                >
                    {pdf.letterhead && (
                        <div className="mb-[3%] flex items-center gap-1 border-b-[1.5px] border-[#0ABFBF] pb-[2%]">
                            <span className="size-2 rounded-[1px] bg-[#0F2044]/80" />
                            <span className="h-[3px] w-1/4 rounded-full bg-[#0F2044]/70" />
                        </div>
                    )}

                    <p className="truncate font-serif text-[7px] leading-tight font-bold">
                        {settings.title.trim() || reportName}
                    </p>

                    {pdf.filters && (
                        <div className="mt-[2%] flex gap-2">
                            {[0.16, 0.12, 0.1, 0.22].map((width, index) => (
                                <span
                                    key={index}
                                    className="h-[2px] rounded-full bg-slate-300"
                                    style={{ width: `${width * 100}%` }}
                                />
                            ))}
                        </div>
                    )}

                    {pdf.summary && hasSummary && (
                        <div className="mt-[3%] flex h-[6%] min-h-2 items-center gap-3 border-l-2 border-[#0ABFBF] bg-[#eef9f9] px-1.5">
                            <span className="h-[3px] w-[8%] rounded-full bg-[#0F2044]/70" />
                            <span className="h-[3px] w-[6%] rounded-full bg-[#0F2044]/70" />
                        </div>
                    )}

                    {pdf.charts && hasCharts && (
                        <div className="mt-[3%] grid grid-cols-2 gap-2">
                            {[0, 1].map((chart) => (
                                <div
                                    key={chart}
                                    className="flex flex-col gap-[2px]"
                                >
                                    {[0.9, 0.6, 0.35].map((width, index) => (
                                        <span
                                            key={index}
                                            className="h-[2px] rounded-full bg-[#0ABFBF]"
                                            style={{
                                                width: `${width * (chart ? 0.8 : 1) * 100}%`,
                                                opacity: 1 - index * 0.2,
                                            }}
                                        />
                                    ))}
                                </div>
                            ))}
                        </div>
                    )}

                    <div className="mt-[3%] flex min-h-0 flex-1 flex-col overflow-hidden">
                        <div className="flex items-end gap-[2px] border-b border-[#0F2044] pb-[2px]">
                            {pdf.row_numbers && (
                                <span className="w-[3%] shrink-0" />
                            )}
                            {columns.map((column) => (
                                <span
                                    key={column.key}
                                    className={cn(
                                        'truncate text-[4.5px] leading-none font-bold',
                                        column.right && 'text-right',
                                    )}
                                    style={{
                                        width: `${(column.weight / totalWeight) * 100}%`,
                                    }}
                                >
                                    {column.label}
                                </span>
                            ))}
                        </div>
                        {Array.from({ length: ROWS }, (_, row) => (
                            <div
                                key={row}
                                className={cn(
                                    'flex items-center gap-[2px] border-b border-slate-200 py-[2.5px]',
                                    row % 2 === 1 && 'bg-slate-50',
                                )}
                            >
                                {pdf.row_numbers && (
                                    <span className="flex w-[3%] shrink-0 justify-end">
                                        <span className="h-[2px] w-1/2 rounded-full bg-slate-300" />
                                    </span>
                                )}
                                {columns.map((column, index) => (
                                    <span
                                        key={column.key}
                                        className={cn(
                                            'flex',
                                            column.right && 'justify-end',
                                        )}
                                        style={{
                                            width: `${(column.weight / totalWeight) * 100}%`,
                                        }}
                                    >
                                        <span
                                            className="h-[2px] rounded-full bg-slate-400/70"
                                            style={{
                                                width: `${fill(row, index)}%`,
                                            }}
                                        />
                                    </span>
                                ))}
                            </div>
                        ))}
                    </div>

                    {pdf.signature && (
                        <div className="mt-[3%] grid grid-cols-2 gap-[10%] pr-[10%]">
                            <span className="border-t border-[#0F2044]/70" />
                            <span className="border-t border-[#0F2044]/70" />
                        </div>
                    )}

                    {pdf.page_numbers && (
                        <div className="mt-[3%] flex justify-between text-[4px] leading-none text-slate-400">
                            <span className="h-[2px] w-1/3 rounded-full bg-slate-200" />
                            <span>Page 1 of 3</span>
                        </div>
                    )}
                </div>
            </div>
            <figcaption className="text-xs text-muted-foreground">
                {paper.label} {orientation}, {columns.length}{' '}
                {columns.length === 1 ? 'column' : 'columns'}
                {pdf.orientation === 'auto' && landscape
                    ? ' (turned to fit them)'
                    : ''}
            </figcaption>
        </figure>
    );
}

/** A typical cell's length for a column type, so a date column gets a date's room. */
function typicalLength(type: ReportColumn['type']): number {
    switch (type) {
        case 'date':
            return 10;
        case 'number':
            return 6;
        case 'badge':
            return 9;
        default:
            return 14;
    }
}

/** How full a make-believe cell is: varied, but the same on every render. */
function fill(row: number, column: number): number {
    return 35 + (((row + 3) * 37 + (column + 1) * 53) % 55);
}
