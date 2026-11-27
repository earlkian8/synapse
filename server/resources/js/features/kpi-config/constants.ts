import type {
    ResultDisplay,
    ReviewTemplateOption,
} from '@/features/performance/types';

/**
 * What a scorecard leads with once a framework has been scored. Shared by the
 * framework editor and the setup wizard, so a company designing its first
 * framework is offered exactly what it will be offered ever after.
 */
export const RESULT_DISPLAYS: {
    value: ResultDisplay;
    label: string;
    hint: string;
}[] = [
    {
        value: 'band',
        label: 'The rating',
        hint: 'The scorecard leads with the band — "Exceeds Expectations".',
    },
    {
        value: 'percent',
        label: 'Attainment',
        hint: 'The scorecard leads with the number — "78.4%".',
    },
    {
        value: 'points',
        label: 'Points out of 5',
        hint: 'The scorecard leads with the 1–5 index.',
    },
];

/** Who a framework reviews, in a phrase: "Everyone", "2 departments". */
export function audienceLabel(
    template: Pick<ReviewTemplateOption, 'applies_to' | 'applies_to_values'>,
): string {
    if (template.applies_to === 'all') {
        return 'Everyone';
    }

    const noun =
        template.applies_to === 'department'
            ? 'department'
            : template.applies_to === 'position'
              ? 'position'
              : 'employment type';
    const count = template.applies_to_values.length;

    return `${count} ${noun}${count === 1 ? '' : 's'}`;
}
