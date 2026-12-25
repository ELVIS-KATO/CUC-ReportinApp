/**
 * Pure helpers of the request and review screens: the caller's units, the request timeline (D4: open,
 * building, in review, approved, published) and the plain-language list of what a version changes.
 */
import type { FormRequest } from '../builder/api';
import type { DiffEntry } from './api';

export type MyUnit = { key: string; name: string; kind: string };

/** The departments and offices the account holds a current posting in, once each (D40). */
export function myUnits(user: { all_postings?: { unit: { key: string; name: string; kind: string } | null }[] } | null | undefined): MyUnit[] {
  const seen = new Map<string, MyUnit>();
  for (const p of user?.all_postings ?? []) {
    if (p.unit && !seen.has(p.unit.key)) seen.set(p.unit.key, { key: p.unit.key, name: p.unit.name, kind: p.unit.kind });
  }
  return [...seen.values()];
}

export const STEPS = ['open', 'building', 'in_review', 'approved', 'published'] as const;
export type Step = (typeof STEPS)[number];
export type StepState = 'done' | 'current' | 'todo';

/** The five steps with where the request is. A side exit (declined, withdrawn) leaves every step `todo` and is shown on its own. */
export function timeline(status: FormRequest['status']): { step: Step; state: StepState }[] {
  const at = STEPS.indexOf(status as Step);
  return STEPS.map((step, i) => ({ step, state: at < 0 ? 'todo' : i < at ? 'done' : i === at ? 'current' : 'todo' }));
}

export const isClosed = (status: FormRequest['status']) => ['declined', 'withdrawn', 'published'].includes(status);

/** Scans may be added or removed only while the IT admin has not started on the request (API_CONTRACT: open or building to add, open to remove). */
export const canAddScans = (status: FormRequest['status']) => status === 'open' || status === 'building';

// ---- the change list ---------------------------------------------------------------------------------------

export type ChangeLine = {
  kind: DiffEntry['kind'];
  /** Where: `{list: 'sections', id: 'b'}` ... from the outside in. */
  where: { list: string; id: string }[];
  /** The property, `label.en` or `calc`; empty when a whole item was added or removed. */
  property: string;
  before: string;
  after: string;
};

/** A value in words: text as it is; an item as its label or its key and type; a list by its size. Never raw JSON of a whole item. */
export function show(v: unknown): string {
  if (v === null || v === undefined) return '';
  if (typeof v === 'string') return v;
  if (typeof v === 'number' || typeof v === 'boolean') return String(v);
  if (Array.isArray(v)) return `${v.length}`;
  const o = v as Record<string, unknown>;
  const text = (x: unknown) => (typeof x === 'string' ? x : typeof (x as { en?: unknown } | null)?.en === 'string' ? ((x as { en: string }).en) : '');
  const named = text(o.label) || text(o.title) || (typeof o.key === 'string' ? o.key : '');
  if (named === '') return '…';
  return typeof o.type === 'string' ? `${named} (${o.type})` : typeof o.layout === 'string' ? `${named} (${o.layout})` : named;
}

/** `sections[b].fields[b2].label.en` -> where [sections b, fields b2], property `label.en`. */
export function changeLine(d: DiffEntry): ChangeLine {
  const where: { list: string; id: string }[] = [];
  const rest: string[] = [];
  for (const token of d.path.split('.')) {
    const m = token.match(/^([a-z_]+)\[([^\]]*)\]$/i);
    if (m && rest.length === 0) where.push({ list: m[1], id: m[2] });
    else rest.push(token);
  }
  return { kind: d.kind, where, property: rest.join('.'), before: show(d.before), after: show(d.after) };
}

export function changeLines(diff: readonly DiffEntry[]): ChangeLine[] {
  return diff.map(changeLine);
}
