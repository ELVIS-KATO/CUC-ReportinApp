/**
 * The D45 publish choice in plain numbers. The owner sets "applies to the current period" when approving
 * (L141, L146); the IT admin sees what it does before publishing, and the owner sees it before approving.
 * Pure: the screens only word it.
 */
import type { Approval, Impact, PeriodRef } from './api';

export type ImpactSummary =
  /** The first version of a form applies from the start (L159): there is no older version to protect. */
  | { kind: 'first' }
  | { kind: 'next_period'; starts: PeriodRef | null; draftsStay: number; reportsUnchanged: number; current: PeriodRef | null }
  | { kind: 'current_period'; starts: PeriodRef | null; draftsMoved: number; returnedStay: number; reportsUnchanged: number };

export function impactSummary(impact: Impact, appliesToCurrentPeriod: boolean): ImpactSummary {
  if (impact.first_version) return { kind: 'first' };
  // With no open period the choice has nothing to move: it can only start at the next one.
  if (appliesToCurrentPeriod && impact.current_period) {
    const c = impact.choices.current_period;
    return { kind: 'current_period', starts: impact.current_period, draftsMoved: c.drafts_moved, returnedStay: c.returned_stay, reportsUnchanged: c.reports_unchanged };
  }
  const n = impact.choices.next_period;
  return { kind: 'next_period', starts: impact.next_period, draftsStay: n.drafts_stay, reportsUnchanged: n.reports_unchanged, current: impact.current_period };
}

/** The approval that counts for a publish: the latest one, when it is an approval of the current checksum. */
export function currentApproval(approvals: readonly Approval[] | undefined): Approval | null {
  const latest = (approvals ?? [])[0];
  return latest && latest.decision === 'approved' && latest.current ? latest : null;
}
