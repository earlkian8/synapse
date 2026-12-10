import { useRouter } from 'expo-router';
import { StyleSheet, View } from 'react-native';
import Animated from 'react-native-reanimated';

import { Card } from '@/components/ui/card';
import { EmptyState, ErrorState } from '@/components/ui/empty-state';
import { ListRow, ListSection } from '@/components/ui/list';
import { Page } from '@/components/ui/page';
import { Skeleton } from '@/components/ui/skeleton';
import { AppText } from '@/components/ui/text';
import { payrollApi, peso } from '@/features/payroll/api';
import type { MyPayslipRow, MyPayslips } from '@/features/payroll/types';
import { formatDate } from '@/lib/format';
import { enter } from '@/lib/motion';
import { useQuery } from '@/lib/use-query';
import { useTheme } from '@/theme/theme';

/**
 * My payslips (ADR 0118): each released payslip, newest first, and what the
 * year has paid so far. Opening one reads it in full.
 */
export default function PayslipsScreen() {
  const router = useRouter();
  const { data, loading, refreshing, refresh, error, reload } = useQuery<{
    data: MyPayslips;
  }>(() => payrollApi.mine(), []);
  const mine = data?.data ?? null;

  return (
    <Page title="My payslips" back refreshing={refreshing} onRefresh={refresh} gap={24}>
      {loading ? (
        <>
          <Skeleton height={120} radius={20} />
          <Skeleton height={220} radius={20} />
        </>
      ) : error && !mine ? (
        <ErrorState message={error} onRetry={reload} />
      ) : mine ? (
        <>
          {mine.has_record && (
            <Animated.View entering={enter(0)}>
              <YearCard year={mine.year} />
            </Animated.View>
          )}

          {mine.payslips.length === 0 ? (
            <EmptyState
              icon="doc"
              title={mine.has_record ? 'No payslips yet' : 'No employee record'}
              message={
                mine.has_record
                  ? 'Your payslip arrives here, and you’re told, once HR releases the payroll.'
                  : 'Your account isn’t linked to an employee record, so there are no payslips. Ask HR to link it.'
              }
            />
          ) : (
            <Animated.View entering={enter(1)}>
              <ListSection header="Payslips">
                {mine.payslips.map((slip) => (
                  <ListRow
                    key={slip.hashid}
                    title={title(slip)}
                    subtitle={`Paid ${formatDate(slip.run.pay_date)}${slip.viewed ? '' : ', new'}`}
                    value={peso(slip.net)}
                    onPress={() =>
                      router.push({
                        pathname: '/payslips/[id]',
                        params: { id: slip.hashid },
                      })
                    }
                    accessibilityLabel={`${title(slip)}, net pay ${peso(slip.net)}, paid ${formatDate(slip.run.pay_date)}${slip.viewed ? '' : ', not opened yet'}`}
                  />
                ))}
              </ListSection>
            </Animated.View>
          )}
        </>
      ) : null}
    </Page>
  );
}

function title(slip: MyPayslipRow): string {
  return slip.run.kind === 'regular' ? slip.run.period_label : `${slip.run.kind_label}, ${slip.run.period_label}`;
}

function YearCard({ year }: { year: MyPayslips['year'] }) {
  const { colors } = useTheme();

  return (
    <Card style={styles.year}>
      <AppText variant="footnote" tone="secondary">
        Take-home pay in {year.year}
      </AppText>
      <AppText variant="title1">{peso(year.net)}</AppText>
      <View style={[styles.split, { borderTopColor: colors.separator }]}>
        <View style={styles.flex}>
          <AppText variant="caption" tone="secondary">
            Gross pay
          </AppText>
          <AppText variant="subheadline">{peso(year.gross)}</AppText>
        </View>
        <View style={styles.flex}>
          <AppText variant="caption" tone="secondary">
            Tax withheld
          </AppText>
          <AppText variant="subheadline">{peso(year.tax)}</AppText>
        </View>
      </View>
    </Card>
  );
}

const styles = StyleSheet.create({
  year: { gap: 2 },
  split: {
    flexDirection: 'row',
    gap: 12,
    marginTop: 12,
    paddingTop: 12,
    borderTopWidth: StyleSheet.hairlineWidth,
  },
  flex: { flex: 1, gap: 2 },
});
