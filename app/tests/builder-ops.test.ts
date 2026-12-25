import { describe, expect, it } from 'vitest';

import { containersOf, itemsOf, LAYOUTS, primaryContainer } from '../src/features/builder/containers';
import {
  canMove, dropTarget, duplicateItem, getAt, insertFromPalette, listKind, moveBy, moveItem, moveToSection, newSection, removeItem, targetForPalette,
  type DropArea,
} from '../src/features/builder/dnd/ops';
import { allKeys } from '../src/features/builder/keys';
import { nodeInfo } from '../src/features/builder/nodeInfo';
import { setProp } from '../src/features/builder/setProp';
import { rowsToTicks, ticksToRows, withLocked, lockedViewers, compact, ZONE_LEADERS } from '../src/features/builder/ticks';
import { labelParts, withLabel } from '../src/features/builder/labels';
import type { FormDefinition } from '../src/features/forms/types';

const def = (): FormDefinition => ({
  key: 'demo_q', title: { en: 'Demo' }, cycle: 'quarterly', subject_level: 'district',
  sections: [
    { key: 'a', title: { en: 'A' }, layout: 'fields', fields: [
      { key: 'f1', type: 'integer', label: { en: 'One' } },
      { key: 'f2', type: 'integer', label: { en: 'Two' } },
      { key: 'f3', type: 'integer', label: { en: 'Three' } },
    ] },
    { key: 'b', title: { en: 'B' }, layout: 'matrix', rows: [{ key: 'r1', label: { en: 'R1' } }], columns: [{ key: 'c1', type: 'integer', label: { en: 'C1' } }] },
    { key: 'c', title: { en: 'C' }, layout: 'table', columns: [{ key: 'h1', label: { en: 'H' } }], rows: [{ key: 't1', type: 'integer', label: { en: 'T1' } }] },
    { key: 'd', title: { en: 'D' }, layout: 'blocks', block_sections: [{ key: 'd1', title: { en: 'D1' }, layout: 'fields', fields: [{ key: 'x', type: 'text', label: { en: 'X' } }] }] },
    { key: 'e', title: { en: 'E' }, layout: 'sign_off', entries: [{ role: 'submitter', label: { en: 'Sent by' } }] },
  ],
});
const keysOf = (d: FormDefinition, path: (string | number)[]) => (getAt(d, path) as { key: string }[]).map((x) => x.key);

describe('CONTAINERS per layout (the editor edited the wrong arrays)', () => {
  it('matches the arrays the renderer and the spec read', () => {
    expect(containersOf('matrix').map((c) => c.key).sort()).toEqual(['columns', 'rows']);
    expect(containersOf('repeating_table')).toEqual([{ key: 'columns', kind: 'column' }]);
    expect(containersOf('church_table')).toEqual([{ key: 'columns', kind: 'column' }]);
    expect(containersOf('table').find((c) => c.key === 'rows')?.kind).toBe('element');
    expect(containersOf('table').find((c) => c.key === 'columns')?.kind).toBe('table_column');
    expect(containersOf('blocks')).toEqual([{ key: 'block_sections', kind: 'section' }]);
    expect(containersOf('two_column_items')).toEqual([{ key: 'items', kind: 'element' }]);
    expect(containersOf('sign_off')[0].key).toBe('entries');
  });

  it('knows every layout, sign_off included', () => {
    expect([...LAYOUTS]).toContain('sign_off');
    expect(LAYOUTS).toHaveLength(9);
    expect(primaryContainer('matrix')?.key).toBe('columns');
    expect(primaryContainer('table')?.key).toBe('rows');
  });

  it('reads items of a container', () => {
    expect(itemsOf(def().sections[1], 'rows')).toHaveLength(1);
    expect(itemsOf(def().sections[1], 'items')).toEqual([]);
  });
});

