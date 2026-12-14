import { LinearGradient } from 'expo-linear-gradient';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { StyleSheet, View } from 'react-native';
import Animated from 'react-native-reanimated';

import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { EmptyState, ErrorState } from '@/components/ui/empty-state';
import { ListRow, ListSection } from '@/components/ui/list';
import { Page } from '@/components/ui/page';
import { Skeleton } from '@/components/ui/skeleton';
import { AppText } from '@/components/ui/text';
import { checkInsApi } from '@/features/check-ins/api';
import { MoodFace } from '@/features/check-ins/components/mood-face';
import { MoodStrip } from '@/features/check-ins/components/mood-strip';
import { answerLabel, monthName, MOOD_WORDS } from '@/features/check-ins/meta';
import { useReloadOnReturn } from '@/features/training/use-reload-on-return';
import { enter } from '@/lib/motion';
import { useQuery } from '@/lib/use-query';
import { useTheme } from '@/theme/theme';
import type { CheckInOverview, MyCheckIn } from '@/types/api';

/**
 * My check-in (ADR 0102), the web's on the phone: this period — at the company's
 * rhythm (ADR 0120) — on the screen's one hero card (waiting, how it was told with a
 * way to change it, or a day that asks nothing), one's recent periods as faces, the
 * chosen one's answers, and who can see them.
 */
export default function CheckInScreen() {
  const router = useRouter();
  const { spacing } = useTheme();
  const { data, loading, refreshing, refresh, error, reload } = useQuery(() => checkInsApi.overview(), []);
  useReloadOnReturn(reload);
  const overview = data?.data ?? null;
  const [picked, setPicked] = useState<string | null>(null);

  const entries = overview?.entries ?? [];
  const shown =
    (picked ? entries.find((c) => c.period === picked && c.rhythm === overview?.rhythm) : entries[0]) ?? null;
  const counted = (overview?.slots ?? []).filter((s) => s.status === 'answered' || s.status === 'missed' || s.status === 'open');

  return (
    <Page title="Check-in" back refreshing={refreshing} onRefresh={refresh} gap={24}>
      {loading ? (
        <>
          <Skeleton height={220} radius={28} />
          <Skeleton height={80} radius={20} />
        </>
      ) : error && !overview ? (
        <ErrorState message={error} onRetry={reload} />
      ) : !overview ? null : !overview.has_employee ? (
        <EmptyState icon="person" title="Not linked to an employee" message="Check-ins belong to employees. Ask HR to link your account." />
      ) : !overview.enabled && entries.length === 0 ? (
        <EmptyState icon="info" title="Check-ins are off" message="Your company hasn’t turned on check-ins." />
      ) : (
        <>
          <Animated.View entering={enter(0)}>
            <ThisMonth overview={overview} onAnswer={(edit) => router.push({ pathname: '/check-in/answer', params: edit ? { edit: '1' } : {} })} />
          </Animated.View>

          {entries.length > 0 && (
            <Animated.View entering={enter(1)} style={{ gap: spacing.sm }}>
              <View style={styles.heading}>
                <AppText variant="headline">{overview.strip_label}</AppText>
                <AppText variant="footnote" tone="secondary">
                  {counted.filter((s) => s.status === 'answered').length} of {counted.length}
                </AppText>
              </View>
              <Card>
                <MoodStrip
                  rhythm={overview.rhythm}
                  slots={overview.slots}
                  selected={shown?.rhythm === overview.rhythm ? shown.period : null}
                  onSelect={setPicked}
                />
              </Card>
              {shown && <EntryAnswers checkIn={shown} overview={overview} />}
            </Animated.View>
          )}

          <Animated.View entering={enter(2)}>
            <ListSection header="Who sees your check-in" withIcons>
              <ListRow icon="eye" title="You" subtitle="Your answers and your notes, every check-in." wrap />
              <ListRow
                icon="people"
                title="HR and department heads"
                subtitle="Results for groups of five or more, never one person’s."
                wrap
              />
              <ListRow icon="eyeSlash" title="Nobody else" subtitle="Not your record, not the assistant, not exports." wrap />
              {overview.pulse?.enabled && (
                <ListRow
                  icon="eye"
                  title="The quarterly questions are different"
                  subtitle={
                    overview.pulse.current && overview.pulse.current.answered > 0
                      ? `You answered ${overview.pulse.current.answered} of ${overview.pulse.questions.length} for ${overview.pulse.quarter_label}. They go into how HR reads your risk of leaving, with the answers that moved it. Never exported.`
                      : 'If you answer them, they go into how HR reads your risk of leaving, with the answers that moved it. Never exported. Skip any, or all of them.'
                  }
                  wrap
                />
              )}
            </ListSection>
          </Animated.View>
        </>
      )}
    </Page>
  );
}

