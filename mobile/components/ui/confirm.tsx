import { createContext, useCallback, useContext, useRef, useState, type ReactNode } from 'react';
import { View } from 'react-native';

import { Button } from '@/components/ui/button';
import { Sheet } from '@/components/ui/sheet';
import { useTheme } from '@/theme/theme';

export type ConfirmOptions = {
  title: string;
  /** A line under the title on what happens. */
  message?: string;
  /** What going ahead is called: "Withdraw", "Sign out". */
  confirmLabel: string;
  /** What staying put is called. "Cancel" unless the moment has a better word. */
  cancelLabel?: string;
  /** Going ahead removes or undoes something: its button is red. */
  destructive?: boolean;
  /**
   * The work itself, run while the sheet stays up with its button busy, so the
   * person sees it happen. The sheet closes once it settles, whether it worked
   * or not (say which in a toast).
   */
  onConfirm?: () => unknown;
};

type Confirm = (options: ConfirmOptions) => Promise<boolean>;

type Request = ConfirmOptions & { resolve: (answer: boolean) => void };

const ConfirmContext = createContext<Confirm | null>(null);

/**
 * The app's own confirmation, in place of the system alert: a sheet that rises
 * from the foot of the screen with the question, the action and a way back,
 * like every other sheet in the app.
 */
export function ConfirmProvider({ children }: { children: ReactNode }) {
  const { spacing } = useTheme();
  // Kept after closing, so the words stay put while the sheet leaves.
  const [request, setRequest] = useState<Request | null>(null);
  const [visible, setVisible] = useState(false);
  const [busy, setBusy] = useState(false);
  const pending = useRef<Request | null>(null);

  const confirm = useCallback<Confirm>(
    (options) =>
      new Promise<boolean>((resolve) => {
        // A question still open is answered "no" by the next one.
        pending.current?.resolve(false);

        const next = { ...options, resolve };
        pending.current = next;
        setRequest(next);
        setVisible(true);
      }),
    [],
  );

  const answer = (value: boolean) => {
    pending.current?.resolve(value);
    pending.current = null;
    setVisible(false);
  };

  const accept = async () => {
    if (!request || busy) return;

    if (request.onConfirm) {
      setBusy(true);
      try {
        await request.onConfirm();
      } finally {
        setBusy(false);
      }
    }

    answer(true);
  };

  return (
    <ConfirmContext.Provider value={confirm}>
      {children}

      <Sheet
        visible={visible}
        onClose={() => answer(false)}
        dismissible={!busy}
        title={request?.title}
        message={request?.message}
      >
        <View style={{ gap: spacing.sm }}>
          <Button
            label={request?.confirmLabel ?? ''}
            variant={request?.destructive ? 'destructive' : 'primary'}
            size="lg"
            onPress={() => void accept()}
            loading={busy}
            haptic="medium"
          />
          <Button
            label={request?.cancelLabel ?? 'Cancel'}
            variant="plain"
            size="lg"
            onPress={() => answer(false)}
            disabled={busy}
          />
        </View>
      </Sheet>
    </ConfirmContext.Provider>
  );
}

/**
 * Ask before doing something: resolves true if the person went ahead.
 *
 * ```ts
 * const confirm = useConfirm();
 * if (await confirm({ title: 'Discard this report?', confirmLabel: 'Discard', destructive: true })) router.back();
 * ```
 */
export function useConfirm(): Confirm {
  const ctx = useContext(ConfirmContext);

  if (!ctx) {
    throw new Error('useConfirm must be used within a ConfirmProvider');
  }

  return ctx;
}
