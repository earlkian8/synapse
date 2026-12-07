import { Link, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    FileDown,
    History,
    Loader2,
    SquareDashed,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ConfirmDialog } from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { useDraftRecovery } from '@/hooks/use-draft-recovery';
import { useLeaveGuard } from '@/hooks/use-leave-guard';
import { cn } from '@/lib/utils';
import { previewPdf, uploadAsset } from '../api';
import {
    artworkGaps,
    elementsFor,
    pageFor,
    pageSize,
    usage,
} from '../constants';
import { useCertificatePreview } from '../hooks/use-certificate-preview';
import { certificateDesignRoutes } from '../routes';
import type {
    ArtworkBox,
    ArtworkElementKey,
    CertificateContent,
    CertificateDesign,
    CertificateDesignPageProps,
    CertificateDraft,
    PixelSize,
} from '../types';
import { ArtworkCanvas } from './artwork-canvas';
import { CertificateFrame } from './certificate-frame';
import { ElementsPanel } from './editor/elements-panel';
import { LayoutPanel } from './editor/layout-panel';
import { LookPanel } from './editor/look-panel';
import { SignaturesPanel } from './editor/signatures-panel';
import type { ArtworkControls, PanelProps } from './editor/types';
import { WordsPanel } from './editor/words-panel';

type Tab = 'layout' | 'look' | 'words' | 'signatures';

const TABS: { key: Tab; label: string; errors: RegExp }[] = [
    {
        key: 'layout',
        label: 'Layout',
        errors: /^design\.(layout|orientation|paper|border|show|artwork\.image)/,
    },
    {
        key: 'look',
        label: 'Look',
        errors: /^design\.(colors|fonts|sizes|background|logo|seal|artwork\.elements)/,
    },
    {
        key: 'words',
        label: 'Words',
        errors: /^content\.(title|subtitle|body|footer)/,
    },
    { key: 'signatures', label: 'Signatures', errors: /^content\.signatories/ },
];

/** What is kept on this device while a design has unsaved changes. */
type KeptDraft = {
    draft: CertificateDraft;
    assets: Record<string, string | null>;
    artworkSize: PixelSize | null;
};

/**
 * The certificate designer (ADR 0111): the design's controls beside the page
 * itself, drawn on a sample person by the renderer every certificate prints
 * with, a moment after each change. Nothing is kept until it is saved —
 * except the pictures, which are uploaded as they are chosen so the page can
 * show them.
 *
 * On the company's own artwork, the page carries the boxes each element is
 * set in, to be dragged into place.
 *
 * Leaving with changes unsaved asks first, in the app's own dialog; closing
 * the tab doesn't, but the changes are kept on this device and offered back
 * the next time the design is opened.
 */
