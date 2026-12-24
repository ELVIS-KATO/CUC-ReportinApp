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
import { createArrayContext, evaluateString } from '../../lib/formula/evaluator';
import type { Answers } from './types';

type Scope = Record<string, unknown> | null | undefined;

function truthy(v: unknown): boolean {
  return !(v === false || v === 0 || v === '' || v === null || v === undefined);
}

function asRecord(v: unknown): Record<string, unknown> {
  return v && typeof v === 'object' && !Array.isArray(v) ? (v as Record<string, unknown>) : {};
}

export function isVisible(expr: string | undefined | null, scope: Scope, answers?: Answers): boolean {
  if (!expr) return true;
  try {
    const values = { ...asRecord(answers), ...asRecord(scope) };
    return truthy(evaluateString(expr, createArrayContext(values)));
  } catch {
    return true;
  }
}

/** Keep the items whose `visible_if` holds, evaluated against one container of answers. */
export function visibleItems<T extends { visible_if?: string }>(items: readonly T[], scope: Scope, answers?: Answers): T[] {
  return items.filter((i) => isVisible(i.visible_if, scope, answers));
}
