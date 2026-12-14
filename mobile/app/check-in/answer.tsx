import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { StyleSheet, View } from 'react-native';
import Animated, { FadeIn } from 'react-native-reanimated';

import { Button } from '@/components/ui/button';
import { ErrorState } from '@/components/ui/empty-state';
import { Icon } from '@/components/ui/icon';
import { Input } from '@/components/ui/input';
import { ListRow, ListSection } from '@/components/ui/list';
import { BarTextButton, Page } from '@/components/ui/page';
import { Skeleton } from '@/components/ui/skeleton';
import { AppText } from '@/components/ui/text';
import { useToast } from '@/components/ui/toast';
import { Touchable } from '@/components/ui/touchable';
import { checkInsApi } from '@/features/check-ins/api';
import { MoodFace } from '@/features/check-ins/components/mood-face';
import { answerLabel, monthName, MOOD_WORDS } from '@/features/check-ins/meta';
import { ApiError } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { useQuery } from '@/lib/use-query';
import { useTheme } from '@/theme/theme';
import type { CheckInAnswers, CheckInQuestion, PulseAnswers, PulseKey, PulseOverview, PulseQuestion } from '@/types/api';

/** The most a private note may hold (CheckInQuestions::NOTE_MAX). */
const NOTE_MAX = 500;

/** Whether the quarterly questions are taken this time: not yet asked, answering, or put off. */
type PulseMode = 'undecided' | 'answering' | 'declined';

/** The answers a check-in asks, out of whatever is at hand; a skipped (null) one left out. */
function asked(questions: CheckInQuestion[], answers: Partial<Record<CheckInQuestion['key'], number | null>>) {
  const out: Partial<CheckInAnswers> = {};
  for (const q of questions) {
    const value = answers[q.key];
    if (value !== null && value !== undefined) out[q.key] = value;
  }
  return out;
}

/**
 * This period's check-in (ADR 0102), one question to a page, at the company's rhythm
 * (ADR 0120): all six questions, or the mood alone once the month's six are given —
 * then straight to the read-back. The face above the mood question wears the answer;
 * nothing else moves it. Choosing moves on by itself; the last page reads every answer
 * back, with a note only the person can read, before anything is saved. `?edit=1`
 * opens on the read-back with this period's answers.
 *
 * Once a quarter the quarterly questions come after a full check-in (ADR 0115). They
 * are not confidential, so a page says so first and offers to put them off; every one
 * can be skipped. Their pages carry an eye, not a lock.
 */
