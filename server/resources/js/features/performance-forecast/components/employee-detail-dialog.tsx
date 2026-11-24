import { Check, CircleAlert, Target, X } from 'lucide-react';
import { DataTable, TableCard } from '@/components/data-table';
import { Skeleton } from '@/components/ui/skeleton';
import {
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { scoreInterpretationUrl } from '@/features/prediction-insights/api';
import { AiInterpretation } from '@/features/prediction-insights/components/ai-interpretation';
import { AnswerCard } from '@/features/prediction-insights/components/answer-card';
import { AppraisalColumns } from '@/features/prediction-insights/components/appraisal-columns';
import {
    BreakdownDialog,
    BreakdownSection,
} from '@/features/prediction-insights/components/breakdown-dialog';
import { ContextGate } from '@/features/prediction-insights/components/context-gate';
import { LevelScale } from '@/features/prediction-insights/components/level-scale';
import { NextSteps } from '@/features/prediction-insights/components/next-steps';
import { OtherPredictions } from '@/features/prediction-insights/components/other-predictions';
import { OutOfTen } from '@/features/prediction-insights/components/out-of-ten';
import {
    OffboardingNotice,
    RecordPanels,
} from '@/features/prediction-insights/components/record-panels';
import { count, wholePeople } from '@/features/prediction-insights/lib';
import { usePredictionContext } from '@/features/prediction-insights/use-prediction-context';
import type { PredictionContextState } from '@/features/prediction-insights/use-prediction-context';
import { cn } from '@/lib/utils';
import { checkedForecasts, forecastSteps, forecastVerdict } from '../brief';
import type { CheckedForecast } from '../brief';
import {
    BAND_GROUPS,
    BAND_LABELS,
    BAND_PHRASES,
    confidenceLabel,
    formatConfidence,
    formatRange,
} from '../constants';
import {
    bandLevels,
    expectedResult,
    forecastReason,
    rangeOf,
    shownRating,
} from '../explain';
import type { ForecastBand, ForecastRun, ForecastScore } from '../types';
import { BandBadge } from './band-badge';

/**
 * One person's performance forecast in plain words (ADR 0108). Summary: the expected
 * result, why, their appraisals leading up to it and what to do. Their record: earlier
 * forecasts against what happened, and the rest of it. How we got this: what it
 * reads, and exactly how sure it is.
 */
export function EmployeeDetailDialog({
    score,
    run,
    actual,
    periodName,
    onOpenChange,
}: {
    score: ForecastScore | null;
    run: ForecastRun;
    /** The completed appraisal for the forecast period, when there is one. */
    actual: number | null;
    periodName: string | null;
    onOpenChange: (open: boolean) => void;
}) {
    const employee = score?.employee ?? null;
    const state = usePredictionContext('performance', employee?.id ?? null);

    return (
        <BreakdownDialog
            person={employee}
            description={`Performance forecast for ${employee?.full_name ?? 'this employee'}`}
            onOpenChange={onOpenChange}
            tabs={
                score && employee
                    ? [
                          {
                              key: 'summary',
                              label: 'Summary',
                              content: (
                                  <Summary
                                      score={score}
                                      run={run}
                                      state={state}
                                      actual={actual}
                                      periodName={periodName}
                                  />
                              ),
                          },
                          {
                              key: 'record',
                              label: 'Their record',
                              content: (
                                  <ContextGate state={state} lines={4}>
                                      {(context) => (
                                          <>
                                              <EarlierForecasts
                                                  checked={checkedForecasts(
                                                      context,
                                                  )}
                                              />
                                              <RecordPanels
                                                  context={context}
                                                  appraisalsFirst
                                              />
                                          </>
                                      )}
                                  </ContextGate>
                              ),
                          },
                          {
                              key: 'working',
                              label: 'How we got this',
                              content: <Working score={score} run={run} />,
                          },
                      ]
                    : []
            }
        />
    );
}

function Summary({
    score,
    run,
    state,
    actual,
    periodName,
}: {
    score: ForecastScore;
    run: ForecastRun;
    state: PredictionContextState;
    actual: number | null;
    periodName: string | null;
}) {
    const employee = score.employee!;
    const range = rangeOf(score);
    const settled = state.status !== 'loading';
    const context = state.context;
    const verdict = settled ? forecastVerdict(score, run, context) : null;
    const reason = forecastReason(score, run.scored_by);
    const steps = settled
        ? forecastSteps(score, run, context, employee.id)
        : [];

    return (
        <>
            {context?.offboarding && (
                <OffboardingNotice offboarding={context.offboarding} />
            )}

            <AnswerCard
                verdict={verdict}
                meaning={expectedResult(score)}
                badge={
                    // "On track" is both the verdict and the band: say it once.
                    verdict?.label === BAND_LABELS[score.band] ? null : (
                        <BandBadge band={score.band} />
                    )
                }
                score={`${shownRating(score)} / 100 forecast${
                    range
                        ? ` · likely ${formatRange(range.low, range.high)}`
                        : ''
                }`}
                scale={
                    <LevelScale
                        levels={bandLevels(run)}
                        current={score.band}
                        value={score.predicted_rating}
                        range={range}
                        person={employee}
                        noun="expected appraisal"
                    />
                }
            >
                {score.explanation && (
                    <Chances chances={score.explanation.chances} />
                )}
            </AnswerCard>

            {actual !== null && (
                <ActualCard
                    score={score}
                    actual={actual}
                    periodName={periodName}
                />
            )}

            <BreakdownSection title="Why" description={reason}>
                <AppraisalColumns
                    appraisals={score.history}
                    next={{
                        label: `Expected, ${periodName ?? 'next'}`,
                        rating: score.predicted_rating,
                        range,
                    }}
                    actual={actual}
                />
                {range && (
                    <p className="text-sm text-muted-foreground">
                        The line on the last column shows how low or high it
                        could be.
                    </p>
                )}
            </BreakdownSection>

            {(!settled || steps.length > 0) && (
                <BreakdownSection title="What to do">
                    {settled ? (
                        <NextSteps steps={steps} />
                    ) : (
                        <Skeleton className="h-32 w-full rounded-xl" />
                    )}
                </BreakdownSection>
            )}

            {context && Object.keys(context.signals).length > 0 && (
                <BreakdownSection title="Their other results">
                    <OtherPredictions
                        signals={context.signals}
                        employeeId={employee.id}
                    />
                </BreakdownSection>
            )}

            <AiInterpretation
                key={score.id}
                url={scoreInterpretationUrl('performance', score.id)}
                saved={score.interpretation}
                intro="Want it explained another way? AI can read this forecast and the record you can see, and write a short explanation. It never sees their name or pay."
                action="Explain this forecast"
                pending="Reading the forecast and the record…"
                upIsGood
            />
        </>
    );
}

/** Each band as what people do, after a number of them. */
const BAND_VERBS: Record<ForecastBand, string> = {
    exceeds: 'do very well',
    on_track: 'meet the target',
    below: 'fall below target',
};

/** The chance of each band, as ten people: best first, as everywhere on the page. */
function Chances({
    chances,
}: {
    chances: NonNullable<ForecastScore['explanation']>['chances'];
}) {
    const counts = wholePeople(BAND_GROUPS.map((g) => chances[g.key]));
    const shown = BAND_GROUPS.map((group, i) => ({
        ...group,
        people: counts[i],
    })).filter((g) => g.people > 0);

    return (
        <OutOfTen
            groups={BAND_GROUPS.map((g) => ({
                key: g.key,
                share: chances[g.key],
                fill: g.fill,
            }))}
        >
            Of 10 people with a result like theirs,{' '}
            {shown.length === 1 ? 'almost all' : 'about'}{' '}
            {shown.map((g, i) => (
                <span key={g.key}>
                    {i > 0 && (i === shown.length - 1 ? ' and ' : ', ')}
                    <span className="whitespace-nowrap">
                        {shown.length > 1 && (
                            <>
                                <span
                                    aria-hidden
                                    className={cn(
                                        'mr-1 inline-block size-2 rounded-full',
                                        g.fill,
                                    )}
                                />
                                <span className="font-medium">
                                    {g.people}
                                </span>{' '}
                            </>
                        )}
                        {BAND_VERBS[g.key]}
                    </span>
                </span>
            ))}{' '}
            next time.
        </OutOfTen>
    );
}

function ActualCard({
    score,
    actual,
    periodName,
}: {
    score: ForecastScore;
    actual: number;
    periodName: string | null;
}) {
    const range = rangeOf(score);
    const off = Math.round(Math.abs(actual - score.predicted_rating));

    return (
        <div className="flex items-start gap-3 rounded-xl border border-sidebar-border/70 px-4 py-3 dark:border-sidebar-border">
            <Target className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
            <p className="text-sm">
                <span className="font-medium">
                    They actually got {actual.toFixed(1)}
                </span>
                {periodName ? ` in ${periodName}` : ''}. The forecast was off by{' '}
                {count(off, 'point')}
                {range
                    ? actual >= range.low && actual <= range.high
                        ? ', inside the expected range'
                        : ', outside the expected range'
                    : ''}
                .
            </p>
        </div>
    );
}

function EarlierForecasts({ checked }: { checked: CheckedForecast[] }) {
    if (checked.length === 0) {
        return null;
    }

    const right = checked.filter((c) => c.inRange).length;

    return (
        <BreakdownSection
            title="Earlier forecasts for them"
            description={`${right} of ${checked.length} landed where we expected.`}
        >
            <TableCard>
                <DataTable>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Appraisal</TableHead>
                            <TableHead className="text-right">
                                We expected
                            </TableHead>
                            <TableHead className="text-right">
                                They got
                            </TableHead>
                            <TableHead>As expected?</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {checked.map((row, i) => (
                            <TableRow key={`${row.period}-${i}`}>
                                <TableCell className="text-sm whitespace-normal">
                                    {row.period}
                                </TableCell>
                                <TableCell className="text-right text-sm tabular-nums">
                                    {formatRange(row.range.low, row.range.high)}
                                </TableCell>
                                <TableCell className="text-right text-sm font-medium tabular-nums">
                                    {Math.round(row.actual)}
                                </TableCell>
                                <TableCell className="text-sm">
                                    <span className="inline-flex items-center gap-1.5">
                                        {row.inRange ? (
                                            <Check className="size-4 text-teal-600" />
                                        ) : (
                                            <X className="size-4 text-amber-600" />
                                        )}
                                        {row.inRange ? 'Yes' : 'No'}
                                    </span>
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </DataTable>
            </TableCard>
        </BreakdownSection>
    );
}

function Working({ score, run }: { score: ForecastScore; run: ForecastRun }) {
    const latest = score.history.at(-1) ?? null;
    const range = rangeOf(score);
    const levels = bandLevels(run);

    return (
        <>
            <BreakdownSection title="What it looked at">
                <p className="text-sm leading-relaxed text-foreground/80">
                    One thing: their latest completed appraisal
                    {score.features.rating_latest !== undefined
                        ? `, ${score.features.rating_latest.toFixed(1)}%${latest?.label ? ` (${latest.label})` : ''}`
                        : ''}
                    . Once that is known, earlier results, time with the company
                    and training did not make the forecast any better. Drafts,
                    and anything about who a person is, are never used.
                </p>
                {score.warnings.length > 0 && (
                    <ul className="flex flex-col gap-1 rounded-lg border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-sm text-amber-800 dark:text-amber-300">
                        {score.warnings.map((warning) => (
                            <li
                                key={warning}
                                className="flex items-start gap-1.5"
                            >
                                <CircleAlert className="mt-0.5 size-3.5 shrink-0" />
                                {warning}
                            </li>
                        ))}
                    </ul>
                )}
            </BreakdownSection>

            <BreakdownSection title="How sure it is">
                <ul className="flex flex-col gap-2 text-sm leading-relaxed text-foreground/80">
                    <li>
                        <span className="font-medium text-foreground">
                            {confidenceLabel(score.confidence)}:
                        </span>{' '}
                        a {formatConfidence(score.confidence)} chance the next
                        appraisal lands {BAND_PHRASES[score.band]}.
                    </li>
                    {range && (
                        <li>
                            <span className="font-medium text-foreground">
                                Likely {formatRange(range.low, range.high)}:
                            </span>{' '}
                            in about four out of five similar cases, the next
                            appraisal fell in this range.
                        </li>
                    )}
                    <li>
                        Under {levels[0].to} is Below target, {levels[1].from}{' '}
                        to under {levels[1].to} is On track, and{' '}
                        {levels[2].from} or more is Exceeds.
                    </li>
                </ul>
            </BreakdownSection>

            <BreakdownSection title="Where this comes from">
                <p className="text-sm leading-relaxed text-foreground/80">
                    {run.scored_by === 'own'
                        ? 'The system learned from how appraisal results in your own organisation have moved from one review to the next.'
                        : 'The system learned from a large set of appraisal records from other organisations. Yours may move differently, which is what “How this forecast did” checks.'}{' '}
                    A forecast is for planning. The appraisal itself is still
                    decided on the scorecard.
                </p>
            </BreakdownSection>
        </>
    );
}
