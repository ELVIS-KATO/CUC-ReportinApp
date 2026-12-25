/**
 * The property registry covers every v2 key of tests/definition-keys.json (shared with the PHP validator),
 * with the same value kind, so a key the format learns cannot be left out of the builder (docs/p5/DESIGN.md 4.1).
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

import { describe, expect, it } from 'vitest';

import { allColumnProps, columnProps, ELEMENT_TYPES, elementProps, ITEM_PROPS, MATRIX_ROW_PROPS, OBJECT_PROPS, DOCUMENT_PROPS, SECTION_COMMON, SECTION_LAYOUT_PROPS, sectionProps, TABLE_HEADER_PROPS, type PropertyDef } from '../src/features/builder/properties';

type KeyDef = { key: string; kind: string; values?: unknown[]; default?: unknown; when_type?: string[]; open?: boolean };
const data = JSON.parse(readFileSync(resolve(__dirname, '../../tests/definition-keys.json'), 'utf8')) as {
  document: KeyDef[];
  section: { common: KeyDef[]; layouts: Record<string, KeyDef[]> };
  element: { types: Record<string, KeyDef[]>; containers: Record<string, KeyDef[]>; matrix_row: KeyDef[] };
  column: { typed: KeyDef[]; church_table: KeyDef[]; table_header: KeyDef[] };
  objects: Record<string, KeyDef[]>;
};

const keysOf = (list: readonly { key: string }[]) => list.map((p) => p.key).sort();

/** Same keys, and for each the same value kind, enum values and default. */
function expectCovers(registry: readonly PropertyDef[], expected: readonly KeyDef[], where: string) {
  expect(keysOf(registry), `${where}: keys`).toEqual(keysOf(expected));
  for (const e of expected) {
    const r = registry.find((p) => p.key === e.key)!;
    expect(r.kind, `${where}.${e.key}: kind`).toBe(e.kind);
    if (e.values) expect([...(r.values ?? [])], `${where}.${e.key}: values`).toEqual(e.values);
    if (e.default !== undefined) expect(r.default, `${where}.${e.key}: default`).toBe(e.default);
    if (e.when_type) expect([...(r.whenType ?? [])], `${where}.${e.key}: when_type`).toEqual(e.when_type);
  }
}

describe('builder property registry vs tests/definition-keys.json', () => {
  it('covers the document level', () => {
    expectCovers(DOCUMENT_PROPS, data.document, 'document');
  });

  it('covers a section: the common keys and those of each layout', () => {
    expectCovers(SECTION_COMMON, data.section.common, 'section.common');
    expect(Object.keys(SECTION_LAYOUT_PROPS).sort()).toEqual(Object.keys(data.section.layouts).sort());
    for (const [layout, expected] of Object.entries(data.section.layouts)) {
      expectCovers(SECTION_LAYOUT_PROPS[layout], expected, `section.${layout}`);
      expectCovers(sectionProps(layout), [...data.section.common, ...expected], `sectionProps(${layout})`);
    }
  });

  it('covers an element of every type', () => {
    expect([...ELEMENT_TYPES].sort()).toEqual(Object.keys(data.element.types).sort());
    for (const [type, expected] of Object.entries(data.element.types)) {
      // `type` lists the values the type allows in `heading` and `blank`; the registry keeps the full list for the switch.
      const registry = elementProps(type).map((p) => (p.key === 'type' ? { ...p, values: undefined } : p));
      const exp = expected.map((p) => (p.key === 'type' ? { ...p, values: undefined } : p));
      expectCovers(registry, exp, `element.${type}`);
    }
    expectCovers(ITEM_PROPS, data.element.containers.items, 'element.containers.items');
    expectCovers(MATRIX_ROW_PROPS, data.element.matrix_row, 'element.matrix_row');
  });

  it('covers a typed column, a church-table column and a table header column', () => {
    expectCovers(allColumnProps(), data.column.typed, 'column.typed');
    expectCovers(allColumnProps('church_table'), [...data.column.typed, ...data.column.church_table], 'column.church_table');
    expectCovers(TABLE_HEADER_PROPS, data.column.table_header, 'column.table_header');
  });

  it('shows the choice and rating keys only on the types they suit', () => {
    expect(keysOf(columnProps('integer'))).not.toContain('options');
    expect(keysOf(columnProps('single_choice'))).toContain('options');
    expect(keysOf(columnProps('rating'))).toEqual(expect.arrayContaining(['step', 'labels']));
    expect(keysOf(columnProps('text'))).not.toContain('step');
  });

  it('covers the nested objects', () => {
    expect(Object.keys(OBJECT_PROPS).sort()).toEqual(Object.keys(data.objects).sort());
    for (const [name, expected] of Object.entries(data.objects)) expectCovers(OBJECT_PROPS[name], expected, `objects.${name}`);
  });
});
