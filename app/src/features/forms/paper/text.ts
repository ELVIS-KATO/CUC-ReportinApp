/**
 * The words the paper prints around the model: meta line and footer (the same wording as the PDF,
 * `api/app/Services/Export/PaperPrint.php`). Never a "late" or "on time" mark (D53).
 * `t` is the app's translator pinned to the print language, so the words follow the model's `locale`.
 */
import { printDateTime } from './layout';
import type { PaperModel } from './types';

export type PaperT = (key: string, options?: Record<string, unknown>) => string;

export type MetaPart = { label: string; value: string };

export function metaLines(paper: Pick<PaperModel, 'meta' | 'footer' | 'submission'>, t: PaperT, levelName: (level: 'zone' | 'station' | 'district' | 'church') => string): MetaPart[][] {
  const meta = paper.meta;
  const subjectLabel =
    meta.subject_level === 'zone' ? `${levelName('zone')}/${levelName('station')}`
      : meta.subject_level === 'church' ? levelName('church')
        : meta.subject_level === 'district' ? levelName('district')
          : null;
  const first: MetaPart[] = [{ label: t('paper.period'), value: meta.period ?? '' }];
  if (subjectLabel !== null) first.push({ label: subjectLabel, value: meta.subject ?? '' });
  else if (meta.subject) first.push({ label: '', value: meta.subject });
  first.push({ label: t('paper.reference'), value: paper.footer.reference_no ?? '—' });

  const second: MetaPart[] = [];
  if (paper.submission.status !== 'assembled') {
    const sent = printDateTime(meta.submitted_at);
    second.push({
      label: t('paper.submitted'),
      value: sent === null ? (paper.submission.status === 'draft' ? t('paper.draft') : '—') : sent + (meta.submitted_by ? ` ${t('paper.by', { name: meta.submitted_by })}` : ''),
    });
    second.push({ label: t('paper.received'), value: printDateTime(meta.received_at) ?? '—' });
  }
  return [first, second].filter((l) => l.length > 0);
}

/** The text of the verify link, `<app url>/v/<code>`; `origin` is the app's own address (web) or empty. */
export function verifyUrl(paper: Pick<PaperModel, 'footer'>, origin: string): string | null {
  const path = paper.footer.verify?.path;
  return path ? `${origin.replace(/\/$/, '')}${path}` : null;
}

/** The footer line: configured wording, reference, version, verify link and the Edited note (D50). */
export function footerLine(paper: Pick<PaperModel, 'footer'> & { qr?: PaperModel['qr'] }, t: PaperT, origin: string): string {
  const f = paper.footer;
  const text = (f.text ?? '').trim();
  const ref = t('paper.reference');
  let line = `${text !== '' ? `${text} — ${ref.toLowerCase()}` : ref} ${f.reference_no ?? '—'}`;
  if (f.version !== null && f.version !== undefined) line += `, ${t('paper.version', { n: f.version })}`;
  line += '.';
  // The server's own link (FRONTEND_URL) is what the QR code encodes; the app's origin is only the fallback.
  const url = paper.qr?.url ?? verifyUrl(paper, origin);
  if (url) line += ` ${t('paper.verify_at', { url })}.`;
  if (f.edited) {
    line += ` ${t('paper.edited', { count: f.edited.count, at: printDateTime(f.edited.at) ?? '—' })}`;
    if (f.edited.by) line += ` ${t('paper.by', { name: f.edited.by })}`;
    line += '.';
  }
  return line;
}