describe('moveItem / moveBy', () => {
  it('moves down inside a list and adjusts the gap index', () => {
    const next = moveItem(def(), { list: ['sections', 0, 'fields'], index: 0 }, { list: ['sections', 0, 'fields'], index: 3 })!;
    expect(keysOf(next, ['sections', 0, 'fields'])).toEqual(['f2', 'f3', 'f1']);
  });

  it('moves up inside a list', () => {
    const next = moveItem(def(), { list: ['sections', 0, 'fields'], index: 2 }, { list: ['sections', 0, 'fields'], index: 0 })!;
    expect(keysOf(next, ['sections', 0, 'fields'])).toEqual(['f3', 'f1', 'f2']);
  });

  it('is a no-op position when dropped where it already is', () => {
    const next = moveItem(def(), { list: ['sections', 0, 'fields'], index: 1 }, { list: ['sections', 0, 'fields'], index: 2 })!;
    expect(keysOf(next, ['sections', 0, 'fields'])).toEqual(['f1', 'f2', 'f3']);
  });

  it('does not change its input', () => {
    const d = def();
    moveItem(d, { list: ['sections'], index: 0 }, { list: ['sections'], index: 3 });
    expect(keysOf(d, ['sections'])).toEqual(['a', 'b', 'c', 'd', 'e']);
  });

  it('reorders sections', () => {
    const next = moveItem(def(), { list: ['sections'], index: 4 }, { list: ['sections'], index: 0 })!;
    expect(keysOf(next, ['sections'])).toEqual(['e', 'a', 'b', 'c', 'd']);
  });

  it('moves a field from a fields section into a table row list (same kind)', () => {
    const next = moveItem(def(), { list: ['sections', 0, 'fields'], index: 0 }, { list: ['sections', 2, 'rows'], index: 1 })!;
    expect(keysOf(next, ['sections', 0, 'fields'])).toEqual(['f2', 'f3']);
    expect(keysOf(next, ['sections', 2, 'rows'])).toEqual(['t1', 'f1']);
  });

  it('refuses a move between kinds that do not mix (a header column into fields)', () => {
    expect(moveItem(def(), { list: ['sections', 2, 'columns'], index: 0 }, { list: ['sections', 0, 'fields'], index: 0 })).toBeNull();
    expect(canMove(def(), { list: ['sections', 1, 'rows'], index: 0 }, { list: ['sections', 0, 'fields'], index: 0 })).toBe(false);
  });

  it('lets a field become a column when its type suits a column, and refuses static text', () => {
    const d = def();
    expect(canMove(d, { list: ['sections', 0, 'fields'], index: 0 }, { list: ['sections', 1, 'columns'], index: 0 })).toBe(true);
    (d.sections[0].fields as { type: string }[])[1].type = 'static_text';
    expect(canMove(d, { list: ['sections', 0, 'fields'], index: 1 }, { list: ['sections', 1, 'columns'], index: 0 })).toBe(false);
  });

  it('moves a section into a blocks section, but never into itself', () => {
    const next = moveItem(def(), { list: ['sections'], index: 0 }, { list: ['sections', 3, 'block_sections'], index: 1 })!;
    expect(keysOf(next, ['sections'])).toEqual(['b', 'c', 'd', 'e']);
    expect(keysOf(next, ['sections', 2, 'block_sections'])).toEqual(['d1', 'a']);
    expect(moveItem(def(), { list: ['sections'], index: 3 }, { list: ['sections', 3, 'block_sections'], index: 0 })).toBeNull();
  });

  it('keyboard step up and down (WCAG 2.5.7)', () => {
    const up = moveBy(def(), { list: ['sections', 0, 'fields'], index: 1 }, -1)!;
    expect(keysOf(up, ['sections', 0, 'fields'])).toEqual(['f2', 'f1', 'f3']);
    const down = moveBy(def(), { list: ['sections', 0, 'fields'], index: 1 }, 1)!;
    expect(keysOf(down, ['sections', 0, 'fields'])).toEqual(['f1', 'f3', 'f2']);
    expect(moveBy(def(), { list: ['sections', 0, 'fields'], index: 0 }, -1)).toBeNull();
    expect(moveBy(def(), { list: ['sections', 0, 'fields'], index: 2 }, 1)).toBeNull();
  });

  it('"Move to section..." appends to the target section\'s element list', () => {
    const next = moveToSection(def(), { list: ['sections', 0, 'fields'], index: 0 }, ['sections', 2])!;
    expect(keysOf(next, ['sections', 2, 'rows'])).toEqual(['t1', 'f1']);
    // a sign-off section holds no fields
    expect(moveToSection(def(), { list: ['sections', 0, 'fields'], index: 0 }, ['sections', 4])).toBeNull();
    // a matrix takes it as a column
    expect(keysOf(moveToSection(def(), { list: ['sections', 0, 'fields'], index: 0 }, ['sections', 1])!, ['sections', 1, 'columns'])).toEqual(['c1', 'f1']);
  });
});

