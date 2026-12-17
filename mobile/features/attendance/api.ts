import { api, ApiError } from '@/lib/api';
import { deviceId } from '@/lib/device-id';
import type { Coords } from '@/lib/location';
import type {
  AttendanceRecord,
  AttendanceSummary,
  Paginated,
  PunchType,
  QrScanResponse,
  TodayResponse,
} from '@/types/api';

export type PunchPayload = {
  type: PunchType;
  latitude?: number | null;
  longitude?: number | null;
  accuracy?: number | null;
  note?: string | null;
  photoUri?: string | null;
  /** The app's own id for the punch, so sending it again records it once (ADR 0040). */
  clientId?: string;
  /** When it was made, for a punch sent after being offline. */
  punchedAt?: string;
};

export const attendanceApi = {
  today: () => api.get<TodayResponse>('/attendance/today'),

  punch: async ({ type, latitude, longitude, accuracy, note, photoUri, clientId, punchedAt }: PunchPayload) => {
    const form = new FormData();
    form.append('type', type);
    // Which phone, so one phone clocking in two people shows (ADR 0103).
    form.append('device_id', await deviceId());
    if (clientId) form.append('client_id', clientId);
    if (punchedAt) {
      // The phone's clock now, beside the time it gave the punch — how the
      // server tells a wrong clock from a late send.
      form.append('punched_at', punchedAt);
      form.append('sent_at', new Date().toISOString());
    }
    if (latitude != null) form.append('latitude', String(latitude));
    if (longitude != null) form.append('longitude', String(longitude));
    if (accuracy != null) form.append('accuracy', String(accuracy));
    if (note) form.append('note', note);

    if (photoUri) {
      form.append('photo', {
        uri: photoUri,
        name: 'selfie.jpg',
        type: 'image/jpeg',
      } as unknown as Blob);
    }

    // The app takes no photo (ADR 0117); only a punch queued by an older version
    // still carries one, and a photo on a weak signal takes longer to upload.
    const result = await api.post<TodayResponse & { duplicate?: boolean }>('/attendance/punch', form, {
      timeoutMs: photoUri ? 60_000 : 30_000,
    });

    // Recorded means SYNAPSE answered with the day it recorded the punch on.
    // Any other answer is not proof, so the punch is kept and sent again (its
    // id makes a second send record it once).
    if (!result || typeof result !== 'object' || !result.data) {
      throw new ApiError(0, 'SYNAPSE’s answer couldn’t be read, so the punch may not have been recorded.');
    }

    return result;
  },

  /**
   * Scan a QR station's code (ADR 0103): proves the phone is at the screen, and
   * buys a two-minute ticket for the punch. Never queued offline: a code is only
   * good while the screen shows it.
   */
  qrScan: async (code: string, coords: Coords | null) =>
    api.post<QrScanResponse>('/attendance/qr/scan', {
      code,
      latitude: coords?.latitude ?? null,
      longitude: coords?.longitude ?? null,
      accuracy: coords?.accuracy ?? null,
      mocked: coords?.mocked ?? false,
      device_id: await deviceId(),
    }),

  /** Spend a scan's ticket on a punch. */
  qrPunch: (ticket: string, type: PunchType) =>
    api.post<TodayResponse>('/attendance/qr/punch', { ticket, type }),

  records: (from: string, to: string) =>
    api.get<Paginated<AttendanceRecord>>(`/attendance/records?from=${from}&to=${to}&per_page=100`),

  summary: (from: string, to: string) =>
    api.get<AttendanceSummary>(`/attendance/summary?from=${from}&to=${to}`),
};
