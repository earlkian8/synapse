import type {
    CertificateDesign,
    CertificateKind,
    CertificateTemplate,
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
