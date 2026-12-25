/** Key suggestions + uniqueness for the builder's "add element" flow. */
import type { FormDefinition, SectionDef } from '../forms/types';

/** Slugify a label into a valid snake_case key seed. */
export function suggestKey(text: string): string {
  const slug = text
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '_')
    .replace(/^_+|_+$/g, '')
    .slice(0, 40);
  return slug || 'field';
}

/** All element keys in the definition (sections + fields/rows/items/columns/blocks). */
export function allKeys(definition: FormDefinition): Set<string> {
  const keys = new Set<string>();
  const walk = (section: SectionDef) => {
    if (section.key) keys.add(section.key);
    for (const c of ['fields', 'rows', 'items', 'entries', 'columns'] as const) {
      const elements = (section as unknown as Record<string, { key?: string }[] | undefined>)[c];
      for (const el of elements ?? []) if (el?.key) keys.add(el.key);
    }
    for (const block of section.block_sections ?? []) walk(block);
  };
  for (const s of definition.sections ?? []) walk(s);
  for (const el of definition.header ?? []) if (el?.key) keys.add(el.key);
  return keys;
}

/** Unique variant of `base`: field, field_2, field_3… */
export function uniqueKey(base: string, taken: Set<string>): string {
  if (!taken.has(base)) return base;
  for (let i = 2; ; i++) {
    const candidate = `${base}_${i}`;
    if (!taken.has(candidate)) return candidate;
  }
}

/** Human-readable label map for formula summaries: key → label.en. */
export function labelMap(definition: FormDefinition): Map<string, string> {
  const map = new Map<string, string>();
  const text = (l: unknown): string | undefined =>
    typeof l === 'string' ? l : (l as { en?: string } | undefined)?.en;
  const walk = (section: SectionDef) => {
    for (const c of ['fields', 'rows', 'items', 'entries', 'columns'] as const) {
      const elements = (section as unknown as Record<string, { key?: string; label?: unknown }[] | undefined>)[c];
      for (const el of elements ?? []) {
        if (el?.key) {
          const label = text(el.label);
          if (label) map.set(el.key, label);
          if (label) map.set(`${section.key}.${el.key}`, label);
        }
      }
    }
    for (const block of section.block_sections ?? []) walk(block);
  };
  for (const s of definition.sections ?? []) walk(s);
  return map;
}

/** Map a server issue path like sections[2].rows[4].calc to a readable location. */
export function describeIssuePath(path: string, definition: FormDefinition): string {
  const m = path.match(/^sections\[(\d+)\](?:\.([a-z_]+)\[(\d+)\])?\.?(.*)$/);
  if (!m) return path;
  const section = definition.sections?.[Number(m[1])];
  const sectionName = section?.key ?? `#${Number(m[1]) + 1}`;
  if (m[2] !== undefined) {
    const elements = (section as Record<string, unknown> | undefined)?.[m[2]] as { key?: string }[] | undefined;
    const el = elements?.[Number(m[3])];
    return `Section ${sectionName} · ${m[2]} ${el?.key ?? `#${Number(m[3]) + 1}`} · ${m[4] || 'element'}`;
  }
  return `Section ${sectionName} · ${m[4] || 'section'}`;
}
