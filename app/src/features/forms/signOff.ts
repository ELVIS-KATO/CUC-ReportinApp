/**
 * The digital confirmations of a report's sign_off section (D3). The server keeps no answers for a
 * sign_off section: who confirmed comes from the submission payload (the same facts the paper view prints).
 */
import type { Submission } from './types';

export type Confirmation = { name?: string | null; at?: string | null };
export type Confirmations = Record<string, Confirmation>;

export function signOffConfirmations(
  submission: Pick<Submission, 'sent' | 'submitted_at' | 'received_at' | 'received_by' | 'sign_off'> | null | undefined,
): Confirmations {
  if (!submission) return {};
  const out: Confirmations = {};
  const sent = submission.sent;
  if (sent?.by || sent?.at || submission.submitted_at) {
    out.submitter = { name: sent?.by?.name ?? null, at: sent?.at ?? submission.submitted_at };
  }
  const so = submission.sign_off;
  if (so?.treasurer) out.treasurer = { name: so.treasurer.by, at: so.treasurer.at };
  if (so?.pastor) out.pastor = { name: so.pastor.by, at: so.pastor.at };
  if (submission.received_at || submission.received_by) out.receiver = { name: submission.received_by?.name ?? null, at: submission.received_at };
  return out;
}

/**
 * "Name · 2026-12-01", the date alone, or null when nobody has confirmed. `format` shows the instant as the screens do, in the
 * conference's time zone (R5-10, `formatDateTime`); without it the date part of the ISO text is shown as it is.
 */
export function confirmationText(c: Confirmation | undefined, format?: (iso: string) => string): string | null {
  if (!c || (!c.name && !c.at)) return null;
  const date = c.at ? (format ? format(c.at) : c.at.slice(0, 10)) : '';
  if (c.name) return date ? `${c.name} · ${date}` : c.name;
  return date || null;
}
