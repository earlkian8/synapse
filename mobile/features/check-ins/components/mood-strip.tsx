import { StyleSheet, View } from 'react-native';

import { AppText } from '@/components/ui/text';
import { Touchable } from '@/components/ui/touchable';
import { useTheme } from '@/theme/theme';
import type { CheckInRhythm, CheckInSlot } from '@/types/api';

import { MOOD_WORDS } from '../meta';
import { MoodFace } from './mood-face';

const WEEKDAYS = ['M', 'T', 'W', 'T', 'F', 'S', 'S'];

const OFF_WORDS = { rest_day: 'rest day', holiday: 'holiday', leave: 'on leave' } as const;

/**
 * One's own check-ins as faces (ADR 0102, 0120), oldest first, at the company's
 * rhythm: twelve months, twelve weeks, eight quarters across the card — or, under a
 * daily rhythm, the last four weeks as a calendar, a day that asked nothing drawn
 * as a dash apart from one that was missed. Tapping an answered period opens what
 * was told then.
 */
export function MoodStrip({
  rhythm,
  slots,
  selected,
  onSelect,
}: {
  rhythm: CheckInRhythm;
  slots: CheckInSlot[];
  selected: string | null;
  onSelect: (period: string) => void;
}) {
  const { colors } = useTheme();
  const daily = rhythm === 'daily';
  const rows = daily ? chunk(slots, 7) : [slots];

  return (
    <View style={styles.strip}>
      {daily && (
        <View style={styles.row} importantForAccessibility="no-hide-descendants">
          {WEEKDAYS.map((day, i) => (
            <AppText key={i} variant="caption2" tone="tertiary" style={styles.weekday}>
              {day}
            </AppText>
          ))}
        </View>
      )}
      {rows.map((row) => (
        <View key={row[0]?.period} style={styles.row}>
          {row.map((slot) => {
            const answered = slot.status === 'answered' && slot.mood !== null;
            const on = selected === slot.period;
            const quiet = slot.status === 'off' || slot.status === 'upcoming';
            return (
              <Touchable
                key={slot.period}
                onPress={() => answered && onSelect(slot.period)}
                disabled={!answered}
                haptic="selection"
                scaleTo={0.9}
                accessibilityRole="button"
                accessibilityState={{ selected: on, disabled: !answered }}
                accessibilityLabel={`${slot.title}: ${describe(slot)}`}
                style={[styles.slot, on && { backgroundColor: colors.fill }]}
              >
                {quiet ? (
                  <View style={styles.quiet}>
                    <View
                      style={
                        slot.status === 'off'
                          ? [styles.dash, { backgroundColor: colors.textTertiary }]
                          : [styles.pip, { backgroundColor: colors.fill }]
                      }
                    />
                  </View>
                ) : (
                  <MoodFace mood={answered ? slot.mood : null} size={daily ? 28 : 24} label="" />
                )}
                <AppText variant="caption2" tone={on ? undefined : 'secondary'} numberOfLines={1}>
                  {short(rhythm, slot.label)}
                </AppText>
                <View style={[styles.dot, { backgroundColor: slot.status === 'open' ? colors.text : 'transparent' }]} />
              </Touchable>
            );
          })}
        </View>
      ))}
    </View>
  );
}

/** Twelve across a phone: a month's initial, a week's day of the month, "Q4". */
function short(rhythm: CheckInRhythm, label: string): string {
  if (rhythm === 'monthly') return label.slice(0, 1);
  return label.split(' ')[0];
}

/** What became of a period, in words. */
function describe(slot: CheckInSlot): string {
  switch (slot.status) {
    case 'answered':
      return slot.mood ? MOOD_WORDS[slot.mood - 1] : 'checked in';
    case 'open':
      return 'still to answer';
    case 'off':
      return slot.off ? OFF_WORDS[slot.off] : 'nothing asked';
    case 'upcoming':
      return 'not yet';
    default:
      return 'no check-in';
  }
}

function chunk<T>(items: T[], size: number): T[][] {
  const out: T[][] = [];
  for (let i = 0; i < items.length; i += size) out.push(items.slice(i, i + size));
  return out;
}

const styles = StyleSheet.create({
  strip: { gap: 2 },
  row: { flexDirection: 'row' },
  weekday: { flex: 1, textAlign: 'center' },
  slot: { flex: 1, alignItems: 'center', gap: 4, paddingVertical: 6, borderRadius: 10 },
  quiet: { width: 28, height: 28, alignItems: 'center', justifyContent: 'center' },
  dash: { width: 10, height: 2, borderRadius: 1 },
  pip: { width: 5, height: 5, borderRadius: 2.5 },
  dot: { width: 4, height: 4, borderRadius: 2 },
});