/** This period on the hero card: waiting, as it was told, or a day that asks nothing. */
function ThisMonth({ overview, onAnswer }: { overview: CheckInOverview; onAnswer: (edit: boolean) => void }) {
  const { colors, radius, squircle } = useTheme();
  const current = overview.current;
  const daily = overview.rhythm === 'daily';
  const days = daily ? 'today' : `${overview.days_left} ${overview.days_left === 1 ? 'day' : 'days'}`;
  const off = overview.off !== null && !current;
  const going =
    overview.rhythm === 'monthly'
      ? `How’s ${monthName(overview.period)} going?`
      : overview.rhythm === 'fortnightly'
        ? 'How are these two weeks going?'
        : daily
          ? 'How’s work today?'
          : `How’s ${overview.period_noun} going?`;
  const asks = overview.full
    ? overview.pulse?.ask && !overview.pulse.current
      ? 'Six quick questions, and this quarter’s eight.'
      : 'Six quick questions, about a minute.'
    : 'One question: just the mood.';

  return (
    <LinearGradient
      colors={colors.hero}
      start={{ x: 0, y: 0 }}
      end={{ x: 1, y: 1 }}
      style={[styles.hero, { borderRadius: radius.xl }, squircle]}
    >
      <View style={styles.heroTop}>
        <View style={styles.flex}>
          <AppText variant="footnote" color={colors.onHeroSecondary}>
            {overview.period_label}
          </AppText>
          <AppText variant="title1" color={colors.onHero}>
            {current ? MOOD_WORDS[current.answers.mood - 1] : off ? 'No check-in today' : going}
          </AppText>
          <AppText variant="subheadline" color={colors.onHeroSecondary}>
            {current
              ? daily
                ? 'Checked in. You can change it until the end of today.'
                : `Checked in. You can change it for ${days} more.`
              : !overview.enabled
                ? 'Check-ins are turned off.'
                : off
                  ? `Today is ${overview.off_label}. Your next check-in opens on your next working day.`
                  : daily
                    ? `${asks} Answer it today.`
                    : `${asks} ${days} left.`}
          </AppText>
        </View>
        <MoodFace mood={current?.answers.mood ?? null} size={92} />
      </View>
      {overview.enabled && !off && (
        <Button
          label={current ? 'Change my answers' : 'Check in'}
          variant={current ? 'gray' : 'tint'}
          onPress={() => onAnswer(!!current)}
          fullWidth
        />
      )}
    </LinearGradient>
  );
}

/** One check-in's answers, as it was told; a quick one holds the mood alone. */
function EntryAnswers({ checkIn, overview }: { checkIn: MyCheckIn; overview: CheckInOverview }) {
  const options = (key: string) => overview.all_questions.find((q) => q.key === key)?.options;
  const full = checkIn.full !== false;

  return (
    <ListSection
      header={checkIn.period_label ?? monthName(checkIn.period, true)}
      footer={full ? undefined : 'The mood alone. The other questions come with your first check-in of each month.'}
    >
      <ListRow title="Mood" value={MOOD_WORDS[checkIn.answers.mood - 1]} />
      {full && checkIn.answers.satisfaction !== null && (
        <ListRow title="Job satisfaction" value={answerLabel(options('satisfaction'), checkIn.answers.satisfaction)} />
      )}
      {full && checkIn.engagement !== null && <ListRow title="Engagement" value={`${checkIn.engagement.toFixed(1)} of 6`} />}
      {full && checkIn.answers.leave_thoughts !== null && (
        <ListRow title="Considered leaving" value={answerLabel(options('leave_thoughts'), checkIn.answers.leave_thoughts)} />
      )}
      {checkIn.note ? <ListRow title={checkIn.note} subtitle="Your note · only you can read it" wrap /> : null}
    </ListSection>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1 },
  heading: { flexDirection: 'row', alignItems: 'baseline', justifyContent: 'space-between', paddingHorizontal: 4 },
  hero: { padding: 20, gap: 18 },
  heroTop: { flexDirection: 'row', alignItems: 'center', gap: 12 },
});
