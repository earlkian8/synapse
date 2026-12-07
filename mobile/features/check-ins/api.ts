import { api } from '@/lib/api';
import type { CheckInAnswers, CheckInOverview, MyCheckIn, PulseAnswers } from '@/types/api';

/**
 * Mood check-ins on the phone (ADR 0102): this month's questions, one's own months, and
 * saving. Once a quarter the quarterly questions go with them (ADR 0115): every answer,
 * a skipped one as null, or none at all when the person never reached them.
 */
export const checkInsApi = {
  overview: () => api.get<{ data: CheckInOverview }>('/check-ins'),
  save: (answers: CheckInAnswers, note: string | null, pulse: PulseAnswers | null = null) =>
    api.post<{ data: MyCheckIn; message: string }>('/check-ins', { ...answers, note, ...(pulse ? { pulse } : {}) }),
};
