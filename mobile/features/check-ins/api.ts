import { api } from '@/lib/api';
import type { CheckInAnswers, CheckInOverview, MyCheckIn, PulseAnswers } from '@/types/api';

/**
 * Mood check-ins on the phone (ADR 0102): this period's questions at the company's
 * rhythm (ADR 0120), one's own recent check-ins, and saving — every answer the
 * check-in asks, which for a quick one is the mood alone. With a full one, once a
 * quarter, the quarterly questions go too (ADR 0115): every answer, a skipped one as
 * null, or none at all when the person never reached them.
 */
export const checkInsApi = {
  overview: () => api.get<{ data: CheckInOverview }>('/check-ins'),
  save: (answers: Partial<CheckInAnswers>, note: string | null, pulse: PulseAnswers | null = null) =>
    api.post<{ data: MyCheckIn; message: string }>('/check-ins', { ...answers, note, ...(pulse ? { pulse } : {}) }),
};
