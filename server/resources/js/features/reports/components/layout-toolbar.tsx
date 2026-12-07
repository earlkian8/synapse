import {
    Check,
    ChevronDown,
    Download,
    FileSpreadsheet,
    FileText,
    Pencil,
    Pin,
    PinOff,
    Printer,
    Save,
    SlidersHorizontal,
    Table2,
    Trash2,
    Undo2,
    Users,
} from 'lucide-react';
import { useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { exportUrl } from '../lib';
import type { ActiveReport, LayoutSettings, SavedLayout } from '../types';
import type { LayoutActions } from '../use-layout-actions';
import { LayoutEditor } from './layout-editor';
import { SaveLayoutDialog } from './save-layout-dialog';

type Dialog =
    | { kind: 'save'; settings: LayoutSettings }
    | { kind: 'details' }
    | { kind: 'remove' }
    | null;

/**
 * The report's layout controls (ADR 0114): which layout the run is on, with the
 * saved ones to switch to and what can be done with the current one; the sheet
 * to customise it; and the downloads, which follow it.
 */
export function LayoutToolbar({
    active,
    actions,
}: {
    active: ActiveReport;
    actions: LayoutActions;
}) {
    const [editing, setEditing] = useState(false);
    const [dialog, setDialog] = useState<Dialog>(null);
    const { layout } = active;

    const close = () => {
        setDialog(null);
        actions.clearErrors();
    };

    return (
        <>
            <div className="flex flex-wrap items-center gap-2">
                <LayoutMenu
                    active={active}
                    actions={actions}
                    onCustomize={() => setEditing(true)}
                    onSave={() =>
                        setDialog({ kind: 'save', settings: layout.settings })
                    }
                    onDetails={() => setDialog({ kind: 'details' })}
                    onRemove={() => setDialog({ kind: 'remove' })}
                />
                <Button
                    variant="outline"
                    size="sm"
                    onClick={() => setEditing(true)}
                >
                    <SlidersHorizontal className="size-4" />
                    Customize
                </Button>
                <DownloadMenu active={active} />
            </div>

            <LayoutEditor
                open={editing}
                onOpenChange={setEditing}
                active={active}
                onApply={(settings) => {
                    setEditing(false);
                    actions.apply(settings);
                }}
                onSaveNew={(settings) => {
                    setEditing(false);
                    setDialog({ kind: 'save', settings });
                }}
                onSaveChanges={(settings) =>
                    actions.saveChanges(settings, () => setEditing(false))
                }
            />

            <SaveLayoutDialog
                open={dialog?.kind === 'save' || dialog?.kind === 'details'}
                onOpenChange={(open) => !open && close()}
                mode={dialog?.kind === 'details' ? 'edit' : 'create'}
                reportName={active.name}
                initial={
                    dialog?.kind === 'details'
                        ? {
                              name: layout.name ?? '',
                              shared: layout.shared,
                              makeDefault: false,
                          }
                        : { name: '', shared: false, makeDefault: false }
                }
                canShare={active.can_share_layouts}
                processing={actions.processing}
                errors={actions.errors}
                onSubmit={(meta) => {
                    if (dialog?.kind === 'save') {
                        actions.saveNew(dialog.settings, meta, close);
                    } else {
                        actions.updateMeta(meta, close);
                    }
                }}
            />

            <ConfirmDialog
                open={dialog?.kind === 'remove'}
                onOpenChange={(open) => !open && close()}
                title={`Remove “${layout.name}”?`}
                description={
                    layout.shared
                        ? 'It is shared with the company, so it goes for everyone who uses it. Anyone who opens the report on it goes back to their standard layout.'
                        : 'The report goes back to its standard layout. Your filters stay as they are.'
                }
                confirmLabel="Remove layout"
                destructive
                processing={actions.processing}
                onConfirm={() => actions.remove(close)}
            />
        </>
    );
}

function LayoutMenu({
    active,
    actions,
    onCustomize,
    onSave,
    onDetails,
    onRemove,
}: {
    active: ActiveReport;
    actions: LayoutActions;
    onCustomize: () => void;
    onSave: () => void;
    onDetails: () => void;
    onRemove: () => void;
}) {
    const { layout, layouts, default_layout: defaultId } = active;
    const mine = layouts.filter((saved) => saved.mine);
    const shared = layouts.filter((saved) => !saved.mine);
    const isDefault = (layout.id ?? null) === defaultId;

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button variant="outline" size="sm" className="max-w-72">
                    <Table2 className="size-4" />
                    <span className="truncate">
                        {layout.name ?? 'Standard layout'}
                    </span>
                    {layout.modified && (
                        <span
                            className="size-1.5 shrink-0 rounded-full bg-amber-500"
                            aria-label="Unsaved changes"
                            title="Unsaved changes"
                        />
                    )}
                    <ChevronDown className="size-3.5 opacity-60" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start" className="w-72">
                {layout.modified && (
                    <>
                        <DropdownMenuLabel className="text-xs font-normal text-muted-foreground">
                            This view has unsaved changes.
                        </DropdownMenuLabel>
                        {layout.id && layout.can_edit && (
                            <DropdownMenuItem
                                onSelect={() =>
                                    actions.saveChanges(layout.settings)
                                }
                            >
                                <Save className="size-4" />
                                Save to “{layout.name}”
                            </DropdownMenuItem>
                        )}
                        <DropdownMenuItem onSelect={onSave}>
                            <Save className="size-4" />
                            Save as new layout…
                        </DropdownMenuItem>
                        <DropdownMenuItem onSelect={actions.discard}>
                            <Undo2 className="size-4" />
                            Discard changes
                        </DropdownMenuItem>
                        <DropdownMenuSeparator />
                    </>
                )}

                <DropdownMenuGroup>
                    <LayoutItem
                        name="Standard layout"
                        hint="The report’s own columns"
                        current={layout.id === null && !layout.modified}
                        isDefault={defaultId === null && layouts.length > 0}
                        onSelect={() => actions.switchTo(null)}
                    />
                </DropdownMenuGroup>

                {mine.length > 0 && (
                    <LayoutGroup
                        title="Your layouts"
                        layouts={mine}
                        currentId={layout.modified ? null : layout.id}
                        onSelect={actions.switchTo}
                    />
                )}
                {shared.length > 0 && (
                    <LayoutGroup
                        title="Shared with the company"
                        layouts={shared}
                        currentId={layout.modified ? null : layout.id}
                        onSelect={actions.switchTo}
                    />
                )}

                <DropdownMenuSeparator />
                <DropdownMenuItem onSelect={onCustomize}>
                    <SlidersHorizontal className="size-4" />
                    Customize…
                </DropdownMenuItem>
                {!layout.modified && (
                    <DropdownMenuItem onSelect={onSave}>
                        <Save className="size-4" />
                        Save as new layout…
                    </DropdownMenuItem>
                )}
                {!isDefault && !layout.modified && (
                    <DropdownMenuItem
                        onSelect={() => actions.setDefault(layout.id)}
                    >
                        <Pin className="size-4" />
                        Open this report on{' '}
                        {layout.id ? 'this layout' : 'the standard layout'}
                    </DropdownMenuItem>
                )}
                {isDefault && layout.id && (
                    <DropdownMenuItem onSelect={() => actions.setDefault(null)}>
                        <PinOff className="size-4" />
                        Stop opening the report on it
                    </DropdownMenuItem>
                )}
                {layout.id && layout.can_edit && (
                    <>
                        <DropdownMenuItem onSelect={onDetails}>
                            <Pencil className="size-4" />
                            Rename or share…
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            variant="destructive"
                            onSelect={onRemove}
                        >
                            <Trash2 className="size-4" />
                            Remove layout…
                        </DropdownMenuItem>
                    </>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

function LayoutGroup({
    title,
    layouts,
    currentId,
    onSelect,
}: {
    title: string;
    layouts: SavedLayout[];
    currentId: string | null;
    onSelect: (id: string) => void;
}) {
    return (
        <>
            <DropdownMenuSeparator />
            <DropdownMenuGroup>
                <DropdownMenuLabel className="text-xs font-medium text-muted-foreground">
                    {title}
                </DropdownMenuLabel>
                {layouts.map((saved) => (
                    <LayoutItem
                        key={saved.id}
                        name={saved.name}
                        hint={
                            saved.mine
                                ? saved.shared
                                    ? 'Shared with the company'
                                    : undefined
                                : saved.owner
                                  ? `By ${saved.owner}`
                                  : undefined
                        }
                        shared={saved.shared}
                        current={saved.id === currentId}
                        isDefault={saved.is_default}
                        onSelect={() => onSelect(saved.id)}
                    />
                ))}
            </DropdownMenuGroup>
        </>
    );
}

function LayoutItem({
    name,
    hint,
    shared,
    current,
    isDefault,
    onSelect,
}: {
    name: string;
    hint?: string;
    shared?: boolean;
    current: boolean;
    isDefault: boolean;
    onSelect: () => void;
}) {
    return (
        <DropdownMenuItem onSelect={onSelect} className="items-start">
            <Check
                className={
                    current ? 'mt-0.5 size-4' : 'mt-0.5 size-4 opacity-0'
                }
            />
            <span className="flex min-w-0 flex-1 flex-col">
                <span className="flex items-center gap-1.5">
                    <span className="truncate">{name}</span>
                    {shared && (
                        <Users className="size-3 shrink-0 text-muted-foreground" />
                    )}
                </span>
                {hint && (
                    <span className="truncate text-xs text-muted-foreground">
                        {hint}
                    </span>
                )}
            </span>
            {isDefault && (
                <span className="mt-0.5 text-[11px] text-muted-foreground">
                    Opens on
                </span>
            )}
        </DropdownMenuItem>
    );
}

function DownloadMenu({ active }: { active: ActiveReport }) {
    const rows = active.meta.total;
    const tooLongForPdf = rows > active.pdf_row_limit;
    const plural = rows === 1 ? 'row' : 'rows';

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button size="sm">
                    <Download className="size-4" />
                    Download
                    <ChevronDown className="size-3.5 opacity-70" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-72">
                <DropdownMenuLabel className="text-xs font-normal text-muted-foreground">
                    {rows.toLocaleString()} {plural}, laid out as{' '}
                    {active.layout.name ? `“${active.layout.name}”` : 'shown'}
                    {active.layout.modified ? ' with your changes' : ''}
                </DropdownMenuLabel>
                {tooLongForPdf ? (
                    <DropdownMenuItem disabled className="items-start">
                        <FileText className="mt-0.5 size-4" />
                        <span className="flex flex-col">
                            PDF
                            <span className="text-xs text-muted-foreground">
                                Up to {active.pdf_row_limit.toLocaleString()}{' '}
                                rows. Narrow the filters, or use Excel.
                            </span>
                        </span>
                    </DropdownMenuItem>
                ) : (
                    <DownloadItem
                        href={exportUrl(active, 'pdf')}
                        icon={FileText}
                        label="PDF"
                        hint="To print, sign or send"
                    />
                )}
                <DownloadItem
                    href={exportUrl(active, 'xlsx')}
                    icon={FileSpreadsheet}
                    label="Excel"
                    hint="To sort, filter and total"
                />
                <DownloadItem
                    href={exportUrl(active, 'csv')}
                    icon={Table2}
                    label="CSV"
                    hint="To import into another system"
                />
                <DropdownMenuSeparator />
                <DropdownMenuItem onSelect={() => window.print()}>
                    <Printer className="size-4" />
                    Print this page
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

function DownloadItem({
    href,
    icon: Icon,
    label,
    hint,
}: {
    href: string;
    icon: typeof FileText;
    label: string;
    hint: string;
}) {
    return (
        <DropdownMenuItem asChild className="items-start">
            <a href={href} download>
                <Icon className="mt-0.5 size-4" />
                <span className="flex flex-col">
                    {label}
                    <span className="text-xs text-muted-foreground">
                        {hint}
                    </span>
                </span>
            </a>
        </DropdownMenuItem>
    );
}
