import { api } from '@/lib/api';

import type { MyPayslips, Payslip } from './types';

/** One's own payslips on the phone (ADR 0118): released ones only, and the PDF. */
export const payrollApi = {
  mine: () => api.get<{ data: MyPayslips }>('/payslips'),
  one: (hashid: string) => api.get<{ data: Payslip }>(`/payslips/${hashid}`),
  /** A link to the payslip as a PDF, that works for a few minutes without a token. */
  pdfLink: (hashid: string) => api.post<{ data: { url: string; expires_at: string } }>(`/payslips/${hashid}/pdf-link`),
};

/** ₱12,345.67, with a true minus sign for a reduction. */
export function peso(value: number): string {
  const amount = Math.abs(value) < 0.005 ? 0 : value;
  const digits = Math.abs(amount)
    .toFixed(2)
    .replace(/\B(?=(\d{3})+(?!\d))/g, ',');

  return `${amount < 0 ? '−' : ''}₱${digits}`;
}
