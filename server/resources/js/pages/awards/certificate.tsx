import { Head, usePage } from '@inertiajs/react';
import { formatDate } from '@/features/awards/constants';
import { CertificateViewer } from '@/features/certificate-designs/components/certificate-viewer';
import type { CertificateSheet } from '@/features/certificate-designs/types';

type AwardCertificatePageProps = {
    award: {
        id: number;
        certificate_no: string | null;
        award_name: string;
        recipient: string | null;
        awarded_on: string | null;
    };
    sheet: CertificateSheet;
    pdf_url: string;
    back: string;
};

/**
 * An award's certificate (ADR 0111), in the design its award type prints with
 * — the page as it prints, and its PDF to download or print. Whoever may see
 * the awards can open one, and so can its recipient.
 */
export default function AwardCertificate() {
    const { award, sheet, pdf_url, back } =
        usePage<AwardCertificatePageProps>().props;

    return (
        <>
            <Head title={`${award.award_name} certificate`} />

            <CertificateViewer
                sheet={sheet}
                pdfUrl={pdf_url}
                back={back}
                title={`${award.award_name} certificate for ${award.recipient ?? 'the recipient'}`}
            >
                {award.award_name}
                {award.awarded_on && `, given ${formatDate(award.awarded_on)}`}.
            </CertificateViewer>
        </>
    );
}

AwardCertificate.layout = (props: AwardCertificatePageProps) => ({
    breadcrumbs: [
        { title: 'Awards & Recognition', href: '/awards' },
        {
            title: props.back === '/awards/wall' ? 'Wall' : 'Awards',
            href: props.back,
        },
        {
            title: props.award.certificate_no ?? 'Certificate',
            href: `/awards/${props.award.id}/certificate`,
        },
    ],
});
