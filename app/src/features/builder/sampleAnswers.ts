/**
 * Generate non-persisted sample answers for the builder preview so calculated
 * fields and checks have something to work with (spec 9.8 "preview with sample data").
 * The shapes are the ones the renderer and the server use (docs/form-definition-v2.md 5):
 *   fields, narrative, two_column_items, table   { key: value }
 *   matrix                                       { rowKey: { columnKey: value } }
 *   church_table                                 { church_n: { _church_name, columnKey: value } }
 *   repeating_table                              [ { columnKey: value } ]
 *   blocks                                       { _district: { innerKey: data }, church_n: { _church_name, innerKey: data } }
 */
import type { Answers, FieldDef, FormDefinition, SectionDef } from '../forms/types';

const SAMPLE_TEXT = 'Sample entry';
const CHURCHES = ['Church A', 'Church B'];
const REPEAT_ROWS = 2;

export function sampleValue(f: FieldDef, seed = 0): unknown {
  switch (f.type) {
    case 'integer':
    case 'currency':
    case 'decimal': {
      const base = f.min !== undefined && f.min > 0 ? f.min : 5;
      const v = base + seed;
      return f.max !== undefined ? Math.min(v, f.max) : v;
    }
    case 'percent':
      return 50;
    case 'yes_no':
      return true;
    case 'declaration':
      return true;
    case 'date':
      return '2026-01-15';
    case 'single_choice':
      return f.options?.[0]?.value ?? 'option_a';
    case 'month':
      return '2026-01';
    case 'rating':
      return f.max ?? 5;
    case 'multi_choice':
    case 'checkbox_group':
      return [f.options?.[0]?.value ?? 'option_a'];
    case 'long_text':
    case 'text':
      return SAMPLE_TEXT;
    default:
      // attachment, auto, calculated, heading, blank, static_text: nothing to enter
      return null;
  }
}

function scalars(elements: FieldDef[] | undefined, seed = 0): Record<string, unknown> {
  const out: Record<string, unknown> = {};
  for (const el of elements ?? []) {
    if (!el?.key || el.calc || el.read_only) continue;
    const v = sampleValue(el, seed);
    if (v !== null) out[el.key] = v;
  }
  return out;
}

function sectionData(section: SectionDef): unknown {
  switch (section.layout) {
    case 'fields':
    case 'narrative':
      return scalars(section.fields);
    case 'two_column_items':
      return scalars(section.items);
    case 'table':
      return scalars(section.rows);
    case 'matrix': {
      const out: Record<string, Record<string, unknown>> = {};
      (section.rows ?? []).forEach((row, i) => {
        if (row?.key) out[row.key] = scalars(section.columns, i);
      });
      return out;
    }
    case 'church_table': {
      const out: Record<string, Record<string, unknown>> = {};
      CHURCHES.forEach((name, i) => {
        out[`church_${i + 1}`] = { _church_name: name, ...scalars(section.columns, i) };
      });
      return out;
    }
    case 'repeating_table':
      return Array.from({ length: Math.max(REPEAT_ROWS, section.min_rows ?? 0) }, (_, i) => scalars(section.columns, i));
    case 'blocks': {
      const block = (): Record<string, unknown> => {
        const b: Record<string, unknown> = {};
        for (const inner of section.block_sections ?? []) if (inner?.key) b[inner.key] = sectionData(inner);
        return b;
      };
      const out: Record<string, unknown> = { _district: block() };
      CHURCHES.forEach((name, i) => { out[`church_${i + 1}`] = { _church_name: name, ...block() }; });
      return out;
    }
    default:
      return {};
  }
}

export function generateSampleAnswers(definition: FormDefinition): Answers {
  const answers: Answers = {};
  for (const section of definition.sections ?? []) {
    if (!section?.key || section.review_panel || section.layout === 'sign_off') continue;
    answers[section.key] = sectionData(section);
  }
  return answers;
}
