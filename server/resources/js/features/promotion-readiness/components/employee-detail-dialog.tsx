import { CircleAlert } from 'lucide-react';
import { Skeleton } from '@/components/ui/skeleton';
import { scoreInterpretationUrl } from '@/features/prediction-insights/api';
import { AiInterpretation } from '@/features/prediction-insights/components/ai-interpretation';
import { AnswerCard } from '@/features/prediction-insights/components/answer-card';
import { AppraisalColumns } from '@/features/prediction-insights/components/appraisal-columns';
import {
    BreakdownDialog,
    BreakdownSection,
} from '@/features/prediction-insights/components/breakdown-dialog';
import { ContextGate } from '@/features/prediction-insights/components/context-gate';
import { LevelHistory } from '@/features/prediction-insights/components/level-history';
import { LevelScale } from '@/features/prediction-insights/components/level-scale';
import { NextSteps } from '@/features/prediction-insights/components/next-steps';
import { OtherPredictions } from '@/features/prediction-insights/components/other-predictions';
import { OutOfTen } from '@/features/prediction-insights/components/out-of-ten';
import { PointsTable } from '@/features/prediction-insights/components/points-table';
import { ReasonList } from '@/features/prediction-insights/components/reason-list';
import {
    OffboardingNotice,
    RecordPanels,
} from '@/features/prediction-insights/components/record-panels';
import { capitalise } from '@/features/prediction-insights/lib';
import { usePredictionContext } from '@/features/prediction-insights/use-prediction-context';
import type { PredictionContextState } from '@/features/prediction-insights/use-prediction-context';
import {
    averageRate,
    nextResults,
    nextTarget,
    promotedLikeThem,
    promotionSteps,
    promotionVerdict,
    slipsBack,
} from '../brief';
import { BASIS_NOTES, formatProbability, TIER_LABELS } from '../constants';
import {
    placeOnScale,
    plainReasons,
    pointsRows,
    readinessLevels,
    shownScore,
} from '../explain';
import type { ReadinessRun, ReadinessScore } from '../types';
import { TierBadge } from './tier-badge';

/**
 * One person's promotion readiness in plain words (ADR 0108). Summary: the answer, why,
 * what the next appraisal needs and what to do. Their record: their own history. How we
 * got this: the same score as a sum, for whoever wants to check it.
 */
