import { Head, usePage } from '@inertiajs/react';
import { DesignEditor } from '@/features/certificate-designs/components/design-editor';
import type { CertificateDesignPageProps } from '@/features/certificate-designs/types';

/**
 * Company Setup → Certificates → a design (ADR 0111): the designer, with the
 * page beside it as it prints.
 */
export default function SetupCertificateDesign() {
    const props = usePage<CertificateDesignPageProps>().props;

    return (
        <>
            <Head title={props.template?.name ?? 'New certificate design'} />

            <DesignEditor
                // A fresh editor for each design, so one's draft never carries
                // into another's.
                key={props.template?.hashid ?? `new-${props.draft.kind}`}
                {...props}
            />
        </>
    );
}

SetupCertificateDesign.layout = (props: CertificateDesignPageProps) => ({
    breadcrumbs: [
        { title: 'Company Setup', href: '/setup/departments' },
        { title: 'Certificates', href: '/setup/certificates' },
        {
            title: props.template?.name ?? 'New design',
            href: props.template
                ? `/setup/certificates/${props.template.hashid}`
                : '/setup/certificates/create',
        },
    ],
});
