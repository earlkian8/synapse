/**
 * The offline punch queue (ADR 0040). A punch the phone could not send — no
 * signal in a stairwell, a basement car park — is kept here with the time it was
 * made, and sent when the phone is back online. The server judges it at that
 * time, within the company's window, and flags it if the phone's clock was off.
 *
 * Kept in AsyncStorage, which has a web build (unlike SecureStore), one queue per
 * signed-in user and company. Every punch carries its own id, so sending it twice
 * — a response lost on a bad connection — records it once.
 *
 * A punch can't be stuck on the phone (ADR 0116). Its selfie is copied where the
 * system won't clear it. If the photo is gone anyway, or the server won't take it,
 * the punch is sent without it, because the time matters more than the picture. The
 * person is told why the last try failed, and can take a punch off the phone.
 *
 * A small store rather than React state, because the Clock screen, the tab bar's
 * badge and the background sender all read the same queue.
 */
import AsyncStorage from '@react-native-async-storage/async-storage';
import { useSyncExternalStore } from 'react';

import { ApiError } from '@/lib/api';
import type { PunchType } from '@/types/api';

import { attendanceApi } from './api';
import { forgetPhoto, keepPhoto, photoExists } from './punch-photos';

export type QueuedPunch = {
  client_id: string;
  type: PunchType;
  /** When the punch was made, by the phone's clock. */
  punched_at: string;
  latitude?: number | null;
  longitude?: number | null;
  accuracy?: number | null;
  photoUri?: string | null;
};

/**
 * Something the person should hear about a queued punch, whoever sent it: it
 * reached SYNAPSE and is recorded now, it went without its selfie, or it was
 * refused (only HR entering the time can put it right).
 */
export type PunchNotice = { kind: 'sent' | 'refused' | 'sent_without_photo'; punch: QueuedPunch; message: string };

/** Why the last try to send stopped, in the person's words. */
export type SendFailure = { at: string; reason: string };

/** What one attempt to send the queue came to. */
export type FlushResult = {
  /** Punches the server took (or already had). */
  sent: number;
  /** Punches it refused: dropped, and announced to {@link punchQueue.onNotice} listeners. */
  refused: number;
  /** Punches still on the phone afterwards. */
  waiting: number;
  /** Why it stopped short, when it could not reach the server. */
  failure: SendFailure | null;
};

/** Whether a send is under way, and why the last one stopped short. */
export type QueueStatus = { sending: boolean; failure: SendFailure | null };

type Owner = { userId: number; organizationId: number };

let owner: Owner | null = null;
let queue: QueuedPunch[] = [];
let status: QueueStatus = { sending: false, failure: null };
/**
 * The attempt under way, shared by everyone who asks to send meanwhile — the Send
 * button pressed during a background retry waits for that retry and hears how it
 * went, instead of returning at once with nothing done.
 */
let inFlight: Promise<FlushResult> | null = null;
const listeners = new Set<() => void>();
const noticeListeners = new Set<(notices: PunchNotice[]) => void>();

const storageKey = ({ userId, organizationId }: Owner) => `synapse.punch-queue.${userId}.${organizationId}`;

function emit() {
  listeners.forEach((listener) => listener());
}

function setStatus(next: Partial<QueueStatus>) {
  status = { ...status, ...next };
  emit();
}

async function persist() {
  if (owner) {
    await AsyncStorage.setItem(storageKey(owner), JSON.stringify(queue));
  }
}

/** Take a punch off the queue for good: sent, refused or removed. */
function settle(punch: QueuedPunch) {
  queue = queue.filter((queued) => queued.client_id !== punch.client_id);
  forgetPhoto(punch.photoUri);
  emit();
}

/** An id for a punch, unique enough to recognise it when it is sent again. */
export function newPunchId(): string {
  return `${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 10)}`;
}

/**
 * Whether a failed request never reached the server, the server failed on its
 * side, or it asked the phone to wait (too many tries, a timeout) — as opposed
 * to answering no. Only these are queued and tried again; a refusal is shown,
 * not retried.
 */
export function isOffline(error: unknown): boolean {
  return (
    !(error instanceof ApiError) ||
    error.status === 0 ||
    error.status === 408 ||
    error.status === 429 ||
    error.status >= 500
  );
}

/** What went wrong with a request that {@link isOffline}, said so the person can act on it. */
export function describeFailure(error: unknown): string {
  if (error instanceof ApiError && error.status >= 500) {
    return `SYNAPSE ran into a problem on its side (error ${error.status}).`;
  }

  if (error instanceof ApiError && error.status === 429) {
    return 'SYNAPSE asked the phone to wait a moment before trying again.';
  }

  if (error instanceof ApiError && error.status === 408) {
    return 'SYNAPSE took too long to answer.';
  }

  // No answer, or something other than SYNAPSE answered: the request says which.
  if (error instanceof ApiError && error.status === 0) {
    return error.message;
  }

  // A development build says what the phone reported, to tell a dead network from a file it couldn't read.
  const detail = __DEV__ && error instanceof Error ? ` (${error.message})` : '';

  return `The phone couldn’t connect to SYNAPSE.${detail}`;
}

/**
 * Whether the server turned away only the photo: too large, not an image, or
 * not saved. The punch itself would have been taken.
 */