export default function AnswerCheckInScreen() {
  const params = useLocalSearchParams<{ edit?: string; mood?: string }>();
  const router = useRouter();
  const toast = useToast();
  const { colors, spacing } = useTheme();
  const { refresh } = useAuth();

  const { data, loading, error, reload } = useQuery(() => checkInsApi.overview(), []);
  const overview = data?.data ?? null;
  const questions = overview?.questions ?? [];
  const pulse: PulseOverview | null = overview?.pulse?.ask ? overview.pulse : null;
  const given = pulse?.current ?? null;

  const editing = params.edit === '1' && !!overview?.current;
  // Started from a face on Home: that mood is chosen, and the next question waits.
  const preset = Number(params.mood);
  const fromHome = !editing && preset >= 1 && preset <= 5;
  const [answers, setAnswers] = useState<Partial<CheckInAnswers> | null>(null);
  const [pulseAnswers, setPulseAnswers] = useState<Partial<PulseAnswers> | null>(null);
  const [mode, setMode] = useState<PulseMode | null>(null);
  const [note, setNote] = useState<string | null>(null);
  const [step, setStep] = useState<number | null>(null);
  const [returning, setReturning] = useState(false);
  const [saving, setSaving] = useState(false);

  // Seeded from this period's answers (and this quarter's) once they arrive — only the
  // ones this check-in asks, so a quick one sends the mood alone (ADR 0120).
  const current: Partial<CheckInAnswers> =
    answers ?? (editing ? asked(questions, overview!.current!.answers) : fromHome ? { mood: preset } : {});
  const currentPulse: Partial<PulseAnswers> = pulseAnswers ?? given?.answers ?? {};
  const pulseMode: PulseMode = mode ?? (given ? (given.answered > 0 ? 'answering' : 'declined') : 'undecided');
  const currentNote = note ?? (editing ? (overview?.current?.note ?? '') : '');

  // The pages: the check-in's questions (six, or the mood alone), then the gate and
  // (when taken) the quarterly eight, then the read-back.
  const gateAt = pulse ? questions.length : -1;
  const pulseCount = pulse && pulseMode === 'answering' ? pulse.questions.length : 0;
  const reviewAt = questions.length + (pulse ? 1 + pulseCount : 0);
  const at = Math.min(step ?? (editing ? reviewAt : fromHome ? 1 : 0), reviewAt);
  const question: CheckInQuestion | null = at < questions.length ? questions[at] : null;
  const onGate = at === gateAt;
  const pulseQuestion = pulse && at > gateAt && at < reviewAt && gateAt >= 0 ? pulse.questions[at - gateAt - 1] : null;

  const advance = () => {
    const next = returning ? reviewAt : at + 1;
    setReturning(false);
    setTimeout(() => setStep(next), 220);
  };

  const choose = (key: CheckInQuestion['key'], value: number) => {
    setAnswers({ ...current, [key]: value });
    advance();
  };

  const choosePulse = (key: PulseKey, value: number | null) => {
    setPulseAnswers({ ...currentPulse, [key]: value });
    advance();
  };

  const takePulse = (take: boolean) => {
    setMode(take ? 'answering' : 'declined');
    setReturning(false);
    // Answering: the first quarterly question. Putting them off removes those pages,
    // so the same place is the read-back.
    setStep(gateAt + 1);
  };

  const save = async () => {
    setSaving(true);
    // Every quarterly answer is sent, a skipped one as null; put off, all null.
    const sent =
      pulse && pulseMode !== 'undecided'
        ? (Object.fromEntries(
            pulse.questions.map((q) => [q.key, pulseMode === 'answering' ? (currentPulse[q.key] ?? null) : null]),
          ) as PulseAnswers)
        : null;
    try {
      const response = await checkInsApi.save(asked(questions, current), currentNote.trim() || null, sent);
      toast.show(response.message, 'success');
      void refresh();
      router.back();
    } catch (e) {
      toast.show(e instanceof ApiError ? e.message : 'Couldn’t save your check-in. Try again.', 'error');
    } finally {
      setSaving(false);
    }
  };

  const progressLabel = question
    ? questions.length === 1
      ? 'One question'
      : `Question ${at + 1} of ${questions.length}`
    : onGate
      ? 'Once a quarter'
      : pulseQuestion
        ? `Quarterly question ${at - gateAt} of ${pulseCount}`
        : 'Read it back';

  return (
    <Page
      title={overview ? overview.period_label : 'Check-in'}
      largeTitle={false}
      modal
      left={<BarTextButton label="Cancel" onPress={() => router.back()} />}
      gap={20}
    >
      {loading ? (
        <>
          <Skeleton height={8} radius={4} />
          <Skeleton height={320} radius={20} />
        </>
      ) : error && !overview ? (
        <ErrorState message={error} onRetry={reload} />
      ) : !overview ? null : (
        <>
          <View style={styles.progress} accessibilityLabel={progressLabel}>
            {questions.map((q, i) => (
              <View
                key={q.key}
                style={[
                  styles.segment,
                  { backgroundColor: i === at ? colors.text : current[q.key] !== undefined ? colors.textTertiary : colors.fill },
                ]}
              />
            ))}
            {pulse && (
              <>
                <Icon name="eye" size={12} color={colors.textSecondary} />
                {(pulseCount > 0 ? pulse.questions : [null as PulseQuestion | null]).map((q, i) => {
                  const index = gateAt + (q ? i + 1 : 0);
                  const done = q ? currentPulse[q.key] !== undefined : pulseMode !== 'undecided';
                  return (
                    <View
                      key={q?.key ?? 'gate'}
                      style={[
                        styles.segment,
                        styles.open,
                        {
                          borderColor: index === at ? colors.text : done ? colors.textTertiary : colors.fill,
                          backgroundColor: index === at ? colors.fill : 'transparent',
                        },
                      ]}
                    />
                  );
                })}
              </>
            )}
          </View>

          {question ? (
            <Animated.View key={question.key} entering={FadeIn.duration(220)} style={{ gap: spacing.xl }}>
              <View style={{ gap: spacing.xs }}>
                <AppText variant="footnote" tone="secondary">
                  {question.lead ? `${progressLabel} · ${question.lead}` : progressLabel}
                </AppText>
                <AppText variant="title2">{question.prompt}</AppText>
              </View>

              {question.key === 'mood' ? (
                <MoodPicker value={current.mood} onChoose={(v) => choose('mood', v)} />
              ) : (
                <ListSection>
                  {question.options.map((option) => (
                    <ListRow
                      key={option.value}
                      title={option.label}
                      subtitle={option.hint ?? undefined}
                      selected={current[question.key] === option.value}
                      onPress={() => choose(question.key, option.value)}
                      chevron={false}
                    />
                  ))}
                </ListSection>
              )}

              <View style={styles.footer}>
                {at > 0 && <Button label="Back" variant="plain" size="sm" onPress={() => setStep(at - 1)} />}
                <View style={styles.flex} />
                {current[question.key] !== undefined && (
                  <Button label="Next" variant="gray" size="sm" onPress={() => setStep(at + 1)} />
                )}
              </View>
            </Animated.View>
          ) : onGate && pulse ? (
            <Animated.View key="gate" entering={FadeIn.duration(220)} style={{ gap: spacing.xl }}>
              <View style={{ gap: spacing.xs }}>
                <AppText variant="footnote" tone="secondary">
                  {pulse.quarter_label}
                </AppText>
                <AppText variant="title2">Eight more, once a quarter</AppText>
                <AppText variant="subheadline" tone="secondary">
                  {pulse.purpose}
                </AppText>
              </View>

              <View style={[styles.notice, { borderColor: colors.textTertiary }]}>
                <Icon name="eye" size={16} color={colors.text} />
                <AppText variant="subheadline" style={styles.flex}>
                  {pulse.notice}
                </AppText>
              </View>

              <View style={{ gap: spacing.sm }}>
                <Button
                  label="Answer them"
                  variant={pulseMode === 'declined' ? 'gray' : 'tint'}
                  onPress={() => takePulse(true)}
                  fullWidth
                />
                <Button label="Not this quarter" variant="plain" onPress={() => takePulse(false)} fullWidth />
              </View>
              <AppText variant="footnote" tone="secondary">
                Putting them off asks again in {monthName(pulse.next_quarter)}. Either way, your other answers stay
                confidential.
              </AppText>

              <View style={styles.footer}>
                <Button label="Back" variant="plain" size="sm" onPress={() => setStep(at - 1)} />
              </View>
            </Animated.View>
          ) : pulseQuestion ? (
            <Animated.View key={pulseQuestion.key} entering={FadeIn.duration(220)} style={{ gap: spacing.xl }}>
              <View style={{ gap: spacing.xs }}>
                <AppText variant="footnote" tone="secondary">
                  {`Quarterly question ${at - gateAt} of ${pulseCount}`}
                </AppText>
                <AppText variant="title2">{pulseQuestion.prompt}</AppText>
              </View>

              <ListSection
                footer={currentPulse[pulseQuestion.key] === null ? 'Skipped. Choose an answer if you change your mind.' : undefined}
              >
                {pulseQuestion.options.map((option) => (
                  <ListRow
                    key={option.value}
                    title={option.label}
                    selected={currentPulse[pulseQuestion.key] === option.value}
                    onPress={() => choosePulse(pulseQuestion.key, option.value)}
                    chevron={false}
                  />
                ))}
              </ListSection>

              <View style={styles.footer}>
                <Button label="Back" variant="plain" size="sm" onPress={() => setStep(at - 1)} />
                <View style={styles.flex} />
                {currentPulse[pulseQuestion.key] === undefined || currentPulse[pulseQuestion.key] === null ? (
                  <Button label="Skip this one" variant="gray" size="sm" onPress={() => choosePulse(pulseQuestion.key, null)} />
                ) : (
                  <Button label="Next" variant="gray" size="sm" onPress={() => setStep(at + 1)} />
                )}
              </View>

              <View style={styles.lock}>
                <Icon name="eye" size={13} color={colors.textSecondary} />
                <AppText variant="footnote" tone="secondary" style={styles.flex}>
                  Not confidential. These go into how HR reads your risk of leaving, with the answers that moved it.
                </AppText>
              </View>
            </Animated.View>
          ) : (
            <Animated.View entering={FadeIn.duration(220)} style={{ gap: spacing.xl }}>
              <View style={styles.review}>
                <MoodFace mood={current.mood ?? null} size={88} />
                <View style={styles.flex}>
                  <AppText variant="title2">{current.mood ? MOOD_WORDS[current.mood - 1] : 'Your check-in'}</AppText>
                  <AppText variant="footnote" tone="secondary">
                    Read it back. Tap an answer to change it.
                  </AppText>
                </View>
              </View>

              <ListSection>
                {questions.map((q, i) => (
                  <ListRow
                    key={q.key}
                    title={answerLabel(q.options, current[q.key] ?? -1)}
                    subtitle={q.prompt}
                    wrap
                    onPress={() => {
                      setReturning(true);
                      setStep(i);
                    }}
                  />
                ))}
              </ListSection>

              {pulse && (
                <ListSection header="This quarter’s questions" footer={pulse.notice}>
                  {pulseMode === 'answering' ? (
                    pulse.questions.map((q, i) => {
                      const value = currentPulse[q.key];
                      return (
                        <ListRow
                          key={q.key}
                          title={value === null || value === undefined ? 'Skipped' : answerLabel(q.options, value)}
                          subtitle={q.prompt}
                          wrap
                          onPress={() => {
                            setReturning(true);
                            setStep(gateAt + 1 + i);
                          }}
                        />
                      );
                    })
                  ) : (
                    <ListRow
                      icon="eye"
                      title={pulseMode === 'declined' ? 'Not this quarter' : 'Not answered yet'}
                      subtitle={
                        pulseMode === 'declined'
                          ? `Asked again in ${monthName(pulse.next_quarter)}. Tap to answer them after all.`
                          : 'Tap to answer them, or to put them off.'
                      }
                      wrap
                      onPress={() => {
                        setReturning(false);
                        setStep(gateAt);
                      }}
                    />
                  )}
                </ListSection>
              )}

              <Input
                label="A note for yourself (optional)"
                hint="Only you can read it."
                value={currentNote}
                onChangeText={(text) => setNote(text.slice(0, NOTE_MAX))}
                placeholder={`What made ${overview?.period_noun ?? 'it'} what it was?`}
                multiline
                maxLength={NOTE_MAX}
              />

              <Button
                label={editing ? 'Save changes' : 'Save check-in'}
                onPress={() => void save()}
                loading={saving}
                disabled={saving || questions.some((q) => current[q.key] === undefined)}
                fullWidth
                size="lg"
              />
              <View style={styles.lock}>
                <Icon name="lock" size={13} color={colors.textSecondary} />
                <AppText variant="footnote" tone="secondary" style={styles.flex}>
                  Confidential. No one at your company sees your check-in answers, only results for groups of five or
                  more.
                </AppText>
              </View>
            </Animated.View>
          )}
        </>
      )}
    </Page>
  );
}

