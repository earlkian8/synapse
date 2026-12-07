import { ImageUp, Loader2, X } from 'lucide-react';
import { useId, useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { pageFor, printQuality } from '../../constants';
import type { CertificateDesign } from '../../types';
import type { ArtworkControls } from './types';

const ACCEPT = 'image/png,image/jpeg,image/webp';

const TONE_DOT = {
    good: 'bg-emerald-500',
    fair: 'bg-amber-500',
    poor: 'bg-destructive',
} as const;

/**
 * The company's own artwork: the whole certificate as one picture. Dropped or
 * chosen, it is uploaded at once and the page takes its shape; then it says
 * how sharply it will print and whether the paper trims its edges.
 */
export function ArtworkPicker({
    design,
    url,
    artwork,
    error,
    disabled,
}: {
    design: CertificateDesign;
    url: string | null;
    artwork: ArtworkControls;
    error?: string;
    disabled?: boolean;
}) {
    const id = useId();
    const [over, setOver] = useState(false);
    const image = design.artwork.image;
    const quality = artwork.size ? printQuality(artwork.size, design) : null;
    const fit = artwork.size ? pageFor(artwork.size) : null;
    const trimmed =
        fit !== null &&
        (fit.orientation !== design.orientation ||
            fit.paper !== design.paper ||
            fit.mismatch > 0.02);
    const busy = disabled || artwork.uploading;

    return (
        <div className="flex flex-col gap-2">
            <label
                htmlFor={id}
                onDragOver={(e) => {
                    if (busy) {
                        return;
                    }

                    e.preventDefault();
                    setOver(true);
                }}
                onDragLeave={() => setOver(false)}
                onDrop={(e) => {
                    e.preventDefault();
                    setOver(false);

                    const file = e.dataTransfer.files[0];

                    if (file && !busy) {
                        artwork.upload(file);
                    }
                }}
                className={cn(
                    'group relative flex cursor-pointer items-center justify-center overflow-hidden rounded-lg border border-dashed transition-colors',
                    image && url ? 'h-40 bg-muted/40' : 'h-36 bg-muted/30',
                    over
                        ? 'border-foreground bg-muted'
                        : 'border-input hover:border-foreground/40',
                    busy && 'cursor-not-allowed',
                )}
            >
                {image && url ? (
                    <img
                        src={url}
                        alt="Your artwork"
                        className="max-h-full max-w-full object-contain p-2"
                    />
                ) : (
                    <span className="flex flex-col items-center gap-2 px-6 text-center">
                        <ImageUp className="size-5 text-muted-foreground" />
                        <span className="text-sm font-medium">
                            Drop your artwork here, or choose a file
                        </span>
                        <span className="text-xs text-muted-foreground">
                            PNG or JPG, up to 20 MB. For A4, 3,508 × 2,480
                            pixels prints sharp.
                        </span>
                    </span>
                )}
                {artwork.uploading && (
                    <span className="absolute inset-0 flex items-center justify-center gap-2 bg-background/80 text-xs font-medium">
                        <Loader2 className="size-4 animate-spin" />
                        Uploading and preparing it for print…
                    </span>
                )}
            </label>
            <input
                id={id}
                type="file"
                accept={ACCEPT}
                className="sr-only"
                disabled={busy}
                onChange={(e) => {
                    const file = e.target.files?.[0];

                    if (file) {
                        artwork.upload(file);
                    }

                    e.target.value = '';
                }}
            />

            {image && (
                <div className="flex items-center gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={busy}
                        asChild
                    >
                        <label htmlFor={id} className="cursor-pointer">
                            <ImageUp className="size-4" />
                            Replace
                        </label>
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        disabled={busy}
                        onClick={artwork.remove}
                    >
                        <X className="size-4" />
                        Remove
                    </Button>
                </div>
            )}

            {image && quality && artwork.size && (
                <div className="flex flex-col gap-1 rounded-md bg-muted/50 px-3 py-2 text-xs">
                    <p className="flex items-center gap-2">
                        <span
                            className={cn(
                                'size-1.5 shrink-0 rounded-full',
                                TONE_DOT[quality.tone],
                            )}
                            aria-hidden
                        />
                        <span className="font-medium">{quality.label}</span>
                        <span className="text-muted-foreground tabular-nums">
                            {artwork.size.width.toLocaleString()} ×{' '}
                            {artwork.size.height.toLocaleString()} px, about{' '}
                            {quality.dpi} dots per inch
                        </span>
                    </p>
                    {quality.tone !== 'good' && (
                        <p className="text-muted-foreground">
                            Export it again at about 3,500 pixels across for a
                            sharp print.
                        </p>
                    )}
                    {trimmed && (
                        <p className="text-muted-foreground">
                            It isn’t quite the shape of the page, so its edges
                            are trimmed to fill it.
                        </p>
                    )}
                </div>
            )}

            {artwork.note && (
                <p className="text-xs text-muted-foreground" role="status">
                    {artwork.note}
                </p>
            )}
            <InputError message={artwork.error ?? error} />
        </div>
    );
}
