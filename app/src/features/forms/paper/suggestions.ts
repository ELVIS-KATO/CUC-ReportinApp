/**
 * "Fill from other reports" (D72, L113): copies suggested figures into blank cells only.
 * A typed value is never overwritten, and 0 is a value. Pure, so Vitest can check it.
 */
import { readPath } from '../paths';
import type { Answers, FormDefinition } from '../types';
import type { Suggestion } from './types';

/** Blank as the server counts it: absent, null, an empty string or an empty list. Zero and false are values. */
export function isBlank(value: unknown): boolean {
  if (value === null || value === undefined) return true;
  if (typeof value === 'string') return value.trim() === '';
  if (Array.isArray(value)) return value.length === 0;
  return false;
}

export type SuggestionPlan = {
  /** Cells to write, still blank in `answers` right now. */
  apply: Suggestion[];
  /** Cells the filler has typed in since the suggestions were fetched. */
  skipped: Suggestion[];
};

export function planSuggestions(answers: Answers, cells: Suggestion[]): SuggestionPlan {
  const apply: Suggestion[] = [];
  const skipped: Suggestion[] = [];
  const seen = new Set<string>();
  for (const cell of cells) {
    if (seen.has(cell.path)) continue; // the first suggestion for a path wins
    seen.add(cell.path);
    const current = readPath(answers, cell.path);
    if (cell.value === null || cell.value === undefined) continue;
    (!current.found || isBlank(current.value) ? apply : skipped).push(cell);
  }
  return { apply, skipped };
}

/** The reports the filled cells came from, in order of first use, without repeats. */
export function sourceReports(cells: Suggestion[]): string[] {
  const out: string[] = [];
  for (const c of cells) {
    const name = c.source.reference_no ?? c.source.form_key;
    if (!out.includes(name)) out.push(name);
  }
  return out;
}

/** "A, B and 2 more": at most `max` names are listed. */
export function reportsSummary(names: string[], max: number, more: (count: number) => string): string {
  if (names.length <= max) return names.join(', ');
  return `${names.slice(0, max).join(', ')} ${more(names.length - max)}`;
}

/** True when the definition names another form for any cell (`suggest_from`), so the button is worth showing. */
export function hasSuggestions(definition: FormDefinition | undefined): boolean {
  if (!definition) return false;
  if (definition.key === 'church_monthly') return true;
  return JSON.stringify(definition).includes('"suggest_from"');
}