describe('insert, remove, duplicate', () => {
  it('inserts a palette element with a free key, and a section with the arrays of its layout', () => {
    const d = insertFromPalette(def(), { element: 'integer' }, { list: ['sections', 0, 'fields'], index: 1 })!;
    expect(keysOf(d, ['sections', 0, 'fields'])).toEqual(['f1', 'integer', 'f2', 'f3']);
    const again = insertFromPalette(d, { element: 'integer' }, { list: ['sections', 0, 'fields'], index: 0 })!;
    expect(keysOf(again, ['sections', 0, 'fields'])[0]).toBe('integer_2');
    const s = insertFromPalette(def(), { section: 'matrix' }, { list: ['sections'], index: 1 })!;
    const matrix = (s.sections[1] as unknown as { layout: string; rows: unknown[]; columns: unknown[] });
    expect(matrix.layout).toBe('matrix');
    expect(matrix.rows).toHaveLength(1);
    expect(matrix.columns).toEqual([]);
  });

  it('refuses to put an element where sections go and the reverse', () => {
    expect(insertFromPalette(def(), { element: 'integer' }, { list: ['sections'], index: 0 })).toBeNull();
    expect(insertFromPalette(def(), { section: 'fields' }, { list: ['sections', 0, 'fields'], index: 0 })).toBeNull();
    expect(insertFromPalette(def(), { element: 'heading' }, { list: ['sections', 1, 'columns'], index: 0 })).toBeNull();
  });

  it('a choice element starts with two options', () => {
    const d = insertFromPalette(def(), { element: 'single_choice' }, { list: ['sections', 0, 'fields'], index: 0 })!;
    expect((getAt(d, ['sections', 0, 'fields', 0, 'options']) as unknown[]).length).toBe(2);
  });

  it('a new section has unique keys', () => {
    const taken = allKeys(def());
    const s = newSection('table', taken);
    const cols = (s.columns as { key: string }[]).map((c) => c.key);
    expect(new Set([s.key, ...cols]).size).toBe(3);
    expect(allKeys(def()).has(s.key as string)).toBe(false);
  });

  it('removes', () => {
    expect(keysOf(removeItem(def(), { list: ['sections', 0, 'fields'], index: 1 })!, ['sections', 0, 'fields'])).toEqual(['f1', 'f3']);
    expect(removeItem(def(), { list: ['sections', 0, 'fields'], index: 9 })).toBeNull();
  });

  it('duplicates with new keys, also inside a blocks section', () => {
    const d = duplicateItem(def(), { list: ['sections', 0, 'fields'], index: 0 })!;
    expect(keysOf(d, ['sections', 0, 'fields'])).toEqual(['f1', 'f1_copy', 'f2', 'f3']);
    const blocks = duplicateItem(def(), { list: ['sections'], index: 3 })!;
    const keys = allKeys(blocks);
    expect(keys.has('d_copy')).toBe(true);
    expect(keys.has('d1_copy')).toBe(true);
    expect(keys.has('x_copy')).toBe(true);
    // every key is unique across the form
    const all: string[] = [];
    const walk = (v: unknown) => { if (Array.isArray(v)) v.forEach(walk); else if (v && typeof v === 'object') { const o = v as Record<string, unknown>; if (typeof o.key === 'string') all.push(o.key); Object.values(o).forEach(walk); } };
    walk(blocks.sections);
    expect(new Set(all).size).toBe(all.length);
  });

  it('palette click targets: after the selected element, else the selected section, else the first section that takes it', () => {
    expect(targetForPalette(def(), ['sections', 0, 'fields', 1], { element: 'text' })).toEqual({ list: ['sections', 0, 'fields'], index: 2 });
    expect(targetForPalette(def(), ['sections', 1], { element: 'text' })).toEqual({ list: ['sections', 1, 'columns'], index: 1 });
    expect(targetForPalette(def(), [], { element: 'text' })).toEqual({ list: ['sections', 0, 'fields'], index: 3 });
    expect(targetForPalette(def(), ['sections', 1], { section: 'fields' })).toEqual({ list: ['sections'], index: 2 });
    expect(targetForPalette(def(), null, { section: 'fields' })).toEqual({ list: ['sections'], index: 5 });
  });

  it('knows what a list holds', () => {
    expect(listKind(def(), ['sections'])).toBe('section_list');
    expect(listKind(def(), ['sections', 3, 'block_sections'])).toBe('section');
    expect(listKind(def(), ['sections', 2, 'columns'])).toBe('table_column');
    expect(listKind(def(), ['sections', 1, 'rows'])).toBe('matrix_row');
    expect(listKind(def(), ['header'])).toBe('element');
  });
});

