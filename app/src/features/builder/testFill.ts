/**
 * "Run checks" of the builder's test-fill (docs/p5/DESIGN.md 4.1): how much of the form the sample answers
 * fill, and which form checks they trip. It runs on the client on sample answers only; nothing is sent.
 */
import type { Answers, FormDefinition } from '../forms/types';
import { labelParts } from './labels';
import { sectionProgress } from '../forms/progress';
import { isVisible } from '../forms/visibility';

export type CheckResult = { id: string; severity: 'error' | 'warning'; message: string };
export type TestFillReport = {
  sections: { key: string; title: string; done: number; total: number }[];
  done: number;
  total: number;
  violations: CheckResult[];
};

type CheckDef = { id?: string; severity?: string; expr?: string; message?: unknown };

/** A check's expression is its violation condition (docs/form-definition-v2.md 8.4): true means the check fails. */
export function runChecks(definition: FormDefinition, answers: Answers): TestFillReport {
  const sections = (definition.sections ?? [])
    .filter((s) => !s.review_panel && s.layout !== 'sign_off' && isVisible(s.visible_if, undefined, answers))
    .map((s) => {
      const p = sectionProgress(s, answers[s.key], answers);
      return { key: s.key, title: labelParts(s.title).en || s.key, done: p.done, total: p.total };
    });
  const violations: CheckResult[] = [];
  for (const c of (definition.checks ?? []) as CheckDef[]) {
    if (!c?.expr) continue;
    if (isVisible(c.expr, undefined, answers) && !isNeutral(c.expr, answers)) {
      violations.push({ id: c.id ?? '', severity: c.severity === 'warning' ? 'warning' : 'error', message: labelParts(c.message).en || c.id || c.expr });
    }
  }
  return { sections, done: sections.reduce((a, s) => a + s.done, 0), total: sections.reduce((a, s) => a + s.total, 0), violations };
}

/** `isVisible` answers true when an expression cannot be read, so a broken check must not count as a violation. */
function isNeutral(expr: string, answers: Answers): boolean {
  // isVisible returns true on a parse or evaluation error. A real violation is a successful evaluation to true,
  // so evaluate the negation too: if both read "true", the expression did not evaluate.
  return isVisible(`not (${expr})`, undefined, answers);
}