export function isPhotoRefusal(error: unknown): error is ApiError {
  if (!(error instanceof ApiError) || error.status !== 422) {
    return false;
  }

  const fields = Object.keys(error.fieldErrors);

  return fields.length > 0 && fields.every((field) => field === 'photo');
}

export const punchQueue = {
  /** Load the queue of whoever is signed in, into whichever company. */
  async bind(next: Owner | null): Promise<void> {
    if (owner?.userId === next?.userId && owner?.organizationId === next?.organizationId) {
      return;
    }

    owner = next;
    queue = [];
    status = { sending: status.sending, failure: null };

    if (next) {
      try {
        const stored = await AsyncStorage.getItem(storageKey(next));
        queue = stored ? (JSON.parse(stored) as QueuedPunch[]) : [];
      } catch {
        queue = [];
      }
    }

    emit();
  },

  /** Keep a punch to send later, with its own copy of its selfie. */
  async add(punch: QueuedPunch): Promise<void> {
    queue = [...queue, { ...punch, photoUri: keepPhoto(punch.photoUri, punch.client_id) }];
    emit();
    await persist();
  },

  items(): QueuedPunch[] {
    return queue;
  },

  status(): QueueStatus {
    return status;
  },

  /**
   * Send what is queued, oldest first. Stops at the first punch that still
   * cannot reach the server; drops one the server has taken (or already had);
   * drops and reports one it refused. A call made while an attempt is under way
   * joins that attempt.
   */
  flush(): Promise<FlushResult> {
    if (inFlight) {
      return inFlight;
    }

    if (queue.length === 0) {
      return Promise.resolve({ sent: 0, refused: 0, waiting: 0, failure: null });
    }

    inFlight = send().finally(() => {
      inFlight = null;
      setStatus({ sending: false });
    });

    return inFlight;
  },

  /**
   * Take a punch off the phone without sending it (ADR 0116): it is never
   * recorded. A send under way is let finish first, since it may be sending this
   * very punch. Says whether the punch was still waiting, or had gone meanwhile.
   */
  async discard(clientId: string): Promise<boolean> {
    while (inFlight) {
      await inFlight.catch(() => undefined);
    }

    const punch = queue.find((queued) => queued.client_id === clientId);

    if (!punch) {
      return false;
    }

    settle(punch);

    if (queue.length === 0) {
      setStatus({ failure: null });
    }

    await persist();

    return true;
  },

  /** Hear about punches refused, or sent without their selfie, whoever sent them. */
  onNotice(listener: (notices: PunchNotice[]) => void): () => void {
    noticeListeners.add(listener);

    return () => noticeListeners.delete(listener);
  },

  subscribe(listener: () => void): () => void {
    listeners.add(listener);

    return () => listeners.delete(listener);
  },
};

/**
 * Send one punch. When its photo has gone from the phone, or the server will not
 * take the photo, the punch goes without it. Returns why it went without one, or
 * null when it went as it was made.
 */
async function deliver(punch: QueuedPunch): Promise<string | null> {
  const payload = {
    type: punch.type,
    latitude: punch.latitude,
    longitude: punch.longitude,
    accuracy: punch.accuracy,
    clientId: punch.client_id,
    punchedAt: punch.punched_at,
  };

  if (!punch.photoUri) {
    await attendanceApi.punch(payload);

    return null;
  }

  // A photo that has gone can't be uploaded, and would hold the queue for ever.
  if (!photoExists(punch.photoUri)) {
    await attendanceApi.punch(payload);

    return 'Its photo was no longer on this phone.';
  }

  try {
    await attendanceApi.punch({ ...payload, photoUri: punch.photoUri });

    return null;
  } catch (error) {
    if (!isPhotoRefusal(error)) {
      throw error;
    }

    await attendanceApi.punch(payload);

    return error.fieldErrors.photo;
  }
}

async function send(): Promise<FlushResult> {
  const notices: PunchNotice[] = [];
  const sendingFor = owner;
  let sent = 0;
  let refused = 0;
  let failure: SendFailure | null = null;

  setStatus({ sending: true });

  while (queue.length > 0) {
    const [punch] = queue;

    try {
      const withoutPhoto = await deliver(punch);
      sent++;

      notices.push(
        withoutPhoto
          ? { kind: 'sent_without_photo', punch, message: withoutPhoto }
          : { kind: 'sent', punch, message: '' },
      );
    } catch (error) {
      if (isOffline(error)) {
        failure = { at: new Date().toISOString(), reason: describeFailure(error) };
        break;
      }

      refused++;
      notices.push({ kind: 'refused', punch, message: error instanceof ApiError ? error.message : 'It was refused.' });
    }

    // Signed out, or into another company, while it was on its way: that queue is
    // somebody else's now, and this one is safe where `bind` left it.
    if (owner !== sendingFor) {
      break;
    }

    settle(punch);
    await persist();
  }

  if (owner === sendingFor) {
    setStatus({ failure });
  }

  if (notices.length > 0) {
    noticeListeners.forEach((listener) => listener(notices));
  }

  return { sent, refused, waiting: queue.length, failure };
}

/** The punches waiting to be sent, kept current. */
export function useQueuedPunches(): QueuedPunch[] {
  return useSyncExternalStore(punchQueue.subscribe, punchQueue.items, punchQueue.items);
}

/** Whether the queue is sending, and why its last try stopped short. */
export function usePunchQueueStatus(): QueueStatus {
  return useSyncExternalStore(punchQueue.subscribe, punchQueue.status, punchQueue.status);
}