describe('dropTarget (where a pointer drops)', () => {
  const areas: DropArea[] = [
    { list: ['sections'], index: 0, rect: { x: 0, y: 0, width: 400, height: 300 } },
    { list: ['sections', 0, 'fields'], index: 0, rect: { x: 10, y: 40, width: 380, height: 60 } },
    { list: ['sections', 0, 'fields'], index: 1, rect: { x: 10, y: 110, width: 380, height: 60 } },
    { list: ['sections', 1, 'fields'], index: 0, empty: true, rect: { x: 10, y: 200, width: 380, height: 40 } },
  ];

  it('upper half is the gap before, lower half the gap after, and the smallest area wins', () => {
    expect(dropTarget(areas, 100, 50)).toEqual({ list: ['sections', 0, 'fields'], index: 0 });
    expect(dropTarget(areas, 100, 95)).toEqual({ list: ['sections', 0, 'fields'], index: 1 });
    expect(dropTarget(areas, 100, 160)).toEqual({ list: ['sections', 0, 'fields'], index: 2 });
  });

  it('an empty list takes the drop as its first item', () => {
    expect(dropTarget(areas, 100, 220)).toEqual({ list: ['sections', 1, 'fields'], index: 0 });
  });

  it('falls back to the section around the point, and to nothing outside', () => {
    expect(dropTarget(areas, 100, 20)).toEqual({ list: ['sections'], index: 0 });
    expect(dropTarget(areas, 900, 900)).toBeNull();
  });
});

describe('node info and edits', () => {
  it('finds the registry entries for each kind of node', () => {
    expect(nodeInfo(def(), [])?.kind).toBe('document');
    expect(nodeInfo(def(), ['sections', 1])?.kind).toBe('section');
    expect(nodeInfo(def(), ['sections', 1, 'columns', 0])?.kind).toBe('column');
    expect(nodeInfo(def(), ['sections', 1, 'rows', 0])?.kind).toBe('matrix_row');
    expect(nodeInfo(def(), ['sections', 2, 'columns', 0])?.kind).toBe('table_column');
    expect(nodeInfo(def(), ['sections', 3, 'block_sections', 0, 'fields', 0])?.kind).toBe('element');
    expect(nodeInfo(def(), ['sections', 4, 'entries', 0])?.kind).toBe('entry');
    expect(nodeInfo(def(), ['sections', 9])).toBeNull();
    expect(nodeInfo(def(), ['sections', 0, 'fields', 0])?.props.map((p) => p.key)).toContain('calc');
  });

  it('removes a key when its value is unset, and keeps a false', () => {
    const d = setProp(def(), ['sections', 0, 'fields', 0], 'required', true);
    expect((getAt(d, ['sections', 0, 'fields', 0]) as { required?: boolean }).required).toBe(true);
    const off = setProp(d, ['sections', 0, 'fields', 0], 'required', undefined);
    expect('required' in (getAt(off, ['sections', 0, 'fields', 0]) as object)).toBe(false);
    const kept = setProp(def(), ['sections', 1], 'row_numbers', false);
    expect((getAt(kept, ['sections', 1]) as { row_numbers?: boolean }).row_numbers).toBe(false);
  });

  it('writes labels as {en, lg?}', () => {
    expect(withLabel('Plain', 'lg', 'Lug')).toEqual({ en: 'Plain', lg: 'Lug' });
    expect(withLabel({ en: 'A', lg: 'B' }, 'lg', '')).toEqual({ en: 'A' });
    expect(labelParts(undefined)).toEqual({ en: '', lg: '' });
  });
});

describe('ticks (D27, L147)', () => {
  it('round-trips rows, with zone leaders as a viewer', () => {
    const rows = [
      { unit_key: 'youth', audience: 'unit', section_key: null },
      { unit_key: null, audience: 'zone_leaders', section_key: null },
      { unit_key: 'health', audience: 'unit', section_key: 'b' },
    ];
    const ticks = rowsToTicks(rows);
    expect(ticks).toEqual({ form: ['youth', ZONE_LEADERS], sections: { b: ['health'] } });
    expect(ticksToRows(ticks)).toEqual(rows);
  });

  it('the owner and the recipients stay ticked', () => {
    const recipients = { form: ['youth'], sections: { b: ['health'] } };
    const locked = lockedViewers('president', recipients);
    expect(locked.sort()).toEqual(['health', 'president', 'youth']);
    expect(withLocked([], locked).sort()).toEqual(['health', 'president', 'youth']);
    expect(withLocked(['stewardship'], ['president'])).toEqual(['president', 'stewardship']);
  });

  it('an emptied section follows the form again', () => {
    expect(compact({ form: ['a'], sections: { x: [], y: ['b'] } })).toEqual({ form: ['a'], sections: { y: ['b'] } });
  });
});
