import { useState } from 'react';
import { cn } from '@/lib/utils';

/** CSS pixels in a millimetre. */
const PX_PER_MM = 96 / 25.4;

type Props = {
    /** The page as HTML, or the address it is served at. */
    html?: string;
    src?: string;
    /** The page's size in millimetres. */
    width: number;
    height: number;
    title: string;
    /** Load the page only once it is near the screen (for thumbnails). */
    lazy?: boolean;
    className?: string;
};

/**
 * A certificate's page (ADR 0111), drawn at its true size in a frame and
 * scaled to fit the width it is given — the same page the PDF is made from.
 *
 * The frame is sandboxed with no scripts: the page is the company's own
 * design, but its words are typed by people, and nothing in it should ever
 * run. It keeps this app's origin so the faces it names can load.
 */
export function CertificateFrame({
    html,
    src,
    width,
    height,
    title,
    lazy = false,
    className,
}: Props) {
    const [box, setBox] = useState(0);
    const natural = width * PX_PER_MM;
    const scale = box > 0 ? box / natural : 0;

    // Measured as the box changes size; the frame is only shown once it is.
    const measure = (node: HTMLDivElement | null) => {
        if (!node) {
            return;
        }

        const observer = new ResizeObserver(([entry]) =>
            setBox(entry.contentRect.width),
        );
        observer.observe(node);

        return () => observer.disconnect();
    };

    return (
        <div
            ref={measure}
            className={cn('relative w-full overflow-hidden', className)}
            style={{ aspectRatio: `${width} / ${height}` }}
        >
            {scale > 0 && (
                <iframe
                    title={title}
                    srcDoc={html}
                    src={html === undefined ? src : undefined}
                    sandbox="allow-same-origin"
                    loading={lazy ? 'lazy' : undefined}
                    tabIndex={-1}
                    className="pointer-events-none absolute top-0 left-0 origin-top-left border-0"
                    style={{
                        width: natural,
                        height: height * PX_PER_MM,
                        transform: `scale(${scale})`,
                    }}
                />
            )}
        </div>
    );
}
