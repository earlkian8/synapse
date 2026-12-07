import { api } from '@/lib/api';
import type { Award } from '@/types/api';

export const awardsApi = {
  list: () => api.get<{ data: Award[] }>('/awards'),
  /** A link to an award's certificate as a PDF, that works for a few minutes without a token. */
  certificateLink: (id: number) => api.post<{ data: { url: string; expires_at: string } }>(`/awards/${id}/certificate-link`),
};
