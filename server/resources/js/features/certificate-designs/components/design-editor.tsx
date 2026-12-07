import { Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, FileDown, Loader2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { cn } from '@/lib/utils';
import { previewPdf } from '../api';
import { pageSize, usage } from '../constants';
import { useCertificatePreview } from '../hooks/use-certificate-preview';
import { certificateDesignRoutes } from '../routes';
import type {
    CertificateContent,
    CertificateDesign,
    CertificateDesignPageProps,
    CertificateDraft,
} from '../types';
import { CertificateFrame } from './certificate-frame';
import { LayoutPanel } from './editor/layout-panel';
import { LookPanel } from './editor/look-panel';
import { SignaturesPanel } from './editor/signatures-panel';
import type { PanelProps } from './editor/types';
import { WordsPanel } from './editor/words-panel';

type Tab = 'layout' | 'look' | 'words' | 'signatures';

const TABS: { key: Tab; label: string; errors: RegExp }[] = [
    {
        key: 'layout',
        label: 'Layout',
        errors: /^design\.(layout|orientation|paper|border|show)/,
    },
    {
        key: 'look',
        label: 'Look',
        errors: /^design\.(colors|fonts|sizes|background|logo|seal)/,
    },
    {
        key: 'words',
        label: 'Words',
        errors: /^content\.(title|subtitle|body|footer)/,
    },
    { key: 'signatures', label: 'Signatures', errors: /^content\.signatories/ },
];

/**
 * The certificate designer (ADR 0111): the design's controls beside the page
 * itself, drawn on a sample person by the renderer every certificate prints
 * with, a moment after each change. Nothing is kept until it is saved —
 * except the pictures, which are uploaded as they are chosen so the page can
 * show them.
 */
export function DesignEditor({
    template,
    draft,
    assets: savedAssets,
    catalogue,
    can,
}: CertificateDesignPageProps) {
    const { data, setData, post, processing, errors, isDirty } =
        useForm<CertificateDraft>(draft);
    const [tab, setTab] = useState<Tab>('layout');
    const [assets, setAssets] = useState(savedAssets);
    const [opening, setOpening] = useState(false);
    const errorBag = errors as Record<string, string>;
    const kind = catalogue.kinds.find((k) => k.key === data.kind);
    const editable = can.manage;
    const size = pageSize(data.design);

    const live = useCertificatePreview(
        data.kind,
        data.design,
        data.content,
        editable,
    );

    const setDesign = (change: Partial<CertificateDesign>) =>
        setData('design', { ...data.design, ...change });
    const setContent = (change: Partial<CertificateContent>) =>
        setData('content', { ...data.content, ...change });

    useUnsavedChangesGuard(isDirty && !processing);

    const save = (event: React.FormEvent) => {
        event.preventDefault();

        const options = {
            preserveScroll: true,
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
    };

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
                            const selected = t.key === tab;
                            const flagged = Object.keys(errorBag).some((key) =>
                                t.errors.test(key),
                            );

                            return (
                                <button
                                    key={t.key}
                                    type="button"
                                    role="tab"
                                    id={`tab-${t.key}`}
                                    aria-selected={selected}
                                    aria-controls={`panel-${t.key}`}
                                    onClick={() => setTab(t.key)}
                                    className={cn(
                                        'relative -mb-px flex items-center gap-1.5 border-b-2 px-3 py-2 text-sm font-medium whitespace-nowrap transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                        selected
                                            ? 'border-foreground text-foreground'
                                            : 'border-transparent text-muted-foreground hover:text-foreground',
                                    )}
                                >
                                    {t.label}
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
                    {tab === 'look' && <LookPanel {...panel} />}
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

            {/* The page. */}
            <div className="flex min-w-0 flex-1 flex-col bg-muted/50 dark:bg-muted/20">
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
                        ) : (
                            <>
                                Shown with a sample person. Each certificate is
                                filled from its own record.
                            </>
                        )}
                    </p>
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

                <div className="flex flex-1 items-start justify-center px-4 py-6 md:px-8 lg:items-center">
                    <div
                        className={cn(
                            'w-full transition-[max-width] duration-300',
                            size.height > size.width ? 'max-w-xl' : 'max-w-4xl',
                        )}
                    >
                        <div
                            className={cn(
                                'bg-background shadow-[0_1px_2px_rgb(0_0_0/0.06),0_18px_40px_-18px_rgb(0_0_0/0.35)] transition-opacity',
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
                        {template && (
                            <p className="mt-4 text-center text-xs text-muted-foreground">
                                {usage(template)}.
                            </p>
                        )}
                    </div>
                </div>
            </div>
        </form>
    );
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

/**
 * Ask before leaving with changes unsaved — closing the tab, or following a
 * link inside the app. Saving is never asked about.
 */
function useUnsavedChangesGuard(dirty: boolean) {
    useEffect(() => {
        if (!dirty) {
            return;
        }

        const beforeUnload = (event: BeforeUnloadEvent) => {
            event.preventDefault();
        };

        const removeRouterGuard = router.on('before', (event) => {
            if (event.detail.visit.method !== 'get') {
                return;
            }

            if (!window.confirm('Leave without saving this design?')) {
                event.preventDefault();
            }
        });

        window.addEventListener('beforeunload', beforeUnload);

        return () => {
            window.removeEventListener('beforeunload', beforeUnload);
            removeRouterGuard();
        };
    }, [dirty]);
}
