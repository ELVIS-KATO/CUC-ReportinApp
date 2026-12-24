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

/** A list of plain values (checkbox group, multiple choice); a repeating table's list of row maps is not one. */
function isValueList(v: unknown): v is unknown[] {
  return Array.isArray(v) && v.every((x) => x === null || typeof x !== 'object');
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
    if (v === null || typeof v !== 'object' || isValueList(v)) return v;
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
        if (own && Object.prototype.hasOwnProperty.call(own, key) && (!isRecord(own[key]) && (!Array.isArray(own[key]) || isValueList(own[key])))) return own[key];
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

export type HiddenItems = { sections: Set<string>; fields: Set<string>; rows: Set<string>; columns: Set<string> };

type RuleItem = { key?: string; visible_if?: string };
type RuleSection = { key: string; layout?: string; visible_if?: string; fields?: RuleItem[]; items?: RuleItem[]; rows?: RuleItem[]; columns?: RuleItem[] };

/**
 * The hidden items of a list of sections for these answers (Visibility::hidden on the server): keys are
 * the section key, and "section.field", "section.row" (matrix rows), "section.column". Rules read the
 * whole answers, as the server does. Null when nothing is hidden (most reports).
 */
export function hiddenItems(sections: readonly RuleSection[], answers: Answers): HiddenItems | null {
  const hidden: HiddenItems = { sections: new Set(), fields: new Set(), rows: new Set(), columns: new Set() };
  const hide = (el: RuleItem) => !!el.visible_if && !isVisible(el.visible_if, undefined, answers);
  for (const section of sections) {
    if (hide(section)) {
      hidden.sections.add(section.key);
      continue;
    }
    for (const container of ['fields', 'items', 'rows'] as const) {
      for (const el of section[container] ?? []) {
        if (!el.key || !hide(el)) continue;
        (section.layout === 'matrix' && container === 'rows' ? hidden.rows : hidden.fields).add(`${section.key}.${el.key}`);
      }
    }
    for (const col of section.columns ?? []) if (col.key && hide(col)) hidden.columns.add(`${section.key}.${col.key}`);
  }
  const any = hidden.sections.size + hidden.fields.size + hidden.rows.size + hidden.columns.size > 0;
  return any ? hidden : null;
}

/** Keep the items whose `visible_if` holds, evaluated against one container of answers. */
export function visibleItems<T extends { visible_if?: string }>(items: readonly T[], scope: Scope, answers?: Answers): T[] {
  return items.filter((i) => isVisible(i.visible_if, scope, answers));
}
