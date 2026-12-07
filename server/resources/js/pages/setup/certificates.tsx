import { Head, usePage } from '@inertiajs/react';
import { DesignsLibrary } from '@/features/certificate-designs/components/designs-library';
import type { CertificatesPageProps } from '@/features/certificate-designs/types';

/**
 * Company Setup → Certificates (ADR 0111): the company's own designs for its
 * training, award and employment certificates, each shown as it prints.
 */
export default function SetupCertificates() {
    const props = usePage<CertificatesPageProps>().props;

    return (
        <>
            <Head title="Certificates" />

            <div className="flex flex-1 flex-col gap-8 p-4 md:p-6">
                <DesignsLibrary {...props} />
            </div>
        </>
    );
}

SetupCertificates.layout = {
    breadcrumbs: [
        { title: 'Company Setup', href: '/setup/departments' },
        { title: 'Certificates', href: '/setup/certificates' },
    ],
};
