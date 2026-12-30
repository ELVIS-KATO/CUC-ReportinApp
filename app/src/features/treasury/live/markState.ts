/** The auditor's "Audited" mark and the Executive Treasurer's decision on it (L342.1), pure. The app only: prints never show the state (D53). */
import type { StatusKey } from '../../../constants/theme';

export type MarkStatus = 'awaiting' | 'approved' | 'returned';
export type Decision = 'approve' | 'return';

export const MARK_TONE: Record<MarkStatus, StatusKey> = { awaiting: 'due_soon', approved: 'received', returned: 'returned' };
export const markStatusKey = (status: MarkStatus): string => `p11.audit.status_${status}`;

/** A reason is 2 to 1,000 characters; a note on an approval is at most 1,000. */
export const REASON = { min: 2, max: 1000 };

/** `POST /audit/periods/{id}/approve {note?}` or `/return {reason}`; null when the words do not fit. */
export function decisionRequest(id: number, decision: Decision, text: string): { path: string; body: { note?: string; reason?: string } } | null {
  const words = text.trim();
  if (words.length > REASON.max || (decision === 'return' && words.length < REASON.min)) return null;
  const body = decision === 'return' ? { reason: words } : words ? { note: words } : {};
  return { path: `audit/periods/${id}/${decision}`, body };
}

/** The marks of one church with the returned ones, which the list otherwise leaves out. */
export const churchMarksPath = (church: number): string => `audit/periods?church=${church}&status=awaiting,approved,returned`;
/** The Executive Treasurer's queue. */
export const awaitingPath = (page: number): string => `audit/periods?status=awaiting&page=${page}`;
