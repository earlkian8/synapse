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
import {
    BreakdownDialog,
    BreakdownSection,
} from '@/features/prediction-insights/components/breakdown-dialog';
import { ContextGate } from '@/features/prediction-insights/components/context-gate';
import { LevelHistory } from '@/features/prediction-insights/components/level-history';
import { LevelScale } from '@/features/prediction-insights/components/level-scale';
import { NextSteps } from '@/features/prediction-insights/components/next-steps';
import { OtherPredictions } from '@/features/prediction-insights/components/other-predictions';
import { PointsTable } from '@/features/prediction-insights/components/points-table';
import { ReasonList } from '@/features/prediction-insights/components/reason-list';
import { RecordPanels } from '@/features/prediction-insights/components/record-panels';
import { formatPoints, formatShare } from '@/features/prediction-insights/lib';
import { usePredictionContext } from '@/features/prediction-insights/use-prediction-context';
import type { PredictionContextState } from '@/features/prediction-insights/use-prediction-context';
import { attritionSteps, attritionVerdict, whatCouldHelp } from '../brief';
import {
    INPUT_FIELDS,
    PULSE_INPUTS,
    TIER_MEANINGS,
    inputsRead,
} from '../constants';
import {
    hasReasons,
    plainReasons,
    pointsRows,
    quarterlyAnswered,
    readsQuarterly,
    riskLevels,
    shownScore,
} from '../explain';
import { notableSigns, readSigns, SIGN_STRENGTHS } from '../signs';
import type { RiskRun, RiskScore } from '../types';
import { HelpList } from './help-list';
import { RiskBadge } from './risk-badge';
import { SignList } from './sign-list';

/**
 * One person's attrition risk in plain words (ADR 0108). Summary: the answer, why, what
 * to do and what could help. Their record: their own history, signs and attendance.
 * How we got this: the same score as a sum, for whoever wants to check it.
 */
