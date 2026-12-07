import {
    ArrowDown,
    ArrowDownAZ,
    ArrowUp,
    ArrowUpZA,
    GripVertical,
    Plus,
    RotateCcw,
    X,
} from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { cn } from '@/lib/utils';
import { PAPER_SIZES } from '../lib';
import type {
    ActiveReport,
    LayoutSettings,
    PaperSize,
    PdfOptions,
    ReportColumn,
} from '../types';
import { columnByKey, useLayoutDraft } from '../use-layout-draft';
import type { LayoutDraft } from '../use-layout-draft';
import { LayoutPreview } from './layout-preview';
import { ToggleRow } from './save-layout-dialog';

type Section = 'columns' | 'arrange' | 'files';

/**
 * The layout sheet (ADR 0114): choose a report's columns — its own and its extra
 * fields — put them in order, rename them, sort the rows, title the files and
 * set how the PDF, workbook and CSV are made, watching a miniature of the printed
 * page change as you go. Apply tries the layout out on screen; Save keeps it.
 */
export function LayoutEditor({
    open,
    onOpenChange,
    active,
    onApply,
    onSaveNew,
    onSaveChanges,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    active: ActiveReport;
    onApply: (settings: LayoutSettings) => void;
    onSaveNew: (settings: LayoutSettings) => void;
    onSaveChanges: (settings: LayoutSettings) => void;
}) {
    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent
                side="right"
                className="w-full gap-0 p-0 sm:max-w-4xl"
            >
                <SheetHeader className="border-b border-border px-6 py-4">
                    <SheetTitle>Customize layout</SheetTitle>
                    <SheetDescription>
                        Choose what {active.name} shows and how its PDF, Excel
                        and CSV files come out. Totals and charts always count
                        every row.
                    </SheetDescription>
                </SheetHeader>

                {open && (
                    <EditorBody
                        active={active}
                        onApply={onApply}
                        onSaveNew={onSaveNew}
                        onSaveChanges={onSaveChanges}
                        onCancel={() => onOpenChange(false)}
                    />
                )}
            </SheetContent>
        </Sheet>
    );
}

function EditorBody({
    active,
    onApply,
    onSaveNew,
    onSaveChanges,
    onCancel,
}: {
    active: ActiveReport;
    onApply: (settings: LayoutSettings) => void;
    onSaveNew: (settings: LayoutSettings) => void;
    onSaveChanges: (settings: LayoutSettings) => void;
    onCancel: () => void;
}) {
    const draft = useLayoutDraft(active.layout.settings);
    const [section, setSection] = useState<Section>('columns');
    const empty = draft.draft.columns.length === 0;
    const canSaveChanges = active.layout.id !== null && active.layout.can_edit;

    return (
        <>
            <div className="grid min-h-0 flex-1 overflow-y-auto lg:grid-cols-[minmax(0,1fr)_24rem] lg:overflow-hidden">
                <div className="flex min-h-0 flex-col gap-5 px-6 py-5 lg:overflow-y-auto">
                    <ToggleGroup
                        type="single"
                        variant="outline"
                        size="sm"
                        value={section}
                        onValueChange={(value) =>
                            value && setSection(value as Section)
                        }
                        className="self-start"
                        aria-label="Layout settings"
                    >
                        <ToggleGroupItem value="columns" className="px-3">
                            Columns
                        </ToggleGroupItem>
                        <ToggleGroupItem value="arrange" className="px-3">
                            Sort and title
                        </ToggleGroupItem>
                        <ToggleGroupItem value="files" className="px-3">
                            File options
                        </ToggleGroupItem>
                    </ToggleGroup>

                    {section === 'columns' && (
                        <ColumnsSection active={active} draft={draft} />
                    )}
                    {section === 'arrange' && (
                        <ArrangeSection active={active} draft={draft} />
                    )}
                    {section === 'files' && <FilesSection draft={draft} />}
                </div>

                <aside className="order-first border-b border-border bg-muted/30 px-6 py-5 lg:order-none lg:border-b-0 lg:border-l">
                    <LayoutPreview
                        settings={draft.draft}
                        available={active.available_columns}
                        reportName={active.name}
                        hasCharts={active.charts.length > 0}
                        hasSummary={active.summary.length > 0}
                    />
                </aside>
            </div>

            <SheetFooter className="flex-row flex-wrap items-center justify-end gap-2 border-t border-border px-6 py-3">
                {empty && (
                    <p className="mr-auto text-xs text-destructive">
                        Add at least one column.
                    </p>
                )}
                <Button variant="ghost" onClick={onCancel}>
                    Cancel
                </Button>
                <Button
                    variant="outline"
                    disabled={empty}
                    onClick={() => onApply(draft.draft)}
                >
                    Apply without saving
                </Button>
                <Button
                    variant={canSaveChanges ? 'outline' : 'default'}
                    disabled={empty}
                    onClick={() => onSaveNew(draft.draft)}
                >
                    Save as new layout…
                </Button>
                {canSaveChanges && (
                    <Button
                        disabled={empty}
                        onClick={() => onSaveChanges(draft.draft)}
                    >
                        Save to “{active.layout.name}”
                    </Button>
                )}
            </SheetFooter>
        </>
    );
}