export function EmployeeDetailDialog({
    score,
    run,
    onOpenChange,
}: {
    score: ReadinessScore | null;
    run: ReadinessRun;
    onOpenChange: (open: boolean) => void;
}) {
    const employee = score?.employee ?? null;
    const state = usePredictionContext('promotion', employee?.id ?? null);

    return (
        <BreakdownDialog
            person={employee}
            description={`Promotion readiness of ${employee?.full_name ?? 'this employee'}`}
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
                                              <BreakdownSection title="Their earlier results">
                                                  <LevelHistory
                                                      points={context.history}
                                                      levels={readinessLevels(
                                                          run,
                                                      )}
                                                  />
                                              </BreakdownSection>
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
}: {
    score: ReadinessScore;
    run: ReadinessRun;
    state: PredictionContextState;
}) {
    const employee = score.employee!;
    const settled = state.status !== 'loading';
    const context = state.context;
    const results = nextResults(score, run);
    const target = nextTarget(score);
    const steps = settled
        ? promotionSteps(score, run, context, employee.id)
        : [];

    return (
        <>
            {context?.offboarding && (
                <OffboardingNotice offboarding={context.offboarding} />
            )}

            <AnswerCard
                verdict={settled ? promotionVerdict(score, run, context) : null}
                meaning="This only looks at appraisals. The decision to promote is yours."
                badge={<TierBadge tier={score.tier} />}
                score={`Readiness score ${shownScore(score, run)} / 100`}
                scale={
                    <LevelScale
                        levels={readinessLevels(run)}
                        current={score.tier}
                        value={placeOnScale(score, run)}
                        person={employee}
                        noun="promotion readiness"
                    />
                }
            >
                <OutOfTen
                    groups={[
                        {
                            key: 'promoted',
                            share: score.probability,
                            fill: 'bg-teal-600',
                        },
                    ]}
                >
                    {capitalise(promotedLikeThem(score, run))}
                </OutOfTen>
            </AnswerCard>

            <BreakdownSection title="Why">
                <ReasonList
                    reasons={plainReasons(score)}
                    raisesTitle="What makes them more ready"
                    lowersTitle="What makes them less ready"
                    empty={
                        score.explanation !== null
                            ? 'Their appraisals are close to what is usual.'
                            : 'These results are from before reasons were kept. Run a new assessment to see them.'
                    }
                />
            </BreakdownSection>

            <BreakdownSection title="Their appraisals">
                <AppraisalColumns
                    appraisals={score.history}
                    next={
                        target
                            ? {
                                  label: `Needed next for ${TIER_LABELS[target.tier]}`,
                                  rating: target.from,
                              }
                            : null
                    }
                />
                {results.length > 0 && (
                    <div className="mt-1 flex flex-col gap-1.5">
                        <h4 className="text-sm text-muted-foreground">
                            If their next appraisal is…
                        </h4>
                        <ul className="flex flex-col divide-y divide-border rounded-xl border border-sidebar-border/70 dark:border-sidebar-border">
                            {results.map((row) => (
                                <li
                                    key={row.when}
                                    className="flex items-center justify-between gap-4 px-4 py-2 text-sm"
                                >
                                    {row.when}
                                    <TierBadge tier={row.tier} />
                                </li>
                            ))}
                        </ul>
                        {slipsBack(score, run) && (
                            <p className="text-sm text-muted-foreground">
                                Improving matters most, so the same result again
                                would bring them down.
                            </p>
                        )}
                    </div>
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
                url={scoreInterpretationUrl('promotion', score.id)}
                saved={score.interpretation}
                intro="Want it explained another way? AI can read this result and the record you can see, and write a short explanation. It never sees their name or pay."
                action="Explain this score"
                pending="Reading the result and the record…"
                upIsGood
            />
        </>
    );
}

function Working({ score, run }: { score: ReadinessScore; run: ReadinessRun }) {
    const employee = score.employee!;
    const own = run.scored_by === 'own' && run.base_rate !== null;
    const levels = readinessLevels(run);
    const outlook = score.explanation?.outlook;

    return (
        <>
            <BreakdownSection
                title={`How the score reached ${shownScore(score, run)}`}
                description="Everyone starts from a typical record’s score. Each thing on the record then adds points (more ready) or takes points away (less ready)."
            >
                {score.explanation ? (
                    <PointsTable
                        start={{
                            label: 'A typical record',
                            value: score.explanation.baseline,
                        }}
                        rows={pointsRows(score)}
                        end={{ label: employee.full_name, value: score.score }}
                    />
                ) : (
                    <p className="text-sm text-muted-foreground">
                        These results are from before scores were broken down.
                        Run a new assessment to see how the score adds up.
                    </p>
                )}
                <p className="text-sm leading-relaxed text-muted-foreground">
                    The score is their place among past records: 50 is the
                    middle.
                    {run.reference
                        ? ` ${Math.round(levels[1].from)} or more is Medium, and ${Math.round(levels[2].from)} or more is High.`
                        : ''}{' '}
                    Of people with this record,{' '}
                    {formatProbability(score.probability)} were promoted,
                    against {formatProbability(averageRate(run))} usually. High
                    means at least twice as likely as an average employee.
                </p>
                {outlook && outlook.high_from !== null && (
                    <p className="text-sm leading-relaxed text-muted-foreground">
                        Exactly, High starts at a next appraisal of{' '}
                        {outlook.high_from}%
                        {outlook.medium_from !== null
                            ? `, and Medium at ${outlook.medium_from}%`
                            : ''}
                        .
                    </p>
                )}
            </BreakdownSection>

            <BreakdownSection title="What it looked at">
                <p className="text-sm leading-relaxed text-foreground/80">
                    Completed appraisals only.{' '}
                    {score.basis ? BASIS_NOTES[score.basis] : ''} Department,
                    pay, time with the company, and anything about who a person
                    is, like age or gender, are never used.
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

            <BreakdownSection title="Where this comes from">
                <p className="text-sm leading-relaxed text-foreground/80">
                    {own
                        ? 'The system learned from who has actually been promoted in your organisation.'
                        : 'The system learned from a large set of workforce records from other organisations. Your company may promote people differently, so use this as a starting point.'}{' '}
                    It cannot see skills, open roles, or what the person wants.
                </p>
            </BreakdownSection>
        </>
    );
}