export function DesignEditor({
    template,
    draft,
    assets: savedAssets,
    artworkSize: savedArtworkSize,
    catalogue,
    can,
}: CertificateDesignPageProps) {
    const { data, setData, post, processing, errors, isDirty } =
        useForm<CertificateDraft>(draft);
    const [tab, setTab] = useState<Tab>('layout');
    const [assets, setAssets] = useState(savedAssets);
    const [opening, setOpening] = useState(false);
    const [selected, setSelected] = useState<ArtworkElementKey | null>(null);
    const [showBoxes, setShowBoxes] = useState(true);
    const [artworkSize, setArtworkSize] = useState(savedArtworkSize);
    const [upload, setUpload] = useState<{
        uploading: boolean;
        error: string | null;
        note: string | null;
    }>({ uploading: false, error: null, note: null });
    const errorBag = errors as Record<string, string>;
    const kind = catalogue.kinds.find((k) => k.key === data.kind);
    const editable = can.manage;
    const size = pageSize(data.design);
    const onArtwork = data.design.layout === 'artwork';

    const live = useCertificatePreview(
        data.kind,
        data.design,
        data.content,
        editable,
    );

    const kept = useDraftRecovery<KeptDraft>(
        `certificate-design:${template?.hashid ?? `new-${draft.kind}`}`,
        { draft: data, assets, artworkSize },
        editable && isDirty && !processing,
        template?.updated_at ?? null,
    );
    const guard = useLeaveGuard(editable && isDirty && !processing);

    const setDesign = (change: Partial<CertificateDesign>) =>
        setData('design', { ...data.design, ...change });
    const setContent = (change: Partial<CertificateContent>) =>
        setData('content', { ...data.content, ...change });

    const pick = (key: ArtworkElementKey | null) => {
        setSelected(key);

        if (key) {
            setTab('look');
        }
    };

    const placeElement = (key: ArtworkElementKey, box: ArtworkBox) =>
        setData((current) => ({
            ...current,
            design: {
                ...current.design,
                artwork: {
                    ...current.design.artwork,
                    elements: {
                        ...current.design.artwork.elements,
                        [key]: {
                            ...current.design.artwork.elements[key],
                            ...box,
                        },
                    },
                },
            },
        }));

    const uploadArtwork = async (file: File) => {
        setUpload({ uploading: true, error: null, note: null });
        const outcome = await uploadAsset(file, 'artwork');

        if (!outcome.ok) {
            setUpload({ uploading: false, error: outcome.message, note: null });

            return;
        }

        const { path, url, width, height } = outcome.value;
        const pixels = width && height ? { width, height } : null;
        const fit = pixels ? pageFor(pixels) : null;
        const turned =
            fit !== null &&
            (fit.orientation !== data.design.orientation ||
                fit.paper !== data.design.paper);
        const paper = catalogue.papers.find((p) => p.key === fit?.paper);

        setAssets((all) => ({ ...all, [path]: url }));
        setArtworkSize(pixels);
        setData((current) => {
            const orientation = fit?.orientation ?? current.design.orientation;

            return {
                ...current,
                design: {
                    ...current.design,
                    layout: 'artwork',
                    border: 'none',
                    orientation,
                    paper: fit?.paper ?? current.design.paper,
                    artwork: {
                        image: path,
                        elements: elementsFor(
                            current.design.artwork.elements,
                            catalogue.artwork.places,
                            orientation,
                        ),
                    },
                },
            };
        });
        setUpload({
            uploading: false,
            error: null,
            note:
                turned && fit && paper
                    ? `The page is now ${paper.label}, ${fit.orientation}, to match your artwork.`
                    : null,
        });
    };

    const artwork: ArtworkControls = {
        size: data.design.artwork.image ? artworkSize : null,
        ...upload,
        upload: (file) => void uploadArtwork(file),
        remove: () => {
            setDesign({ artwork: { ...data.design.artwork, image: null } });
            setArtworkSize(null);
            setUpload({ uploading: false, error: null, note: null });
        },
    };

    const save = (event: React.FormEvent) => {
        event.preventDefault();

        const options = {
            preserveScroll: true,
            onSuccess: () => kept.clear(),
            onError: (bag: Record<string, string>) => {
                const first = TABS.find((t) =>
                    Object.keys(bag).some((key) => t.errors.test(key)),
                );

                if (first) {
                    setTab(first.key);
                }
            },
        };

        if (template) {
            post(certificateDesignRoutes.update(template.hashid), options);
        } else {
            post(certificateDesignRoutes.store, options);
        }
    };

    const restore = () => {
        const found = kept.restore();

        if (!found) {
            return;
        }

        setAssets((all) => ({ ...all, ...found.assets }));
        setArtworkSize(found.artworkSize);
        setData(found.draft);
        toast.success('Your unsaved changes are back.');
    };

    const openPdf = async () => {
        // Opened now, while the click still counts, and pointed at the PDF
        // once it is made — a window opened later is blocked as a pop-up.
        const tab = window.open('', '_blank');
        setOpening(true);
        const outcome = await previewPdf(data.kind, data.design, data.content);
        setOpening(false);

        if (outcome.ok) {
            if (tab) {
                tab.location.href = outcome.value;
            } else {
                window.location.href = outcome.value;
            }
        } else {
            tab?.close();
            toast.error(outcome.message);
        }
    };

    const panel: PanelProps = {
        draft: data,
        catalogue,
        setDesign,
        setContent,
        errors: errorBag,
        assets,
        addAsset: (path, url) => setAssets((all) => ({ ...all, [path]: url })),
        disabled: !editable,
        artwork,
        selected,
        setSelected,
    };

    const labels = Object.fromEntries(
        catalogue.artwork.elements.map((e) => [e.key, e.label]),
    ) as Record<ArtworkElementKey, string>;
    const gaps = artworkGaps(data.design, data.content);

    return (
        <form
            onSubmit={save}
            className="flex flex-1 flex-col lg:min-h-0 lg:flex-row"
        >
            <FontFaces fonts={catalogue.fonts} />

            {/* The controls. */}
            <div className="flex flex-col border-border lg:w-[27rem] lg:shrink-0 lg:overflow-y-auto lg:border-r xl:w-[30rem]">
                <div className="flex flex-col gap-4 border-b border-border px-4 pt-4 pb-3 md:px-6">
                    <div className="flex items-center gap-2">
                        <Button
                            variant="ghost"
                            size="icon"
                            className="-ml-2 size-8 shrink-0"
                            asChild
                        >
                            <Link
                                href={certificateDesignRoutes.index}
                                aria-label="Back to Certificates"
                            >
                                <ArrowLeft className="size-4" />
                            </Link>
                        </Button>
                        <p className="text-xs font-medium text-muted-foreground">
                            {template ? 'Design for ' : 'New design for '}
                            {kind?.label.toLowerCase() ?? 'certificates'}
                        </p>
                    </div>

                    {editable && kept.found && (
                        <div
                            role="status"
                            className="flex flex-col gap-2.5 rounded-lg border border-border bg-muted/50 p-3"
                        >
                            <p className="flex items-start gap-2 text-sm">
                                <History className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                                <span>
                                    You left this design with changes that
                                    weren’t saved,{' '}
                                    <span className="text-muted-foreground">
                                        {ago(kept.found.at)}
                                    </span>
                                    . They’re still on this device.
                                </span>
                            </p>
                            <div className="flex gap-2 pl-6">
                                <Button
                                    type="button"
                                    size="sm"
                                    onClick={restore}
                                >
                                    Bring them back
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    onClick={kept.discard}
                                >
                                    Discard them
                                </Button>
                            </div>
                        </div>
                    )}

                    <div className="flex flex-col gap-1">
                        <label htmlFor="design-name" className="sr-only">
                            Design name
                        </label>
                        <input
                            id="design-name"
                            value={data.name}
                            onChange={(e) => setData('name', e.target.value)}
                            placeholder="Name this design"
                            maxLength={120}
                            disabled={!editable}
                            aria-invalid={Boolean(errors.name)}
                            className="-mx-2 w-full rounded-md border border-transparent bg-transparent px-2 py-1 text-xl font-semibold tracking-tight outline-none placeholder:text-muted-foreground/60 hover:border-input focus-visible:border-input focus-visible:ring-1 focus-visible:ring-ring disabled:hover:border-transparent aria-invalid:border-destructive"
                        />
                        <InputError message={errors.name} />
                    </div>

                    <label className="flex items-start justify-between gap-4">
                        <span className="flex flex-col gap-0.5">
                            <span className="text-sm">
                                The default for {kind?.label.toLowerCase()}
                            </span>
                            <span className="text-xs text-muted-foreground">
                                {data.kind === 'employment'
                                    ? 'Every Certificate of Employment prints with the default.'
                                    : 'Used by anything that doesn’t choose its own design.'}
                            </span>
                        </span>
                        <Switch
                            checked={data.is_default}
                            onCheckedChange={(checked) =>
                                setData('is_default', checked)
                            }
                            disabled={!editable}
                            aria-label={`The default for ${kind?.label.toLowerCase()}`}
                        />
                    </label>

                    <div
                        role="tablist"
                        aria-label="Design"
                        className="-mb-3 flex gap-1 overflow-x-auto"
                    >
                        {TABS.map((t) => {
                            const isSelected = t.key === tab;
                            const flagged = Object.keys(errorBag).some((key) =>
                                t.errors.test(key),
                            );

                            return (
                                <button
                                    key={t.key}
                                    type="button"
                                    role="tab"
                                    id={`tab-${t.key}`}
                                    aria-selected={isSelected}
                                    aria-controls={`panel-${t.key}`}
                                    onClick={() => setTab(t.key)}
                                    className={cn(
                                        'relative -mb-px flex items-center gap-1.5 border-b-2 px-3 py-2 text-sm font-medium whitespace-nowrap transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                        isSelected
                                            ? 'border-foreground text-foreground'
                                            : 'border-transparent text-muted-foreground hover:text-foreground',
                                    )}
                                >
                                    {t.key === 'look' && onArtwork
                                        ? 'Elements'
                                        : t.label}
                                    {flagged && (
                                        <span
                                            className="size-1.5 rounded-full bg-destructive"
                                            aria-label="has a problem"
                                        />
                                    )}
                                </button>
                            );
                        })}
                    </div>
                </div>

                <div
                    role="tabpanel"
                    id={`panel-${tab}`}
                    aria-labelledby={`tab-${tab}`}
                    className="flex-1 px-4 py-6 md:px-6"
                >
                    {tab === 'layout' && <LayoutPanel {...panel} />}
                    {tab === 'look' &&
                        (onArtwork ? (
                            <ElementsPanel {...panel} />
                        ) : (
                            <LookPanel {...panel} />
                        ))}
                    {tab === 'words' && <WordsPanel {...panel} />}
                    {tab === 'signatures' && <SignaturesPanel {...panel} />}
                </div>

                {editable && (
                    <div className="sticky bottom-0 flex items-center justify-between gap-2 border-t border-border bg-background/95 px-4 py-3 backdrop-blur md:px-6">
                        <p className="text-xs text-muted-foreground">
                            {isDirty
                                ? 'Unsaved changes'
                                : template
                                  ? 'Saved'
                                  : ''}
                        </p>
                        <Button type="submit" disabled={processing}>
                            {processing && <Spinner />}
                            {template ? 'Save design' : 'Create design'}
                        </Button>
                    </div>
                )}
            </div>

            {/* The page, kept in view below the header while the controls scroll. */}
            <div className="flex min-w-0 flex-1 flex-col bg-muted/50 lg:sticky lg:top-14 lg:h-[calc(100svh-3.5rem)] lg:self-start dark:bg-muted/20">
                <div className="flex flex-wrap items-center justify-between gap-3 px-4 pt-4 md:px-8 md:pt-6">
                    <p
                        className="flex items-center gap-2 text-xs text-muted-foreground"
                        aria-live="polite"
                    >
                        {editable && live.pending ? (
                            <>
                                <Loader2 className="size-3.5 animate-spin" />
                                Drawing the page…
                            </>
                        ) : live.error ? (
                            <span className="text-destructive">
                                {live.error}
                            </span>
                        ) : onArtwork && editable && showBoxes ? (
                            <>
                                Drag a box to move it, or its handles to size
                                it. Arrow keys nudge the one picked.
                            </>
                        ) : (
                            <>
                                Shown with a sample person. Each certificate is
                                filled from its own record.
                            </>
                        )}
                    </p>
                    <div className="flex items-center gap-2">
                        {onArtwork && editable && (
                            <Button
                                type="button"
                                variant={showBoxes ? 'secondary' : 'outline'}
                                size="sm"
                                aria-pressed={showBoxes}
                                onClick={() => {
                                    setShowBoxes((on) => !on);
                                    setSelected(null);
                                }}
                            >
                                <SquareDashed className="size-4" />
                                {showBoxes ? 'Hide boxes' : 'Show boxes'}
                            </Button>
                        )}
                        {editable && (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() => void openPdf()}
                                disabled={opening}
                            >
                                {opening ? (
                                    <Loader2 className="size-4 animate-spin" />
                                ) : (
                                    <FileDown className="size-4" />
                                )}
                                Open as PDF
                            </Button>
                        )}
                    </div>
                </div>

                <div className="flex flex-1 items-start justify-center px-4 py-6 md:px-8 lg:items-center">
                    <div
                        className="w-full transition-[max-width] duration-300"
                        // As wide as fits, and never so wide that the page runs below the screen.
                        style={{
                            maxWidth: `min(${size.height > size.width ? '36rem' : '56rem'}, calc((100svh - 11rem) * ${(size.width / size.height).toFixed(4)}))`,
                        }}
                    >
                        <div
                            className={cn(
                                'relative bg-background shadow-[0_1px_2px_rgb(0_0_0/0.06),0_18px_40px_-18px_rgb(0_0_0/0.35)]',
                            )}
                        >
                            <div
                                className={cn(
                                    'transition-opacity',
                                    editable &&
                                        live.pending &&
                                        live.sheet &&
                                        'opacity-90',
                                )}
                            >
                                {editable ? (
                                    live.sheet ? (
                                        <CertificateFrame
                                            html={live.sheet.html}
                                            width={live.sheet.width}
                                            height={live.sheet.height}
                                            title={`${data.name || 'This design'}, on a sample person`}
                                        />
                                    ) : (
                                        <div
                                            className="flex items-center justify-center"
                                            style={{
                                                aspectRatio: `${size.width} / ${size.height}`,
                                            }}
                                        >
                                            <Loader2 className="size-5 animate-spin text-muted-foreground" />
                                        </div>
                                    )
                                ) : (
                                    template?.sheet_url && (
                                        <CertificateFrame
                                            src={template.sheet_url}
                                            width={size.width}
                                            height={size.height}
                                            title={`${data.name}, on a sample person`}
                                        />
                                    )
                                )}
                            </div>

                            {onArtwork && editable && showBoxes && (
                                <ArtworkCanvas
                                    elements={data.design.artwork.elements}
                                    catalogue={catalogue.artwork}
                                    page={size}
                                    selected={selected}
                                    onSelect={pick}
                                    onChange={placeElement}
                                    labels={labels}
                                    empty={Object.fromEntries(
                                        Object.keys(gaps).map((key) => [
                                            key,
                                            true,
                                        ]),
                                    )}
                                    artwork={artwork}
                                    hasImage={Boolean(
                                        data.design.artwork.image,
                                    )}
                                    disabled={!editable}
                                />
                            )}
                        </div>
                        {template && (
                            <p className="mt-4 text-center text-xs text-muted-foreground">
                                {usage(template)}.
                            </p>
                        )}
                    </div>
                </div>
            </div>

            <ConfirmDialog
                open={guard.open}
                onOpenChange={(open) => {
                    if (!open) {
                        guard.stay();
                    }
                }}
                title="Leave without saving?"
                description="Your changes to this design haven’t been saved. If you leave now, they’re lost."
                confirmLabel="Leave without saving"
                cancelLabel="Keep editing"
                destructive
                onConfirm={() => guard.leave(kept.clear)}
            />
        </form>
    );
}

/** "5 minutes ago", "yesterday". */
function ago(at: number): string {
    const seconds = Math.round((at - Date.now()) / 1000);
    const format = new Intl.RelativeTimeFormat(undefined, { numeric: 'auto' });
    const steps: [Intl.RelativeTimeFormatUnit, number][] = [
        ['second', 60],
        ['minute', 60],
        ['hour', 24],
        ['day', 7],
        ['week', 4.35],
        ['month', 12],
    ];
    let value = seconds;

    for (const [unit, size] of steps) {
        if (Math.abs(value) < size) {
            return unit === 'second' ? 'just now' : format.format(value, unit);
        }

        value = Math.round(value / size);
    }

    return format.format(value, 'year');
}

/**
 * The faces the editor's menus show each typeface in — the same files the
 * certificate is drawn with.
 */
function FontFaces({
    fonts,
}: {
    fonts: CertificateDesignPageProps['catalogue']['fonts'];
}) {
    const css = fonts
        .filter((font) => font.css.url)
        .map(
            (font) =>
                `@font-face{font-family:'${font.css.family}';src:url('${font.css.url}') format('truetype');font-display:swap;}`,
        )
        .join('');

    return <style>{css}</style>;
}