// ── Columns ─────────────────────────────────────────────────────────────────

function ColumnsSection({
    active,
    draft,
}: {
    active: ActiveReport;
    draft: LayoutDraft;
}) {
    const [dragging, setDragging] = useState<number | null>(null);
    const [over, setOver] = useState<number | null>(null);
    const { columns } = draft.draft;

    const standardKeys = new Set(
        active.standard_layout.columns.map((column) => column.key),
    );
    const hidden = active.available_columns.filter(
        (column) => !draft.shownKeys.has(column.key),
    );
    const hiddenOwn = hidden.filter((column) => standardKeys.has(column.key));
    const hiddenExtra = hidden.filter(
        (column) => !standardKeys.has(column.key),
    );

    const drop = (index: number) => {
        if (dragging !== null) {
            draft.move(dragging, index);
        }

        setDragging(null);
        setOver(null);
    };

    return (
        <div className="flex flex-col gap-6">
            <section className="flex flex-col gap-2">
                <div className="flex items-baseline justify-between gap-3">
                    <h3 className="text-sm font-semibold">
                        Shown, in this order
                    </h3>
                    <Button
                        variant="ghost"
                        size="sm"
                        className="h-7 text-xs text-muted-foreground"
                        onClick={() =>
                            draft.resetColumns(active.standard_layout)
                        }
                    >
                        <RotateCcw className="size-3.5" />
                        Use the report’s columns
                    </Button>
                </div>
                <p className="text-xs text-muted-foreground">
                    Drag to reorder. Type over a heading to rename it in this
                    layout; leave it blank to keep the report’s name.
                </p>

                {columns.length === 0 ? (
                    <p className="rounded-lg border border-dashed border-border px-4 py-6 text-center text-sm text-muted-foreground">
                        No columns yet. Add one from below.
                    </p>
                ) : (
                    <ol className="flex flex-col overflow-hidden rounded-lg border border-border">
                        {columns.map((column, index) => {
                            const definition = columnByKey(
                                active.available_columns,
                                column.key,
                            );
                            const own = definition?.label ?? column.key;
                            const sorted =
                                draft.draft.sort?.key === column.key
                                    ? draft.draft.sort.direction
                                    : null;

                            return (
                                <li
                                    key={column.key}
                                    onDragOver={(event) => {
                                        event.preventDefault();
                                        setOver(index);
                                    }}
                                    onDrop={(event) => {
                                        event.preventDefault();
                                        drop(index);
                                    }}
                                    className={cn(
                                        'group flex items-center gap-2 border-b border-border bg-card px-2 py-1.5 last:border-b-0',
                                        dragging === index && 'opacity-40',
                                        over === index &&
                                            dragging !== null &&
                                            dragging !== index &&
                                            'shadow-[inset_0_2px_0_0_#0ABFBF]',
                                    )}
                                >
                                    <span
                                        draggable
                                        onDragStart={(event) => {
                                            setDragging(index);
                                            event.dataTransfer.effectAllowed =
                                                'move';
                                            const row =
                                                event.currentTarget.closest(
                                                    'li',
                                                );

                                            if (row) {
                                                event.dataTransfer.setDragImage(
                                                    row,
                                                    16,
                                                    16,
                                                );
                                            }
                                        }}
                                        onDragEnd={() => {
                                            setDragging(null);
                                            setOver(null);
                                        }}
                                        className="flex cursor-grab touch-none items-center text-muted-foreground/60 hover:text-foreground active:cursor-grabbing"
                                        aria-hidden
                                    >
                                        <GripVertical className="size-4" />
                                    </span>
                                    <span className="w-5 shrink-0 text-right text-xs text-muted-foreground tabular-nums">
                                        {index + 1}
                                    </span>
                                    <div className="flex min-w-0 flex-1 flex-col">
                                        <Input
                                            value={column.label ?? ''}
                                            placeholder={own}
                                            maxLength={60}
                                            aria-label={`Heading for ${own}`}
                                            onChange={(event) =>
                                                draft.rename(
                                                    column.key,
                                                    event.target.value,
                                                )
                                            }
                                            className="h-8 border-transparent bg-transparent px-2 shadow-none hover:border-border focus-visible:border-ring"
                                        />
                                        {column.label?.trim() &&
                                            column.label.trim() !== own && (
                                                <span className="px-2 text-[11px] text-muted-foreground">
                                                    The report calls it {own}
                                                </span>
                                            )}
                                    </div>
                                    {definition?.optional && (
                                        <span className="hidden rounded-full bg-[#0ABFBF]/10 px-2 py-0.5 text-[11px] text-[#0a8f8f] sm:inline dark:text-[#0ABFBF]">
                                            Extra
                                        </span>
                                    )}
                                    {sorted && (
                                        <span
                                            className="text-[#0a8f8f] dark:text-[#0ABFBF]"
                                            title={
                                                sorted === 'asc'
                                                    ? 'Sorted ascending'
                                                    : 'Sorted descending'
                                            }
                                        >
                                            {sorted === 'asc' ? (
                                                <ArrowDownAZ className="size-4" />
                                            ) : (
                                                <ArrowUpZA className="size-4" />
                                            )}
                                        </span>
                                    )}
                                    <div className="flex items-center">
                                        <IconButton
                                            label={`Move ${own} up`}
                                            disabled={index === 0}
                                            onClick={() =>
                                                draft.move(index, index - 1)
                                            }
                                        >
                                            <ArrowUp className="size-3.5" />
                                        </IconButton>
                                        <IconButton
                                            label={`Move ${own} down`}
                                            disabled={
                                                index === columns.length - 1
                                            }
                                            onClick={() =>
                                                draft.move(index, index + 1)
                                            }
                                        >
                                            <ArrowDown className="size-3.5" />
                                        </IconButton>
                                        <IconButton
                                            label={`Remove ${own}`}
                                            disabled={columns.length === 1}
                                            onClick={() =>
                                                draft.remove(column.key)
                                            }
                                        >
                                            <X className="size-3.5" />
                                        </IconButton>
                                    </div>
                                </li>
                            );
                        })}
                    </ol>
                )}
            </section>

            {hiddenOwn.length > 0 && (
                <AddColumns
                    title="More from this report"
                    columns={hiddenOwn}
                    onAdd={draft.add}
                />
            )}
            {hiddenExtra.length > 0 && (
                <AddColumns
                    title="Extra fields"
                    description="Not shown until you add them. Pay, government numbers, bank details, home address and birth date are never available in reports."
                    columns={hiddenExtra}
                    onAdd={draft.add}
                />
            )}
        </div>
    );
}

