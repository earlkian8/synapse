import { Head, usePage } from '@inertiajs/react';
import { CertificateViewer } from '@/features/certificate-designs/components/certificate-viewer';
import { CertificateStandingBadge } from '@/features/training/components/training-status-badge';
import { formatDate } from '@/features/training/constants';
import type { CertificatePageProps } from '@/features/training/types';

/**
 * One training certificate (ADR 0075), in the design its program prints with
 * (ADR 0111) — the page as it prints, and its PDF to download or print. HR and
 * the holder can open it.
 */
export default function TrainingCertificate() {
    const { certificate, sheet, pdf_url, back } =
        usePage<CertificatePageProps>().props;

    const holder = certificate.employee?.full_name ?? 'the holder';

    return (
        <>
            <Head title={`Certificate ${certificate.certificate_no ?? ''}`} />

            <CertificateViewer
                sheet={sheet}
                pdfUrl={pdf_url}
                back={back}
                title={`Certificate of completion for ${holder}`}
                status={
                    <CertificateStandingBadge standing={certificate.standing} />
                }
            >
                {certificate.expiry_date
                    ? `Valid until ${formatDate(certificate.expiry_date)}.`
                    : 'It doesn’t expire.'}
            </CertificateViewer>
        </>
    );
}

TrainingCertificate.layout = (props: CertificatePageProps) => ({
    breadcrumbs: [
        { title: 'Training & Development', href: '/training' },
        {
            title: props.back.startsWith('/training/me')
                ? 'My training'
                : 'Certificates',
            href: props.back,
        },
        {
            title: props.certificate.certificate_no ?? 'Certificate',
            href: `/training/certificates/${props.certificate.id}`,
        },
    ],
});
