import * as Haptics from 'expo-haptics';
import { StyleSheet, View } from 'react-native';

import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { useConfirm } from '@/components/ui/confirm';
import { ListRow, ListSection } from '@/components/ui/list';
import { AppText } from '@/components/ui/text';
import { useToast } from '@/components/ui/toast';
import { ToneWell } from '@/components/ui/tone-well';
import { PUNCH_META } from '@/features/attendance/punch-meta';
import { punchQueue, usePunchQueueStatus, type QueuedPunch } from '@/features/attendance/punch-queue';
import { formatAgo, formatTime } from '@/lib/format';
import { useTheme } from '@/theme/theme';

/**
 * The punches saved on this phone and not yet sent (ADR 0040). The card says
 * why the last try didn't get through, and every punch can be taken off the
 * phone (ADR 0116): a punch that can't be sent must not keep somebody from
 * punching again.
 */
export function QueuedPunches({ punches, timeZone }: { punches: QueuedPunch[]; timeZone?: string | null }) {
  const { spacing, status } = useTheme();
  const toast = useToast();
  const confirm = useConfirm();
  const { sending, failure } = usePunchQueueStatus();
  const one = punches.length === 1;

  // Send what is waiting now, and say how it went. A refusal, or a punch sent
  // without its selfie, is told by the queue runner, whoever sent the punch.
  const send = async () => {
    const result = await punchQueue.flush();

    if (result.failure) {
      toast.show(
        `${result.failure.reason} ${result.waiting === 1 ? 'Your punch is' : `${result.waiting} punches are`} still saved on this phone and will be sent automatically.`,
        'error',
      );
    } else if (result.sent > 0) {
      void Haptics.notificationAsync(Haptics.NotificationFeedbackType.Success);
      toast.show(result.sent === 1 ? 'Punch sent.' : `${result.sent} punches sent.`, 'success');
    }
  };

  const remove = (punch: QueuedPunch, index: number) => {
    const label = PUNCH_META[punch.type].label;
    const at = formatTime(punch.punched_at, timeZone);
    const after = punches.length - index - 1;
    const outOfOrder =
      after > 0
        ? ` The ${after === 1 ? 'punch' : `${after} punches`} you made after it may then be refused as out of order.`
        : '';

    void confirm({
      title: `Remove your ${label} at ${at}?`,
      message: `It hasn’t reached SYNAPSE, and once removed it won’t be recorded. You can punch again, or ask HR to correct the day.${outOfOrder}`,
      confirmLabel: 'Remove punch',
      destructive: true,
      onConfirm: async () => {
        const removed = await punchQueue.discard(punch.client_id);

        if (removed) {
          toast.show(`${label} at ${at} removed from this phone.`, 'success');
        } else {
          toast.show('That punch was no longer waiting to send.', 'info');
        }
      },
    });
  };

  return (
    <View style={{ gap: spacing.md }}>
      <Card style={styles.head}>
        <ToneWell icon="offline" color={status.late} />
        <View style={styles.flex}>
          <AppText variant="headline">
            {punches.length} {one ? 'punch' : 'punches'} waiting to send
          </AppText>
          <AppText variant="footnote" tone="secondary">
            {failure
              ? `Last try at ${formatTime(failure.at, timeZone)}: ${failure.reason} It keeps trying.`
              : `Saved on this phone with the time you made ${one ? 'it' : 'them'}, and sent as soon as there’s a connection.`}
          </AppText>
        </View>
        <Button
          label={sending ? 'Sending' : 'Send'}
          icon="send"
          variant="gray"
          size="sm"
          fullWidth={false}
          loading={sending}
          disabled={sending}
          onPress={() => void send()}
        />
      </Card>

      <ListSection withIcons footer="A punch you remove is never recorded. Remove one only if you can’t wait for it to send.">
        {punches.map((punch, index) => {
          const meta = PUNCH_META[punch.type];
          const at = formatTime(punch.punched_at, timeZone);

          return (
            <ListRow
              key={punch.client_id}
              icon={meta.icon}
              iconColor={meta.color}
              title={meta.label}
              subtitle={`${at} · ${formatAgo(punch.punched_at, timeZone)}${punch.photoUri ? ' · with selfie' : ''}`}
              accessory={
                <Button
                  label="Remove"
                  variant="destructive"
                  size="sm"
                  fullWidth={false}
                  haptic="light"
                  accessibilityHint={`Takes your ${meta.label} at ${at} off this phone without sending it.`}
                  onPress={() => remove(punch, index)}
                />
              }
            />
          );
        })}
      </ListSection>
    </View>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1 },
  head: { flexDirection: 'row', alignItems: 'center', gap: 12 },
});