function AddColumns({
    title,
    description,
    columns,
    onAdd,
}: {
    title: string;
    description?: string;
    columns: ReportColumn[];
    onAdd: (key: string) => void;
}) {
    return (
        <section className="flex flex-col gap-2">
            <h3 className="text-sm font-semibold">{title}</h3>
            {description && (
                <p className="text-xs text-muted-foreground">{description}</p>
            )}
            <div className="flex flex-wrap gap-1.5">
                {columns.map((column) => (
                    <button
                        key={column.key}
                        type="button"
                        onClick={() => onAdd(column.key)}
                        className="inline-flex items-center gap-1 rounded-full border border-dashed border-border px-2.5 py-1 text-xs text-foreground/80 transition-colors hover:border-[#0ABFBF] hover:bg-[#0ABFBF]/5 hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        <Plus className="size-3" />
                        {column.label}
                    </button>
                ))}
            </div>
        </section>
    );
}

function IconButton({
    label,
    disabled,
    onClick,
    children,
}: {
    label: string;
    disabled?: boolean;
    onClick: () => void;
    children: React.ReactNode;
}) {
    return (
        <Button
            type="button"
            variant="ghost"
            size="icon"
            className="size-7 text-muted-foreground"
            aria-label={label}
            title={label}
            disabled={disabled}
            onClick={onClick}
        >
            {children}
        </Button>
    );
}