/** Five faces in a row, each mood's word under it, and the chosen one large above. */
function MoodPicker({ value, onChoose }: { value: number | undefined; onChoose: (value: number) => void }) {
  const { colors, spacing } = useTheme();

  return (
    <View style={{ gap: spacing.xxl }}>
      <View style={styles.hero}>
        <MoodFace mood={value ?? null} size={148} />
        <AppText variant="title1" accessibilityLiveRegion="polite">
          {value ? MOOD_WORDS[value - 1] : ' '}
        </AppText>
      </View>
      <View style={styles.moods} accessibilityRole="radiogroup">
        {MOOD_WORDS.map((word, i) => {
          const mood = i + 1;
          const on = value === mood;
          return (
            <Touchable
              key={word}
              onPress={() => onChoose(mood)}
              haptic="selection"
              scaleTo={0.92}
              accessibilityRole="radio"
              accessibilityState={{ checked: on }}
              accessibilityLabel={word}
              style={[styles.mood, on && { backgroundColor: colors.fill }]}
            >
              <View style={{ opacity: value !== undefined && !on ? 0.5 : 1 }}>
                <MoodFace mood={mood} size={50} label="" />
              </View>
              <AppText variant="caption" weight={on ? 'semibold' : 'regular'} tone={on ? undefined : 'secondary'}>
                {word}
              </AppText>
            </Touchable>
          );
        })}
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1 },
  progress: { flexDirection: 'row', alignItems: 'center', gap: 5 },
  segment: { flex: 1, height: 5, borderRadius: 3 },
  open: { borderWidth: 1 },
  hero: { alignItems: 'center', gap: 6 },
  moods: { flexDirection: 'row', justifyContent: 'space-between' },
  mood: { alignItems: 'center', gap: 6, paddingVertical: 8, paddingHorizontal: 2, borderRadius: 14, flex: 1 },
  footer: { flexDirection: 'row', alignItems: 'center' },
  review: { flexDirection: 'row', alignItems: 'center', gap: 16 },
  lock: { flexDirection: 'row', alignItems: 'flex-start', gap: 6 },
  notice: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: 10,
    borderWidth: 1.5,
    borderStyle: 'dashed',
    borderRadius: 14,
    padding: 14,
  },
});
