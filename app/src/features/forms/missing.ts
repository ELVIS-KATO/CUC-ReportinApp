/** Required-but-empty inputs in one section — the "items to fix" box on the fill screen. */
import { label, type Answers, type FieldDef, type Label, type RowDef, type SectionDef } from './types';
import { isVisible, visibleItems } from './visibility';

function isFilled(v: unknown): boolean {
  return v !== null && v !== undefined && v !== '' && !(Array.isArray(v) && v.length === 0);
}

/** Hidden items (visible_if) are never required (L107). */
export function missingFields(section: SectionDef, data: unknown, max = 3, all?: Answers): string[] {
  if (!isVisible(section.visible_if, undefined, all)) return [];
  const out: string[] = [];
  const push = (text: string) => { if (out.length < max) out.push(text); };

  const scalarMissing = (fields: (FieldDef | RowDef)[], d: Record<string, unknown> | undefined, rows = false) => {
    for (const f of visibleItems(fields, d, all)) {
      if (f.type === 'heading' || f.type === 'blank' || f.type === 'static_text' || f.calc || f.type === 'auto' || !f.required) continue;
      if (!isFilled(d?.[f.key])) {
        push(rows ? `Row ${'no' in f ? f.no ?? f.key : f.key} is empty.` : `${label(f.label as Label)} is empty.`);
      }
    }
  };

  const d = data as Record<string, unknown> | undefined;
  switch (section.layout) {
    case 'fields':
    case 'narrative':
    case 'declaration':
      scalarMissing(section.fields ?? [], d);
      break;
    case 'two_column_items':
      scalarMissing(section.items ?? [], d);
      break;
    case 'table':
      scalarMissing(section.rows ?? [], d, true);
      break;
    case 'matrix':
    case 'church_table': {
      const cols = visibleItems((section.columns ?? []).filter((c) => !c.calc && !c.read_only && !c.carry_forward && c.required), undefined, all);
      for (const [rowKey, row] of Object.entries((d ?? {}) as Record<string, Record<string, unknown>>)) {
        if (rowKey === '_totals' || !row || typeof row !== 'object') continue;
        for (const col of cols) {
          if (!isFilled(row[col.key])) push(`${rowKey}: ${label(col.label)} is empty.`);
        }
      }
      break;
    }
  }

  return out;
}
