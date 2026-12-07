import { Link, router } from '@inertiajs/react';
import {
    Archive,
    ArchiveRestore,
    Copy,
    Pencil,
    Plus,
    Star,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { RowMenuTrigger } from '@/components/data-table';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';
import { KIND_USES, pageSize, usage } from '../constants';
import { certificateDesignRoutes } from '../routes';
import type {
    CertificatesPageProps,
    CertificateTemplate,
    KindSummary,
} from '../types';
import { CertificateFrame } from './certificate-frame';

type ConfirmConfig = {
    title: string;
    description: ReactNode;
    confirmLabel: string;
    destructive?: boolean;
    run: () => void;
};

/**
 * The company's certificate designs (ADR 0111), a shelf for each kind —
 * training, awards, employment — each design shown as it prints on the sample
 * person. The default of each kind comes first; a kind with no design of its
 * own shows the standard one it prints with, ready to make one's own.
 */
export function DesignsLibrary({
    designs,
    archivedDesigns,
    kinds,
    can,
}: CertificatesPageProps) {
    const [showArchived, setShowArchived] = useState(false);
    const [confirm, setConfirm] = useState<ConfirmConfig | null>(null);
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [processing, setProcessing] = useState(false);

    const options = {
        preserveScroll: true,
        onStart: () => setProcessing(true),
        onFinish: () => {
            setProcessing(false);
            setConfirmOpen(false);
        },
    };

    const ask = (config: ConfirmConfig) => {
        setConfirm(config);
        setConfirmOpen(true);
    };

    const actions: DesignActions = {
        duplicate: (design) =>
            router.post(
                certificateDesignRoutes.duplicate(design.hashid),
                {},
                options,
            ),
        makeDefault: (design) =>
            router.patch(
                certificateDesignRoutes.makeDefault(design.hashid),
                {},
                options,
            ),
        archive: (design) =>
            ask({
                title: `Archive “${design.name}”?`,
                description: (
                    <>
                        {design.is_default
                            ? 'It is the default, so certificates will print with the standard design until you choose another default.'
                            : 'Anything that chose it prints with the default design instead.'}{' '}
                        Certificates already given keep what they say. You can
                        restore it later.
                    </>
                ),
                confirmLabel: 'Archive design',
                run: () =>
                    router.delete(
                        certificateDesignRoutes.destroy(design.hashid),
                        options,
                    ),
            }),
    };

    return (
        <>
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="flex max-w-2xl flex-col gap-1">
                    <h1 className="text-xl font-semibold tracking-tight">
                        Certificates
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        How your certificates look and what they say — for
                        completed training, for awards, and the Certificate of
                        Employment. Each one carries a code anyone can check at
                        your verification page.
                    </p>
                </div>
                {archivedDesigns.length > 0 && (
                    <Button
                        variant={showArchived ? 'secondary' : 'ghost'}
                        size="sm"
                        onClick={() => setShowArchived((open) => !open)}
                        aria-pressed={showArchived}
                    >
                        <Archive className="size-4" />
                        Archived ({archivedDesigns.length})
                    </Button>
                )}
            </div>

            {showArchived && (
                <ArchivedList
                    designs={archivedDesigns}
                    canManage={can.manage}
                    onRestore={(design) =>
                        router.patch(
                            certificateDesignRoutes.restore(design.hashid),
                            {},
                            options,
                        )
                    }
                    onDelete={(design) =>
                        ask({
                            title: `Delete “${design.name}” for good?`,
                            description:
                                'It can’t be restored. Certificates already given keep what they say, and print with the default design.',
                            confirmLabel: 'Delete permanently',
                            destructive: true,
                            run: () =>
                                router.delete(
                                    certificateDesignRoutes.forceDelete(
                                        design.hashid,
                                    ),
                                    options,
                                ),
                        })
                    }
                />
            )}

            <div className="flex flex-col gap-10">
                {kinds.map((kind) => (
                    <KindShelf
                        key={kind.key}
                        kind={kind}
                        designs={designs.filter((d) => d.kind === kind.key)}
                        canManage={can.manage}
                        actions={actions}
                    />
                ))}
            </div>

            {confirm && (
                <ConfirmDialog
                    open={confirmOpen}
                    onOpenChange={setConfirmOpen}
                    title={confirm.title}
                    description={confirm.description}
                    confirmLabel={confirm.confirmLabel}
                    destructive={confirm.destructive}
                    processing={processing}
                    onConfirm={confirm.run}
                />
            )}
        </>
    );
}

type DesignActions = {
    duplicate: (design: CertificateTemplate) => void;
    makeDefault: (design: CertificateTemplate) => void;
    archive: (design: CertificateTemplate) => void;
};

function KindShelf({
    kind,
    designs,
    canManage,
    actions,
}: {
    kind: KindSummary;
    designs: CertificateTemplate[];
    canManage: boolean;
    actions: DesignActions;
}) {
    return (
        <section
            aria-labelledby={`shelf-${kind.key}`}
            className="flex flex-col gap-4"
        >
            <div className="flex flex-wrap items-end justify-between gap-3 border-b border-border pb-3">
                <div className="flex flex-col gap-0.5">
                    <h2
                        id={`shelf-${kind.key}`}
                        className="text-base font-semibold tracking-tight"
                    >
                        {kind.label}
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        {KIND_USES[kind.key]}
                    </p>
                </div>
                {canManage && (
                    <Button size="sm" variant="outline" asChild>
                        <Link href={certificateDesignRoutes.create(kind.key)}>
                            <Plus className="size-4" />
                            New design
                        </Link>
                    </Button>
                )}
            </div>

            <ul className="grid grid-cols-1 gap-x-6 gap-y-8 sm:grid-cols-2 xl:grid-cols-3">
                {designs.length === 0 && (
                    <StandardCard kind={kind} canManage={canManage} />
                )}
                {designs.map((design) => (
                    <DesignCard
                        key={design.id}
                        design={design}
                        canManage={canManage}
                        actions={actions}
                    />
                ))}
            </ul>
        </section>
    );
}

/** The sheet a design prints as, on the desk it is shown on. */
function Thumbnail({
    src,
    width,
    height,
    title,
}: {
    src: string;
    width: number;
    height: number;
    title: string;
}) {
    return (
        <div className="flex aspect-[4/3] items-center justify-center rounded-xl bg-muted/70 p-5 ring-1 ring-sidebar-border/60 transition-colors group-hover:bg-muted dark:bg-muted/30 dark:ring-sidebar-border">
            <div
                className={cn(
                    'shadow-[0_1px_2px_rgb(0_0_0/0.08),0_8px_20px_-10px_rgb(0_0_0/0.35)]',
                    height > width ? 'h-full' : 'w-full',
                )}
                style={{ aspectRatio: `${width} / ${height}` }}
            >
                <CertificateFrame
                    src={src}
                    width={width}
                    height={height}
                    title={title}
                    lazy
                />
            </div>
        </div>
    );
}

function DesignCard({
    design,
    canManage,
    actions,
}: {
    design: CertificateTemplate;
    canManage: boolean;
    actions: DesignActions;
}) {
    const size = pageSize(design.design);

    return (
        <li className="group relative flex flex-col gap-3">
            <Link
                href={certificateDesignRoutes.edit(design.hashid)}
                className="rounded-xl focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                aria-label={`${canManage ? 'Edit' : 'View'} ${design.name}`}
            >
                {design.sheet_url && (
                    <Thumbnail
                        src={design.sheet_url}
                        width={size.width}
                        height={size.height}
                        title={`${design.name}, on a sample person`}
                    />
                )}
            </Link>

            <div className="flex items-start justify-between gap-3">
                <div className="flex min-w-0 flex-col gap-0.5">
                    <div className="flex flex-wrap items-center gap-2">
                        <p className="truncate text-sm font-medium">
                            {design.name}
                        </p>
                        {design.is_default && (
                            <span className="inline-flex items-center gap-1 rounded-full bg-primary/10 px-2 py-0.5 text-[11px] font-medium text-primary">
                                <Star className="size-3 fill-current" />
                                Default
                            </span>
                        )}
                    </div>
                    <p className="text-xs text-muted-foreground">
                        {usage(design)}
                    </p>
                </div>

                {canManage && (
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <RowMenuTrigger
                                label={`Actions for ${design.name}`}
                            />
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" className="w-48">
                            <DropdownMenuItem asChild>
                                <Link
                                    href={certificateDesignRoutes.edit(
                                        design.hashid,
                                    )}
                                >
                                    <Pencil className="size-4" />
                                    Edit
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                onSelect={() => actions.duplicate(design)}
                            >
                                <Copy className="size-4" />
                                Make a copy
                            </DropdownMenuItem>
                            {!design.is_default && (
                                <DropdownMenuItem
                                    onSelect={() => actions.makeDefault(design)}
                                >
                                    <Star className="size-4" />
                                    Make the default
                                </DropdownMenuItem>
                            )}
                            <DropdownMenuSeparator />
                            <DropdownMenuItem
                                onSelect={() => actions.archive(design)}
                            >
                                <Archive className="size-4" />
                                Archive
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                )}
            </div>
        </li>
    );
}

/**
 * What a kind prints with until the company makes a design of its own.
 */
function StandardCard({
    kind,
    canManage,
}: {
    kind: KindSummary;
    canManage: boolean;
}) {
    const size =
        kind.key === 'employment'
            ? { width: 210, height: 297 }
            : { width: 297, height: 210 };

    return (
        <li className="flex flex-col gap-3">
            <Thumbnail
                src={kind.standard_url}
                width={size.width}
                height={size.height}
                title={`The standard ${kind.singular}, on a sample person`}
            />
            <div className="flex items-start justify-between gap-3">
                <div className="flex min-w-0 flex-col gap-0.5">
                    <p className="text-sm font-medium">Standard</p>
                    <p className="text-xs text-muted-foreground">
                        In use until you make a design of your own.
                    </p>
                </div>
                {canManage && (
                    <Button size="sm" variant="secondary" asChild>
                        <Link href={certificateDesignRoutes.create(kind.key)}>
                            <Pencil className="size-4" />
                            Make it yours
                        </Link>
                    </Button>
                )}
            </div>
        </li>
    );
}

function ArchivedList({
    designs,
    canManage,
    onRestore,
    onDelete,
}: {
    designs: CertificateTemplate[];
    canManage: boolean;
    onRestore: (design: CertificateTemplate) => void;
    onDelete: (design: CertificateTemplate) => void;
}) {
    return (
        <section
            aria-label="Archived designs"
            className="rounded-xl border border-dashed border-border"
        >
            <ul className="divide-y divide-border">
                {designs.map((design) => (
                    <li
                        key={design.id}
                        className="flex flex-wrap items-center justify-between gap-3 px-4 py-3"
                    >
                        <div className="min-w-0">
                            <p className="truncate text-sm font-medium">
                                {design.name}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                {design.kind_label.charAt(0).toUpperCase() +
                                    design.kind_label.slice(1)}{' '}
                                design
                            </p>
                        </div>
                        {canManage && (
                            <div className="flex items-center gap-1">
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => onRestore(design)}
                                >
                                    <ArchiveRestore className="size-4" />
                                    Restore
                                </Button>
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    className="text-destructive hover:text-destructive"
                                    onClick={() => onDelete(design)}
                                >
                                    <Trash2 className="size-4" />
                                    Delete
                                </Button>
                            </div>
                        )}
                    </li>
                ))}
            </ul>
        </section>
    );
}
