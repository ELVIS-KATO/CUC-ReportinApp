import i18n from '../../i18n';
import { label, type FieldDef, type FormDefinition, type SectionDef } from './types';

function findField(section: SectionDef, key: string): FieldDef | undefined {
  const own = [...(section.fields ?? []), ...(section.items ?? []), ...(section.columns ?? []), ...(section.rows ?? [])];
  const hit = own.find((f) => f.key === key);
  if (hit) return hit;
  for (const b of section.block_sections ?? []) {
    const nested = findField(b, key);
    if (nested) return nested;
  }
  return undefined;
}

function rowSuffix(path: string): string {
  const nums = path.split('.').filter((p) => /^\d+$/.test(p));
  if (nums.length === 0) return '';
  const n = Number(nums[nums.length - 1]) + 1;
  const text = typeof i18n.t === 'function' ? i18n.t('forms.row_n', { n, defaultValue: `row ${n}` }) : `row ${n}`;
  return ` (${text})`;
}

/** Human label for an answer path ("section.rows.0.col"): the field's label plus the row ("Organisation (row 1)") for table/repeat paths, else the path itself. */
export function fieldLabelForPath(definition: Pick<FormDefinition, 'sections'> | null | undefined, path: string): string {
  if (!definition) return path;
  const row = rowSuffix(path);
  const parts = path.split('.').filter((p) => !/^\d+$/.test(p));
  const section = definition.sections.find((s) => s.key === parts[0]);
  if (!section) return path;
  for (let i = parts.length - 1; i >= 1; i--) {
    const f = findField(section, parts[i]);
    const text = f ? label(f.label) : '';
    if (text) return text + row;
  }
  return label(section.title) ? label(section.title) + row : path;
}
