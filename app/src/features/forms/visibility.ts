/**
 * Conditional visibility (L107). `visible_if` is a formula expression on a section, field, row or
 * column. A hidden item is not shown, not required and not counted in progress; its stored value is
 * kept (D45). Pure, so Vitest can check it.
 *
 * Scope: `$key` resolves to the item's own container (the section's fields, or one row of a grid)
 * first and then to the top-level answers (so `$other_section` works for whole sections).
 * A formula that cannot be parsed or evaluated leaves the item visible: a broken rule must never
 * hide a field the user has to fill.
 */
import { createArrayContext, evaluateString, type FormulaContext } from '../../lib/formula/evaluator';
import type { Answers } from './types';

type Scope = Record<string, unknown> | null | undefined;

/** Same truthiness as the formula evaluator and the server: false, 0, '', null and [] are falsy. */
function truthy(v: unknown): boolean {
  if (v === null || v === undefined || v === false || v === 0 || v === '') return false;
  if (Array.isArray(v) && v.length === 0) return false;
  return true;
}

function isRecord(v: unknown): v is Record<string, unknown> {
  return v !== null && typeof v === 'object' && !Array.isArray(v);
}

/**
 * Depth-first search for a scalar leaf with this key anywhere in the answers, skipping row lists.
 * Mirrors SubmissionContext::findScalar on the server (spec 7.2: any scalar field of the form).
 */
function findScalar(answers: Record<string, unknown>, key: string): unknown {
  if (Object.prototype.hasOwnProperty.call(answers, key)) {
    const v = answers[key];
    // A list-valued field (checkbox group, multiple choice) resolves to its list (L121).
    if (v === null || typeof v !== 'object' || Array.isArray(v)) return v;
  }
  for (const value of Object.values(answers)) {
    if (isRecord(value)) {
      const found = findScalar(value, key);
      if (found !== null && found !== undefined) return found;
    }
  }
  return null;
}

/**
 * Rule context: a one-segment `$key` reads the container scope first, then any scalar field of the
 * form; `$table.col` and `$table.row.col` read the answers as the evaluator does.
 */
function visibilityContext(scope: Scope, all: Record<string, unknown>): FormulaContext {
  const base = createArrayContext(all);
  const own = isRecord(scope) ? scope : null;
  return {
    ...base,
    resolve(path: string[]): unknown {
      if (path.length === 1) {
        const key = path[0];
        if (own && Object.prototype.hasOwnProperty.call(own, key) && !isRecord(own[key])) return own[key];
        return findScalar(all, key);
      }
      return base.resolve(path);
    },
  };
}

/**
 * Is an item visible? `scope` is the item's container (optional), `answers` the whole answer set
 * (when omitted, the scope doubles as the answers).
 */
export function isVisible(expr: string | undefined | null, scope: Scope, answers?: Answers): boolean {
  if (!expr) return true;
  try {
    const all = isRecord(answers) ? answers : isRecord(scope) ? scope : {};
    return truthy(evaluateString(expr, visibilityContext(scope, all)));
  } catch {
    return true;
  }
}

/** Keep the items whose `visible_if` holds, evaluated against one container of answers. */
export function visibleItems<T extends { visible_if?: string }>(items: readonly T[], scope: Scope, answers?: Answers): T[] {
  return items.filter((i) => isVisible(i.visible_if, scope, answers));
}
