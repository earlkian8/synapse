import { Link } from '@inertiajs/react';
import { ArrowLeft, Download, Printer } from 'lucide-react';
import type { ReactNode } from 'react';
import { PageBody } from '@/components/data-table';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import type { CertificateSheet } from '../types';
import { CertificateFrame } from './certificate-frame';

type Props = {
    sheet: CertificateSheet;
    pdfUrl: string;
    back: string;
    /** Names the certificate for screen readers: "Certificate of completion for …". */
    title: string;
    /** Beside the actions — the certificate's standing, say. */
    status?: ReactNode;
    /** Under the page — what the certificate is and where it came from. */
    children?: ReactNode;
};

/**
 * One certificate on screen (ADR 0111): the page exactly as it prints, with
 * its PDF to download or open and print. Used by every kind of certificate, so
 * each is shown, downloaded and printed the same way.
 */
export function CertificateViewer({
    sheet,
    pdfUrl,
    back,
    title,
    status,
    children,
}: Props) {
    const portrait = sheet.height > sheet.width;

    return (
        <PageBody className="items-center">
            <div
                className={cn(
                    'flex w-full flex-wrap items-center justify-between gap-3',
                    portrait ? 'max-w-3xl' : 'max-w-5xl',
                )}
            >
                <Button variant="outline" size="sm" asChild>
                    <Link href={back}>
                        <ArrowLeft className="size-4" />
                        Back
                    </Link>
                </Button>
                <div className="flex flex-wrap items-center gap-2">
                    {status}
                    <Button variant="outline" size="sm" asChild>
                        <a href={pdfUrl} target="_blank" rel="noopener">
                            <Printer className="size-4" />
                            Open to print
                        </a>
                    </Button>
                    <Button size="sm" asChild>
                        <a href={pdfUrl} download>
                            <Download className="size-4" />
                            Download PDF
                        </a>
                    </Button>
                </div>
            </div>

            <figure
                className={cn(
                    'w-full rounded-2xl bg-muted/60 p-3 ring-1 ring-sidebar-border/70 sm:p-8 dark:bg-muted/30 dark:ring-sidebar-border',
                    portrait ? 'max-w-3xl' : 'max-w-5xl',
                )}
            >
                <div className="mx-auto shadow-[0_1px_2px_rgb(0_0_0/0.06),0_12px_32px_-12px_rgb(0_0_0/0.25)]">
                    <CertificateFrame
                        html={sheet.html}
                        width={sheet.width}
                        height={sheet.height}
                        title={title}
                    />
                </div>
                {children && (
                    <figcaption className="mt-4 text-center text-xs text-muted-foreground">
                        {children}
                    </figcaption>
                )}
            </figure>
        </PageBody>
    );
}
