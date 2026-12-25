/**
 * Where each section layout keeps its elements (docs/form-definition-v2.md 5, tests/definition-keys.json).
 * The builder's canvas, outline and property panel all read this one table, so a layout is edited in
 * the array the renderer and the server read (the old editor edited `items` of a matrix and `rows` of a
 * repeating table, which they never read).
 */
import type { SectionDef } from '../forms/types';

export const LAYOUTS = [
  'fields', 'narrative', 'two_column_items', 'table', 'matrix', 'church_table', 'repeating_table', 'blocks', 'sign_off',
] as const;
export type Layout = (typeof LAYOUTS)[number];

/**
 * element: a field, item or row (any v2 type); column: a typed column; table_column: a table's header
 * column (key, label, width, align); matrix_row: key, label; section: an inner section of a blocks
 * section; entry: a sign-off confirmation.
 */
export type ContainerKind = 'element' | 'column' | 'table_column' | 'matrix_row' | 'section' | 'entry';
export type ContainerSpec = { key: string; kind: ContainerKind };

const CONTAINERS: Record<Layout, ContainerSpec[]> = {
  fields: [{ key: 'fields', kind: 'element' }],
  narrative: [{ key: 'fields', kind: 'element' }],
  two_column_items: [{ key: 'items', kind: 'element' }],
  table: [{ key: 'columns', kind: 'table_column' }, { key: 'rows', kind: 'element' }],
  matrix: [{ key: 'columns', kind: 'column' }, { key: 'rows', kind: 'matrix_row' }],
  church_table: [{ key: 'columns', kind: 'column' }],
  repeating_table: [{ key: 'columns', kind: 'column' }],
  blocks: [{ key: 'block_sections', kind: 'section' }],
  sign_off: [{ key: 'entries', kind: 'entry' }],
};

/** The arrays a section of this layout holds, in the order the canvas draws them. */
export function containersOf(layout: string | undefined): ContainerSpec[] {
  return CONTAINERS[(layout ?? 'fields') as Layout] ?? CONTAINERS.fields;
}

/** The container the palette's element types go into (a table's header columns and sign-off entries have no type). */
export function primaryContainer(layout: string | undefined): ContainerSpec | null {
  const list = containersOf(layout);
  return list.find((c) => c.kind === 'element' || c.kind === 'column') ?? list[0] ?? null;
}

/** The items of one container of a section (an empty list when it is not there yet). */
export function itemsOf(section: SectionDef, container: string): Record<string, unknown>[] {
  const v = (section as unknown as Record<string, unknown>)[container];
  return Array.isArray(v) ? (v as Record<string, unknown>[]) : [];
}

/** Element types of a container: a typed column cannot be a heading, blank or static_text. */
export function typesFor(kind: ContainerKind): string[] {
  const typed = ['integer', 'decimal', 'percent', 'currency', 'text', 'long_text', 'date', 'month', 'yes_no', 'single_choice', 'multi_choice', 'checkbox_group', 'rating', 'attachment', 'auto', 'calculated', 'declaration'];
  if (kind === 'column') return typed;
  if (kind === 'element') return [...typed, 'static_text', 'heading', 'blank'];
  return [];
}