export function EmployeeDetailDialog({
    score,
    run,
    onOpenChange,
}: {
    score: RiskScore | null;
    run: RiskRun;
    onOpenChange: (open: boolean) => void;
}) {
    const employee = score?.employee ?? null;
    const state = usePredictionContext('attrition', employee?.id ?? null);

    return (
        <BreakdownDialog
            person={employee}
            description={`Attrition risk of ${employee?.full_name ?? 'this employee'}`}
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
                                  <Record
                                      score={score}
                                      run={run}
                                      state={state}
                                  />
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
    score: RiskScore;
    run: RiskRun;
    state: PredictionContextState;
}) {
    const employee = score.employee!;
    const settled = state.status !== 'loading';
    const context = state.context;
    // A sign the score counts is among the reasons already.
    const signs = notableSigns(score).filter(
        (sign) => sign.reading.read === 'none',
    );
    const help = score.tier === 'low' ? [] : whatCouldHelp(score, run);

    return (
        <>
            <AnswerCard
                verdict={settled ? attritionVerdict(score, run, context) : null}
                meaning={TIER_MEANINGS[score.tier]}
                badge={<RiskBadge tier={score.tier} />}
                score={`Risk score ${shownScore(score, run)} / 100`}
                scale={
                    <LevelScale
                        levels={riskLevels(run)}
                        current={score.tier}
                        value={score.score}
                        person={employee}
                        noun="risk of leaving"
                    />
                }
            />

            <BreakdownSection title="Why">
                <ReasonList
                    reasons={plainReasons(score, run)}
                    raisesTitle="What makes leaving more likely"
                    lowersTitle="What makes staying more likely"
                    empty={
                        hasReasons(score)
                            ? 'Nothing on their record sets them apart from a typical employee.'
                            : 'These results are from before reasons were kept. Run a new assessment to see them.'
                    }
                />
                {signs.length > 0 && (
                    <div className="mt-2 flex flex-col gap-1.5">
                        <h4 className="text-sm text-muted-foreground">
                            {score.tier === 'low'
                                ? 'Not part of the score, but good to know'
                                : 'Also worth asking about, though not part of the score'}
                        </h4>
                        <SignList signs={signs} />
                    </div>
                )}
            </BreakdownSection>

            <BreakdownSection
                title={score.tier === 'low' ? 'If you have time' : 'What to do'}
            >
                {settled ? (
                    <NextSteps
                        steps={attritionSteps(score, run, context, employee.id)}
                    />
                ) : (
                    <Skeleton className="h-32 w-full rounded-xl" />
                )}
            </BreakdownSection>

            {help.length > 0 && !context?.offboarding && (
                <BreakdownSection
                    title="What could help"
                    description={
                        readsQuarterly(score)
                            ? 'What the result would be if one thing changed: their training, or how they said they feel. HR can only help bring a feeling about. It is a guide, not a promise.'
                            : 'What the result would be if one thing on their record changed. It is a guide, not a promise.'
                    }
                >
                    <HelpList changes={help} current={score.tier} />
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
                url={scoreInterpretationUrl('attrition', score.id)}
                saved={score.interpretation}
                intro="Want it explained another way? AI can read this result and the record you can see, and write a short explanation. It never sees their name or pay."
                action="Explain this score"
                pending="Reading the result and the record…"
                upIsGood={false}
            />
        </>
    );
}

function Record({
    score,
    run,
    state,
}: {
    score: RiskScore;
    run: RiskRun;
    state: PredictionContextState;
}) {
    const signs = readSigns(score);
    const own = signs.filter((sign) => sign.kind === 'emotional');
    const recorded = signs.filter((sign) => sign.kind === 'behavioural');
    const quarterly = readsQuarterly(score);

    return (
        <>
            {quarterly && (
                <BreakdownSection
                    title="In their own words"
                    description="From their answers to the quarterly questions, which they were told HR would see. Their monthly check-in answers are never read."
                >
                    {own.length > 0 ? (
                        <SignList signs={own} />
                    ) : (
                        <p className="rounded-xl border border-dashed border-border px-4 py-3 text-sm text-muted-foreground">
                            {quarterlyAnswered(score) === 0
                                ? 'They have not answered the quarterly questions in the last six months. The questions are optional, so this is not a sign of anything.'
                                : 'They skipped the questions these are read from.'}
                        </p>
                    )}
                </BreakdownSection>
            )}

            {recorded.length > 0 && (
                <BreakdownSection
                    title={
                        quarterly
                            ? 'What their record suggests'
                            : 'Signs of how they may be feeling'
                    }
                    description="Read from work records and their team’s check-in results, never their own monthly answers. Treat these as things to ask about."
                >
                    <SignList signs={recorded} />
                </BreakdownSection>
            )}

            <ContextGate state={state} lines={4}>
                {(context) => (
                    <>
                        <BreakdownSection title="Their earlier results">
                            <LevelHistory
                                points={context.history}
                                levels={riskLevels(run)}
                            />
                        </BreakdownSection>
                        <RecordPanels context={context} />
                    </>
                )}
            </ContextGate>
        </>
    );
}

/** How each recorded input is read, where that is not simply "as it is". */
const READ_AS: Record<string, string> = {
    overtime_hours_90d: 'Not used in the score',
    absences_90d: 'Read together with late arrivals',
    lates_90d: 'Read together with absences',
    trainings_3y: 'Completed programmes, from Training',
    ...Object.fromEntries(
        PULSE_INPUTS.map((key) => [
            key,
            'Their answer, from the quarterly questions',
        ]),
    ),
};

const FIELDS = Object.fromEntries(INPUT_FIELDS.map((f) => [f.key, f]));

/** Why an input the score reads is missing from someone's record. */
function missing(key: string): string {
    if ((PULSE_INPUTS as string[]).includes(key)) {
        return 'Not answered in the last six months, so it never counts as a reason';
    }

    return key === 'trainings_3y'
        ? 'Training is not tracked here, so it never counts as a reason'
        : 'Not on record, so it never counts as a reason';
}

function Working({ score, run }: { score: RiskScore; run: RiskRun }) {
    const employee = score.employee!;
    const evidence = run.reference?.evidence ?? null;
    const inputs = inputsRead(run, score.features).map((key) => FIELDS[key]);

    return (
        <>
            <BreakdownSection
                title={`How the score reached ${shownScore(score, run)}`}
                description="Everyone starts from a typical employee’s score. Each thing on the record then adds points (leaving is more likely) or takes points away (staying is more likely)."
            >
                {score.explanation ? (
                    <PointsTable
                        start={{
                            label: 'A typical employee',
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
                    A score of {shownScore(score, run)} is not a{' '}
                    {shownScore(score, run)}% chance of leaving. It says how
                    closely the record matches people who resigned: under{' '}
                    {Math.round(riskLevels(run)[0].to)} is Stable, and{' '}
                    {Math.round(riskLevels(run)[2].from)} or more is High risk.
                </p>
            </BreakdownSection>

            <BreakdownSection
                title="What it looked at"
                aside={`${formatShare(score.confidence)} of the inputs on record`}
            >
                <TableCard>
                    <DataTable>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Information</TableHead>
                                <TableHead>On their record</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {inputs.map((field) => {
                                const value = score.features[field.key];

                                return (
                                    <TableRow key={field.key}>
                                        <TableCell className="text-sm whitespace-normal">
                                            {field.label}
                                            {READ_AS[field.key] && (
                                                <span className="block text-xs text-muted-foreground">
                                                    {READ_AS[field.key]}
                                                </span>
                                            )}
                                        </TableCell>
                                        <TableCell className="text-sm whitespace-normal">
                                            {value === undefined ||
                                            value === null ? (
                                                <span className="text-muted-foreground">
                                                    {missing(field.key)}
                                                </span>
                                            ) : (
                                                field.format(value)
                                            )}
                                        </TableCell>
                                    </TableRow>
                                );
                            })}
                        </TableBody>
                    </DataTable>
                </TableCard>
                <p className="text-sm leading-relaxed text-muted-foreground">
                    Age, gender and anything else about who a person is are
                    never used.
                    {readsQuarterly(score) &&
                        ' Pay, promotions and attendance are kept with the score, but the system that scored this does not read them.'}
                </p>
            </BreakdownSection>

            <SignsCounted score={score} run={run} />

            <BreakdownSection title="Where this comes from">
                <p className="text-sm leading-relaxed text-foreground/80">
                    {evidence === null
                        ? 'The system learned from past records of people who resigned and people who stayed.'
                        : evidence.source === 'survey'
                          ? `The system learned from a survey of ${evidence.people} workers at other employers, ${evidence.left} of whom had resigned. Your people may be different, so use this to decide who to talk to first.`
                          : `The system learned from your own records of ${evidence.people} people, ${evidence.left} of whom resigned.`}{' '}
                    {readsQuarterly(score)
                        ? 'It cannot see how they get on with their manager and team, job offers, or what is happening at home.'
                        : 'It cannot see their workload, how they get on with their manager and team, job offers, or what is happening at home.'}
                </p>
            </BreakdownSection>
        </>
    );
}

/**
 * The behavioural indicators by their official names, and whether each counts in the
 * score (ADR 0101): what was tested and left out is shown with the reason, not hidden.
 */
function SignsCounted({ score, run }: { score: RiskScore; run: RiskRun }) {
    const definitions = run.reference?.indicators ?? [];
    const signs = readSigns(score).filter((sign) =>
        definitions.some((d) => d.key === sign.key),
    );

    if (signs.length === 0) {
        return null;
    }

    return (
        <BreakdownSection
            title="Which signs count in the score"
            description="Signs of how someone may be feeling, by the name research gives them: from their own quarterly answers, or from their record."
        >
            <TableCard>
                <DataTable>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Sign</TableHead>
                            <TableHead className="hidden sm:table-cell">
                                Level
                            </TableHead>
                            <TableHead>In the score?</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {signs.map((sign) => {
                            const definition = definitions.find(
                                (d) => d.key === sign.key,
                            )!;
                            const points = sign.reading.points;

                            return (
                                <TableRow key={sign.key}>
                                    <TableCell className="align-top text-sm whitespace-normal">
                                        {definition.label}
                                        <span className="block text-xs text-muted-foreground">
                                            {sign.label}
                                        </span>
                                        <span className="block text-xs text-muted-foreground sm:hidden">
                                            {sign.reading.level}
                                        </span>
                                    </TableCell>
                                    <TableCell className="hidden align-top text-sm whitespace-normal sm:table-cell">
                                        {sign.reading.level}
                                        <span className="block text-xs text-muted-foreground">
                                            {SIGN_STRENGTHS[sign.strength]}
                                        </span>
                                    </TableCell>
                                    <TableCell className="align-top text-sm whitespace-normal">
                                        {sign.reading.read === 'none' ? (
                                            <>
                                                No
                                                <span className="block text-xs leading-relaxed text-muted-foreground">
                                                    {definition.own_records &&
                                                    run.scored_by === 'general'
                                                        ? 'Only a model of your own can use this.'
                                                        : definition.not_read}
                                                </span>
                                            </>
                                        ) : (
                                            `Yes${points !== null && Math.abs(points) >= 0.5 ? `, ${formatPoints(points)} points` : ', no effect here'}`
                                        )}
                                    </TableCell>
                                </TableRow>
                            );
                        })}
                    </TableBody>
                </DataTable>
            </TableCard>
        </BreakdownSection>
    );
}
