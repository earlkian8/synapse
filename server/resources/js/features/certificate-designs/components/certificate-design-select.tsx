import { FormSelect } from '@/components/form-select';
import type { CertificateDesignOption } from '../types';

/** What "no design chosen" is sent as in the select. */
const DEFAULT = 'default';

/** The hint a design select is shown with. */
export const CERTIFICATE_DESIGN_HINT =
    'How its certificates look and what they say. Designs are made in Company Setup → Certificates.';

type Props = {
    value: number | null;
    onChange: (value: number | null) => void;
    options: CertificateDesignOption[];
    id?: string;
    'aria-describedby'?: string;
    'aria-invalid'?: boolean;
};

/**
 * Which of the company's certificate designs (ADR 0111) a training program or
 * an award type prints with. Choosing none follows the company's default, so
 * changing the default changes every one that chose none; choosing a design
 * keeps it, whatever the default becomes.
 */
export function CertificateDesignSelect({
    value,
    onChange,
    options,
    ...aria
}: Props) {
    const fallback = options.find((option) => option.is_default);

    return (
        <FormSelect
            {...aria}
            value={value === null ? DEFAULT : String(value)}
            onChange={(next) =>
                onChange(next === DEFAULT ? null : Number(next))
            }
            options={[
                {
                    value: DEFAULT,
                    label: `Company default (${fallback?.name ?? 'Standard'})`,
                },
                ...options.map((option) => ({
                    value: String(option.id),
                    label: option.name,
                })),
            ]}
        />
    );
}
