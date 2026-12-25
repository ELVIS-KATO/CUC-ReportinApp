/**
 * Generate non-persisted sample answers for the builder preview so calculated
 * fields and checks have something to work with (spec 9.8 "preview with sample data").
 */
import type { Answers, FieldDef, FormDefinition, SectionDef } from '../forms/types';

const SAMPLE_TEXT = 'Sample entry';
const CHURCHES = ['Church A', 'Church B'];

function sampleValue(f: FieldDef): unknown {
  switch (f.type) {
    case 'integer':
    case 'currency':
    case 'decimal':
      return f.min !== undefined && f.min > 0 ? f.min : 5;
    case 'percent':
      return 50;
    case 'yes_no':
      return 'yes';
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
    case 'attachment':
    case 'auto':
    case 'calculated':
    case 'heading':
    case 'blank':
    case 'static_text':
    default:
      return null;
  }
}

function fillContainer(section: SectionDef, out: Record<string, unknown>, churchKeyed: boolean): void {
  const keys = ['fields', 'rows', 'items', 'entries'] as const;
  for (const container of keys) {
    const elements = (section as unknown as Record<string, FieldDef[] | undefined>)[container];
    if (!Array.isArray(elements)) continue;
    for (const el of elements) {
      if (!el?.key || el.calc) continue;
      const v = sampleValue(el);
      if (v === null) continue;
      if (churchKeyed) {
        // church_table/matrix cells: {field_key: {row_key: value}}? Mirror the
        // renderer's answers shape: section.key → row key → column key.
        for (const rowKey of CHURCHES) {
          out[rowKey] = out[rowKey] ?? {};
          (out[rowKey] as Record<string, unknown>)[el.key] = v;
        }
      } else {
        out[el.key] = v;
      }
    }
  }
}

export function generateSampleAnswers(definition: FormDefinition): Answers {
  const answers: Answers = {};
  for (const section of definition.sections ?? []) {
    if (!section?.key || section.review_panel) continue;
    const out: Record<string, unknown> = {};
    if (section.layout === 'blocks') {
      for (const block of section.block_sections ?? []) {
        for (const church of CHURCHES) {
          const blockOut: Record<string, unknown> = {};
          fillContainer(block, blockOut, false);
          out[church] = blockOut;
        }
      }
    } else {
      const churchKeyed = section.layout === 'church_table' || section.layout === 'matrix';
      fillContainer(section, out, churchKeyed);
    }
    answers[section.key] = out;
  }
  return answers;
}
