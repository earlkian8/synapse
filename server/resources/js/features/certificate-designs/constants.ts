import type {
    ArtworkElementKey,
    ArtworkElements,
    CertificateContent,
    CertificateDesign,
    CertificateKind,
    CertificateTemplate,
    Orientation,
    PaperKey,
    PixelSize,
    SizeKey,
} from './types';

/** Where each kind of certificate is given — said under its shelf. */
export const KIND_USES: Record<CertificateKind, string> = {
    training:
        'Given when someone completes a training program that earns one. A program can choose its own design.',
    award: 'Given with an award whose type comes with a certificate. An award type can choose its own design.',
    employment:
        'Issued to someone who has left, once their exit is completed. The default design is the one used.',
};

/** Page sizes in millimetres, portrait (`CertificateCatalogue::PAPERS`). */
const PAPERS = {
    a4: { width: 210, height: 297 },
    letter: { width: 215.9, height: 279.4 },
} as const;

/** The page's size in millimetres, as the design orients it. */
export function pageSize(design: CertificateDesign): {
    width: number;
    height: number;
} {
    const paper = PAPERS[design.paper] ?? PAPERS.a4;

    return design.orientation === 'landscape'
        ? { width: paper.height, height: paper.width }
        : { width: paper.width, height: paper.height };
}

/**
 * The page that suits a picture best: its orientation, the paper closest to
 * its shape, and how far off that paper still is (0.04 = 4% wider or taller).
 */
export function pageFor(size: PixelSize): {
    orientation: Orientation;
    paper: PaperKey;
    mismatch: number;
} {
    const orientation: Orientation =
        size.width >= size.height ? 'landscape' : 'portrait';
    const aspect =
        Math.max(size.width, size.height) / Math.min(size.width, size.height);
    const candidates = (Object.keys(PAPERS) as PaperKey[]).map((paper) => {
        const page = PAPERS[paper];

        return {
            paper,
            mismatch: Math.abs(aspect / (page.height / page.width) - 1),
        };
    });
    const best = candidates.sort((a, b) => a.mismatch - b.mismatch)[0];

    return { orientation, ...best };
}

/** How sharply a picture prints on a page: dots to the inch, and in words. */
export function printQuality(
    size: PixelSize,
    design: CertificateDesign,
): { dpi: number; tone: 'good' | 'fair' | 'poor'; label: string } {
    const page = pageSize(design);
    const dpi = Math.round(
        Math.min(
            size.width / (page.width / 25.4),
            size.height / (page.height / 25.4),
        ),
    );

    if (dpi >= 250) {
        return { dpi, tone: 'good', label: 'Prints sharp' };
    }

    if (dpi >= 150) {
        return {
            dpi,
            tone: 'fair',
            label: 'Fine on screen, a little soft in print',
        };
    }

    return { dpi, tone: 'poor', label: 'Will print blurry' };
}

/** Whether every element is where it starts on artwork of a shape. */
export function atStartingPlaces(
    elements: ArtworkElements,
    places: ArtworkElements,
): boolean {
    return (Object.keys(places) as (keyof ArtworkElements)[]).every(
        (key) =>
            elements[key].x === places[key].x &&
            elements[key].y === places[key].y &&
            elements[key].w === places[key].w &&
            elements[key].h === places[key].h,
    );
}

/**
 * The elements for artwork of a shape: where they start on it, if they are
 * still where they started on either shape — or where they were put, if
 * someone has placed them.
 */
export function elementsFor(
    elements: ArtworkElements,
    places: Record<Orientation, ArtworkElements>,
    orientation: Orientation,
): ArtworkElements {
    const untouched =
        atStartingPlaces(elements, places.landscape) ||
        atStartingPlaces(elements, places.portrait);

    if (!untouched) {
        return elements;
    }

    // The starting places, keeping how each element was set and shown.
    return Object.fromEntries(
        Object.entries(elements).map(([key, element]) => {
            const place = places[orientation][key as keyof ArtworkElements];

            return [
                key,
                { ...element, x: place.x, y: place.y, w: place.w, h: place.h },
            ];
        }),
    ) as ArtworkElements;
}

/**
 * Why an element shown on the artwork would still print nothing, by element:
 * its words are empty, no one signs, or the details are switched off.
 */
export function artworkGaps(
    design: CertificateDesign,
    content: CertificateContent,
): Partial<Record<ArtworkElementKey, string>> {
    const write = 'Nothing to show yet. Write it under Words.';
    const gaps: Partial<Record<ArtworkElementKey, string>> = {};

    for (const key of ['title', 'subtitle', 'body', 'footer'] as const) {
        if (content[key].trim() === '') {
            gaps[key] = write;
        }
    }

    if (content.signatories.length === 0) {
        gaps.signatures = 'No one signs yet. Add them under Signatures.';
    }

    if (!design.show.number && !design.show.dates) {
        gaps.details = 'The number and dates are off under Layout.';
    }

    return gaps;
}

/** Where a design is chosen, in words. */
export function usage(design: CertificateTemplate): string {
    const parts = [
        design.programs_count > 0
            ? `${design.programs_count} ${design.programs_count === 1 ? 'program' : 'programs'}`
            : null,
        design.award_types_count > 0
            ? `${design.award_types_count} award ${design.award_types_count === 1 ? 'type' : 'types'}`
            : null,
    ].filter(Boolean);

    if (parts.length > 0) {
        return `Chosen by ${parts.join(' and ')}`;
    }

    return design.is_default
        ? 'Used wherever no other design is chosen'
        : 'Not chosen anywhere yet';
}

export const SIZE_LABELS: Record<SizeKey, string> = {
    sm: 'Smaller',
    md: 'Standard',
    lg: 'Larger',
};

/** The words of a design, in the order the editor lists them. */
export const TEXT_FIELDS = [
    {
        key: 'title',
        label: 'Title',
        hint: 'The certificate’s heading.',
        rows: 1,
    },
    {
        key: 'subtitle',
        label: 'Line before the name',
        hint: 'Leave it empty to go straight to the name.',
        rows: 1,
    },
    {
        key: 'body',
        label: 'Body',
        hint: '**bold** and *italic* work here. A blank line starts a new paragraph.',
        rows: 7,
    },
    {
        key: 'footer',
        label: 'Small print',
        hint: 'A line at the foot of the page.',
        rows: 2,
    },
] as const;

export type TextKey = (typeof TEXT_FIELDS)[number]['key'];
