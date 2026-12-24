/** Per-section completion counts for the phone stepper badges. */
import type { Answers, FieldDef, SectionDef } from './types';
import { isVisible, visibleItems } from './visibility';

function isFilled(v: unknown): boolean {
  return v !== null && v !== undefined && v !== '' && !(Array.isArray(v) && v.length === 0);
}

const NO_ANSWER = new Set(['heading', 'blank', 'static_text', 'auto']);

function countFields(fields: FieldDef[], data: Record<string, unknown> | undefined, all?: Answers): { done: number; total: number } {
  let done = 0;
  let total = 0;
  for (const f of visibleItems(fields, data, all)) {
    if (NO_ANSWER.has(f.type ?? '') || f.calc) continue;
    total++;
    if (isFilled(data?.[f.key])) done++;
  }
  return { done, total };
}

/**
 * Count filled vs total inputs for one section (all layouts). Items hidden by `visible_if` are not
 * counted (L107). `all` is the whole answer set, for rules that look outside the section.
 */
export function sectionProgress(section: SectionDef, data: unknown, all?: Answers): { done: number; total: number } {
  if (!isVisible(section.visible_if, all)) return { done: 0, total: 0 };
  let done = 0;
  let total = 0;
  const add = (p: { done: number; total: number }) => { done += p.done; total += p.total; };

  switch (section.layout) {
    case 'fields':
    case 'narrative':
    case 'declaration':
      add(countFields(section.fields ?? [], data as Record<string, unknown>, all));
      break;
    case 'two_column_items':
      add(countFields(section.items ?? [], data as Record<string, unknown>, all));
      break;
    case 'table':
      add(countFields((section.rows ?? []).filter((r) => r.type !== 'heading' && r.type !== 'blank'), data as Record<string, unknown>, all));
      break;
    case 'matrix': {
      const rows = visibleItems(section.rows ?? [], undefined, all);
      const cols = (section.columns ?? []).filter((c) => !c.calc && !c.read_only);
      const d = (data ?? {}) as Record<string, Record<string, unknown>>;
      for (const row of rows) {
        for (const col of visibleItems(cols, d[row.key], all)) {
          total++;
          if (isFilled(d[row.key]?.[col.key])) done++;
        }
      }
      break;
    }
    case 'church_table': {
      const cols = (section.columns ?? []).filter((c) => !c.calc && !c.read_only && !c.carry_forward);
      const d = (data ?? {}) as Record<string, Record<string, unknown>>;
      for (const [rowKey, row] of Object.entries(d)) {
        if (rowKey === '_totals' || !row || typeof row !== 'object') continue;
        for (const col of visibleItems(cols, row, all)) {
          total++;
          if (isFilled(row[col.key])) done++;
        }
      }
      break;
    }
    case 'repeating_table': {
      const cols = (section.columns ?? []).filter((c) => !c.calc && !c.read_only);
      for (const row of Array.isArray(data) ? data : []) {
        if (!row || typeof row !== 'object') continue;
        const filled = visibleItems(cols, row as Record<string, unknown>, all).filter((c) => isFilled((row as Record<string, unknown>)[c.key])).length;
        total += 1;
        if (filled > 0) done += 1; // a started row counts once
      }
      break;
    }
    case 'blocks': {
      const d = (data ?? {}) as Record<string, Record<string, unknown>>;
      for (const [blockKey, block] of Object.entries(d)) {
        if (blockKey.startsWith('_') && blockKey !== '_district') continue;
        for (const inner of section.block_sections ?? []) {
          const p = sectionProgress(inner, block?.[inner.key], all);
          add(p);
        }
      }
      break;
    }
  }
  return { done, total };
}