// ── Sort and title ──────────────────────────────────────────────────────────

const NATURAL_ORDER = '__report__';

function ArrangeSection({
    active,
    draft,
}: {
    active: ActiveReport;
    draft: LayoutDraft;
}) {
    const { sort, title, columns } = draft.draft;

    return (
        <div className="flex flex-col gap-6">
            <section className="flex flex-col gap-1.5">
                <Label htmlFor="layout-title" className="text-sm font-semibold">
                    Title
                </Label>
                <Input
                    id="layout-title"
                    value={title}
                    maxLength={100}
                    placeholder={active.name}
                    onChange={(event) => draft.setTitle(event.target.value)}
                />
                <p className="text-xs text-muted-foreground">
                    Heads the PDF, names the Excel sheet and starts the file
                    name. Leave it blank to use the report’s name.
                </p>
            </section>

            <section className="flex flex-col gap-1.5">
                <Label className="text-sm font-semibold">Sort rows by</Label>
                <div className="flex flex-wrap items-center gap-2">
                    <Select
                        value={sort?.key ?? NATURAL_ORDER}
                        onValueChange={(value) =>
                            draft.setSort(
                                value === NATURAL_ORDER
                                    ? null
                                    : {
                                          key: value,
                                          direction: sort?.direction ?? 'asc',
                                      },
                            )
                        }
                    >
                        <SelectTrigger className="h-9 w-60">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={NATURAL_ORDER}>
                                The report’s own order
                            </SelectItem>
                            {columns.map((column) => (
                                <SelectItem key={column.key} value={column.key}>
                                    {column.label?.trim() ||
                                        columnByKey(
                                            active.available_columns,
                                            column.key,
                                        )?.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    {sort && (
                        <ToggleGroup
                            type="single"
                            variant="outline"
                            size="sm"
                            value={sort.direction}
                            onValueChange={(value) =>
                                value &&
                                draft.setSort({
                                    key: sort.key,
                                    direction: value as 'asc' | 'desc',
                                })
                            }
                            aria-label="Sort direction"
                        >
                            <ToggleGroupItem
                                value="asc"
                                className="gap-1.5 px-3"
                            >
                                <ArrowDownAZ className="size-4" />
                                Ascending
                            </ToggleGroupItem>
                            <ToggleGroupItem
                                value="desc"
                                className="gap-1.5 px-3"
                            >
                                <ArrowUpZA className="size-4" />
                                Descending
                            </ToggleGroupItem>
                        </ToggleGroup>
                    )}
                </div>
                <p className="text-xs text-muted-foreground">
                    Empty cells always come last. You can also sort by clicking
                    a column heading in the table.
                </p>
            </section>
        </div>
    );
}

// ── Files ───────────────────────────────────────────────────────────────────

const PDF_PARTS: {
    key: keyof PdfOptions;
    label: string;
    description: string;
}[] = [
    {
        key: 'letterhead',
        label: 'Company letterhead',
        description: 'Logo, name and address from the company profile.',
    },
    {
        key: 'filters',
        label: 'What it covers',
        description:
            'The filters, the row count, and who generated it and when.',
    },
    {
        key: 'summary',
        label: 'Totals',
        description: 'The figures shown above the table.',
    },
    {
        key: 'charts',
        label: 'Charts',
        description: 'The report’s breakdowns, drawn as bars.',
    },
    {
        key: 'row_numbers',
        label: 'Row numbers',
        description: 'A # column down the left.',
    },
    {
        key: 'page_numbers',
        label: 'Page numbers',
        description: '“Page 2 of 5” in every footer.',
    },
    {
        key: 'signature',
        label: 'Signature lines',
        description:
            'Prepared by you, noted by the company’s signatory, at the end.',
    },
];

function FilesSection({ draft }: { draft: LayoutDraft }) {
    const { pdf, csv, excel } = draft.draft;

    return (
        <div className="flex flex-col gap-7">
            <section className="flex flex-col gap-4">
                <h3 className="text-sm font-semibold">PDF</h3>
                <div className="flex flex-wrap gap-6">
                    <Choice label="Paper">
                        <ToggleGroup
                            type="single"
                            variant="outline"
                            size="sm"
                            value={pdf.paper}
                            onValueChange={(value) =>
                                value &&
                                draft.setPdf('paper', value as PaperSize)
                            }
                            aria-label="Paper"
                        >
                            {(Object.keys(PAPER_SIZES) as PaperSize[]).map(
                                (paper) => (
                                    <ToggleGroupItem
                                        key={paper}
                                        value={paper}
                                        className="px-3"
                                    >
                                        {PAPER_SIZES[paper].label}
                                    </ToggleGroupItem>
                                ),
                            )}
                        </ToggleGroup>
                    </Choice>
                    <Choice label="Orientation">
                        <ToggleGroup
                            type="single"
                            variant="outline"
                            size="sm"
                            value={pdf.orientation}
                            onValueChange={(value) =>
                                value &&
                                draft.setPdf(
                                    'orientation',
                                    value as PdfOptions['orientation'],
                                )
                            }
                            aria-label="Orientation"
                        >
                            <ToggleGroupItem value="auto" className="px-3">
                                Fit columns
                            </ToggleGroupItem>
                            <ToggleGroupItem value="portrait" className="px-3">
                                Portrait
                            </ToggleGroupItem>
                            <ToggleGroupItem value="landscape" className="px-3">
                                Landscape
                            </ToggleGroupItem>
                        </ToggleGroup>
                    </Choice>
                </div>
                <div className="grid gap-x-8 gap-y-4 sm:grid-cols-2">
                    {PDF_PARTS.map((part) => (
                        <ToggleRow
                            key={part.key}
                            id={`pdf-${part.key}`}
                            label={part.label}
                            description={part.description}
                            checked={Boolean(pdf[part.key])}
                            onChange={(checked) =>
                                draft.setPdf(part.key, checked as never)
                            }
                        />
                    ))}
                </div>
            </section>

            <section className="flex flex-col gap-4 border-t border-border pt-6">
                <h3 className="text-sm font-semibold">Excel</h3>
                <ToggleRow
                    id="excel-about"
                    label="About sheet"
                    description="A second sheet with the filters, totals and chart figures. The table is always the first sheet, with typed numbers and dates, a frozen header and filter buttons."
                    checked={excel.about_sheet}
                    onChange={draft.setAboutSheet}
                />
            </section>

            <section className="flex flex-col gap-4 border-t border-border pt-6">
                <h3 className="text-sm font-semibold">CSV</h3>
                <Choice label="Separator">
                    <ToggleGroup
                        type="single"
                        variant="outline"
                        size="sm"
                        value={csv.delimiter}
                        onValueChange={(value) =>
                            value &&
                            draft.setCsv(
                                'delimiter',
                                value as typeof csv.delimiter,
                            )
                        }
                        aria-label="Separator"
                    >
                        <ToggleGroupItem value="comma" className="px-3">
                            Comma
                        </ToggleGroupItem>
                        <ToggleGroupItem value="semicolon" className="px-3">
                            Semicolon
                        </ToggleGroupItem>
                        <ToggleGroupItem value="tab" className="px-3">
                            Tab
                        </ToggleGroupItem>
                    </ToggleGroup>
                </Choice>
                <ToggleRow
                    id="csv-bom"
                    label="Open correctly in Excel"
                    description="Marks the file as UTF-8 so names like Peñaflor stay intact. Turn it off for systems that reject the mark."
                    checked={csv.bom}
                    onChange={(checked) => draft.setCsv('bom', checked)}
                />
            </section>
        </div>
    );
}

function Choice({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <div className="flex flex-col gap-1.5">
            <span className="text-xs text-muted-foreground">{label}</span>
            {children}
        </div>
    );
}
