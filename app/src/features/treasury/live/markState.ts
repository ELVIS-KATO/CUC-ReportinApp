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

/** How many marks wait, for the Executive Treasurer's card: one row is asked for and the count read. */
export const AWAITING_COUNT_PATH = 'audit/periods?status=awaiting&per_page=1';

type Posted = { roles: readonly string[]; all_postings?: { post_type: string; church?: { id: number; name: string } | null }[] } | null | undefined;

/** The churches the person is posted to (a treasurer or assistant may serve more than one). */
export function postedChurches(user: Posted): { id: number; name: string }[] {
  return (user?.all_postings ?? []).flatMap((p) => (p.post_type === 'church' && p.church ? [p.church] : []));
}

/** The church the marks page shows: the one asked for, else the person's first; a choice of theirs wins over both. */
export function marksChurch(chosen: string | null, asked: string | undefined, posted: readonly { id: number }[]): number | undefined {
  return Number(chosen) || Number(asked) || posted[0]?.id;
}

/**
 * Where a notice of an approval or a return lands (L345.2). It names the church's audit screen; someone who is not
 * that church's auditor reads the marks page instead. `audits` is whether the audit screen is theirs to open,
 * `reads` whether they may see the church's marks. Null: stay on the audit screen.
 */
export function marksRedirect(user: Posted, church: number, audits: boolean, reads: boolean): string | null {
  const own = postedChurches(user).some((c) => c.id === church);
  return reads && (own || !audits) ? `/(app)/treasury/audit-marks?church=${church}` : null;
}
