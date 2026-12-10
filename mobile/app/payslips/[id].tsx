import { useLocalSearchParams } from 'expo-router';
import * as WebBrowser from 'expo-web-browser';
import { useState } from 'react';
import { StyleSheet, View } from 'react-native';
import Animated from 'react-native-reanimated';

import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { ErrorState } from '@/components/ui/empty-state';
import { ListRow, ListSection } from '@/components/ui/list';
import { Page } from '@/components/ui/page';
import { Skeleton } from '@/components/ui/skeleton';
import { AppText } from '@/components/ui/text';
import { useToast } from '@/components/ui/toast';
import { payrollApi, peso } from '@/features/payroll/api';
import type { Payslip, PayslipLine } from '@/features/payroll/types';
import { ApiError } from '@/lib/api';
import { formatDate, formatMinutes } from '@/lib/format';
import { enter } from '@/lib/motion';
import { useQuery } from '@/lib/use-query';
import { useTheme } from '@/theme/theme';

/**
 * One of my payslips (ADR 0118): the net first, then what was earned and what
 * was taken, the days behind it, and the PDF to keep.
 */
export default function PayslipScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const toast = useToast();
  const { data, loading, refreshing, refresh, error, reload } = useQuery(() => payrollApi.one(id), [id]);
  const slip = data?.data ?? null;
  const [opening, setOpening] = useState(false);

  const openPdf = async (p: Payslip) => {
    setOpening(true);

    try {
      const link = await payrollApi.pdfLink(p.hashid);
      await WebBrowser.openBrowserAsync(link.data.url);
    } catch (e) {
      toast.show(e instanceof ApiError ? e.message : 'Couldn’t open the payslip. Try again.', 'error');
    } finally {
      setOpening(false);
    }
  };

  return (
    <Page title={slip?.run.period_label ?? 'Payslip'} largeTitle={false} back refreshing={refreshing} onRefresh={refresh} gap={20}>
      {loading ? (
        <>
          <Skeleton height={130} radius={20} />
          <Skeleton height={240} radius={20} />
          <Skeleton height={180} radius={20} />
        </>
      ) : error && !slip ? (
        <ErrorState message={error} onRetry={reload} />
      ) : slip ? (
        <>
          <Animated.View entering={enter(0)}>
            <NetCard slip={slip} />
          </Animated.View>

          <Animated.View entering={enter(1)}>
            <ListSection header="Earnings">
              {slip.earnings.map((line) => (
                <Line key={line.id} line={line} />
              ))}
              <ListRow title="Gross pay" value={peso(slip.gross)} />
            </ListSection>
          </Animated.View>

          <Animated.View entering={enter(2)}>
            <ListSection header="Deductions">
              {slip.deductions.length === 0 ? <ListRow title="None" /> : slip.deductions.map((line) => <Line key={line.id} line={line} />)}
              <ListRow title="Total deductions" value={peso(slip.total_deductions)} />
            </ListSection>
          </Animated.View>

          {slip.figures.days_worked !== undefined && (
            <Animated.View entering={enter(3)}>
              <ListSection header="The days behind it">
                <ListRow title="Days worked" value={String(slip.figures.days_worked)} />
                {!!slip.figures.paid_leave_days && <ListRow title="Paid leave" value={String(slip.figures.paid_leave_days)} />}
                {!!slip.figures.regular_holidays && <ListRow title="Regular holidays" value={String(slip.figures.regular_holidays)} />}
                {!!slip.figures.absences && <ListRow title="Absences" value={String(slip.figures.absences)} />}
                {!!slip.figures.unpaid_leave_days && <ListRow title="Unpaid leave" value={String(slip.figures.unpaid_leave_days)} />}
                {!!slip.figures.late_minutes && <ListRow title="Late" value={formatMinutes(slip.figures.late_minutes)} />}
                {!!slip.figures.undertime_minutes && <ListRow title="Undertime" value={formatMinutes(slip.figures.undertime_minutes)} />}
                {!!slip.figures.overtime_minutes && <ListRow title="Overtime" value={formatMinutes(slip.figures.overtime_minutes)} />}
              </ListSection>
            </Animated.View>
          )}

          <Animated.View entering={enter(4)}>
            <ListSection footer="Something not right? Ask HR. A payslip is corrected by running the payroll again, so the one here is always the one that counts.">
              <ListRow title={slip.pay_basis === 'daily' ? 'Daily rate' : 'Monthly rate'} value={peso(slip.rate)} />
              <ListRow title="Taxable pay" value={peso(slip.taxable)} />
              {slip.employer_cost > 0 && <ListRow title="Paid by the company on top" value={peso(slip.employer_cost)} />}
            </ListSection>
          </Animated.View>

          <Animated.View entering={enter(5)}>
            <Button label="Open the PDF" icon="doc" variant="tinted" loading={opening} onPress={() => void openPdf(slip)} />
          </Animated.View>
        </>
      ) : null}
    </Page>
  );
}

function NetCard({ slip }: { slip: Payslip }) {
  const { colors } = useTheme();

  return (
    <Card style={styles.net}>
      <AppText variant="footnote" tone="secondary">
        Net pay
      </AppText>
      <AppText variant="largeTitle" accessibilityLabel={`Net pay ${peso(slip.net)}`}>
        {peso(slip.net)}
      </AppText>
      <View style={[styles.meta, { borderTopColor: colors.separator }]}>
        <AppText variant="footnote" tone="secondary">
          {slip.run.kind === 'regular' ? '' : `${slip.run.kind_label}, `}
          {formatDate(slip.period_start)} to {formatDate(slip.period_end)}
        </AppText>
        <AppText variant="footnote" tone="secondary">
          Paid {formatDate(slip.run.pay_date)}
        </AppText>
      </View>
    </Card>
  );
}

function Line({ line }: { line: PayslipLine }) {
  const detail =
    line.quantity !== null ? `${Math.abs(line.quantity)} ${line.unit ?? ''}${line.rate !== null ? ` × ${peso(line.rate)}` : ''}`.trim() : undefined;

  return <ListRow title={line.label} subtitle={detail} value={peso(line.amount)} wrap />;
}

const styles = StyleSheet.create({
  net: { gap: 2 },
  meta: {
    marginTop: 12,
    paddingTop: 12,
    borderTopWidth: StyleSheet.hairlineWidth,
    flexDirection: 'row',
    justifyContent: 'space-between',
    gap: 12,
  },
});
