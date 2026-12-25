/**
 * Home statistics of a form (D41, L149, API_CONTRACT.md "Builder"): which fields can be chosen, and the
 * rows that go to the server. A mirror of `MetricFields::of` on the server, which stays the judge:
 * numeric fields only, table columns only with a "sum" total, and never a field of a giving section (D2).
 */
import type { FormDefinition } from '../forms/types';
import { labelParts } from './labels';
import type { HomeKind, HomeStat, HomeTotal } from './api';

const NUMERIC = ['integer', 'decimal', 'percent', 'currency', 'calculated', 'rating'];
const TABLES = ['matrix', 'church_table', 'repeating_table'];
const SKIP_TYPES = ['heading', 'blank', 'static_text'];

export const HOME_KINDS: readonly HomeKind[] = ['kpi', 'line', 'bars_zone', 'bars_district', 'donut'];
export const HOME_TOTALS: readonly HomeTotal[] = ['sum', 'average', 'latest'];
export const MAX_HOME_STATS = 20;

export type HomeFieldOption = {
  /** `<section>.<field>` or `<section>.<column>`: the metric key. */
  value: string;
  label: string;
  section: string;
  /** Why it cannot be chosen, or null. */
  blocked: 'no_total_row' | null;
};

type Obj = Record<string, unknown>;
const list = (v: unknown): Obj[] => (Array.isArray(v) ? v.filter((x): x is Obj => typeof x === 'object' && x !== null) : []);

/** The metric fields a Home statistic may be built on: numeric, not in a giving section. */
export function homeFields(def: FormDefinition): HomeFieldOption[] {
  const out: HomeFieldOption[] = [];
  for (const raw of def.sections ?? []) {
    const section = raw as unknown as Obj;
    const key = section.key;
    if (typeof key !== 'string' || section.review_panel || section.layout === 'blocks' || section.personal_data === 'giving') continue;
    const table = TABLES.includes(String(section.layout));
    const items = table ? list(section.columns) : [...list(section.rows), ...list(section.fields), ...list(section.items)];
    const sectionName = labelParts(section.title).en || key;
    for (const item of items) {
      if (typeof item.key !== 'string' || SKIP_TYPES.includes(String(item.type))) continue;
      let type = typeof item.type === 'string' ? item.type : 'integer';
      if (item.calc && !NUMERIC.includes(type)) type = 'calculated';
      if (!NUMERIC.includes(type)) continue;
      out.push({
        value: `${key}.${item.key}`,
        label: labelParts(item.label).en || item.key,
        section: sectionName,
        blocked: table && item.total !== 'sum' ? 'no_total_row' : null,
      });
    }
  }
  return out;
}

/** A new row for a field, with the label of the field in both languages (the label is the field's by default). */
export function newHomeStat(def: FormDefinition, fieldKey: string, sort: number): HomeStat {
  const [sectionKey, itemKey] = fieldKey.split('.');
  const section = (def.sections ?? []).find((s) => s.key === sectionKey) as unknown as Obj | undefined;
  const items = section ? [...list(section.rows), ...list(section.fields), ...list(section.items), ...list(section.columns)] : [];
  const raw = items.find((i) => i.key === itemKey)?.label;
  const en = typeof raw === 'string' ? raw : typeof (raw as Obj | undefined)?.en === 'string' ? ((raw as Obj).en as string) : itemKey ?? fieldKey;
  const lg = typeof (raw as Obj | undefined)?.lg === 'string' ? ((raw as Obj).lg as string) : undefined;
  return { field_key: fieldKey, kind: 'kpi', label: lg ? { en, lg } : { en }, total: 'sum', sort, active: true };
}

/** Rows as the server takes them: sorted, numbered from 1, an empty Luganda text left out. */
export function normaliseStats(stats: readonly HomeStat[]): HomeStat[] {
  return [...stats]
    .sort((a, b) => a.sort - b.sort)
    .map((s, i) => ({
      ...s,
      sort: i + 1,
      label: s.label.lg && s.label.lg.trim() !== '' ? { en: s.label.en, lg: s.label.lg } : { en: s.label.en },
    }));
}

/** The first problem the server would refuse, so the screen can say it before saving. */
export function homeStatProblem(stats: readonly HomeStat[], fields: readonly HomeFieldOption[]): { index: number; code: 'unknown_field' | 'no_total_row' | 'missing_label' | 'too_many' } | null {
  if (stats.length > MAX_HOME_STATS) return { index: MAX_HOME_STATS, code: 'too_many' };
  for (let i = 0; i < stats.length; i++) {
    const f = fields.find((x) => x.value === stats[i].field_key);
    if (!f) return { index: i, code: 'unknown_field' };
    if (f.blocked) return { index: i, code: f.blocked };
    if (stats[i].label.en.trim() === '') return { index: i, code: 'missing_label' };
  }
  return null;
}
