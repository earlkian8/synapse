import { ClipboardCheck } from 'lucide-react';
import { count } from '@/features/prediction-insights/lib';
import type { ForecastTrackRecord } from '../types';

/** Below this many checked forecasts, a verdict would be noise. */
const FAIR_VERDICT_AT = 20;

/** The share of actual ratings each range is built to hold. */
const PROMISED_WITHIN = 0.8;

/**
 * How the viewed forecast did, once its period's appraisals are completed, in
 * sentences. Every forecast promised a range that four in five next ratings land in;
 * this checks that promise against this organisation's own results — the only test
 * that speaks for *this* workforce.
 */
export function TrackRecordCard({
    record,
    periodName,
    scoredBy,
}: {
    record: ForecastTrackRecord | null;
    periodName: string | null;
    /** Whose model made the forecasts: the organisation's own, or the general one. */
    scoredBy: 'own' | 'general';
}) {
    if (!record || !periodName) {
        return null;
    }

    const within = record.within_range;
    const enough = record.checked >= FAIR_VERDICT_AT;
    const holding = within === null || within >= PROMISED_WITHIN - 0.1;

    return (
        <section className="flex items-start gap-3 rounded-xl border border-sidebar-border/70 px-4 py-3 dark:border-sidebar-border">
            <ClipboardCheck className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
            <div className="flex flex-col gap-1">
                <h2 className="text-sm font-semibold">How this forecast did</h2>
                {record.checked === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        It will be checked against {periodName} as its
                        appraisals are completed.
                    </p>
                ) : (
                    <p className="text-sm text-foreground/80">
                        {within !== null &&
                            `${Math.round(within * record.checked)} of ${count(record.checked, 'appraisal')} landed where we expected. `}
                        {record.mean_error !== null &&
                            `On average the forecast was off by ${count(Math.round(record.mean_error), 'point')} out of 100. `}
                        {!enough
                            ? `It is too early to judge: wait for about ${FAIR_VERDICT_AT} appraisals.`
                            : holding
                              ? 'It is holding up well here.'
                              : scoredBy === 'own'
                                ? 'Results here move more than they used to, so the real ones may land outside the expected range.'
                                : 'Results here move more than at other organisations, so the real ones may land outside the expected range.'}
                    </p>
                )}
            </div>
        </section>
    );
}
