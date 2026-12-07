import type { AwardType } from '@/features/awards/types';
import type { CertificateDesignOption } from '@/features/certificate-designs/types';

export type AwardTypeSetupPageProps = {
    types: AwardType[];
    archived: AwardType[];
    /** The designs an award type can print its certificates with (ADR 0111). */
    certificateDesigns: CertificateDesignOption[];
    can: { manage: boolean };
};
