/**
 * Pure editing operations of the builder canvas (docs/p5/DESIGN.md 4.2). Drag and drop, the keyboard
 * buttons ("Move up", "Move to section...") and the palette's click-to-add all call these, so every
 * path to a change is one tested function (WCAG 2.5.7: nothing needs a drag).
 *
 * A definition is addressed by a Path (`['sections', 2, 'fields']` is a list, plus an index an item).
 * Operations never change their input; they return a new definition, or null when the move is not allowed.
 */
import type { FormDefinition } from '../../forms/types';
import { containersOf, typesFor, type ContainerKind, type Layout } from '../containers';
import { allKeys, suggestKey, uniqueKey } from '../keys';

export type Path = readonly (string | number)[];
export type ItemRef = { list: Path; index: number };

type Json = Record<string, unknown>;

export function clone<T>(value: T): T {
  return JSON.parse(JSON.stringify(value)) as T;
}

export function getAt(root: unknown, path: Path): unknown {
  let cur: unknown = root;
  for (const seg of path) {
    if (cur === null || typeof cur !== 'object') return undefined;
    cur = (cur as Record<string | number, unknown>)[seg];
  }
  return cur;
}

export function listAt(def: unknown, path: Path): unknown[] | null {
  const v = getAt(def, path);
  return Array.isArray(v) ? v : null;
}

export function samePath(a: Path, b: Path): boolean {
  return a.length === b.length && a.every((s, i) => s === b[i]);
}

/** True when `path` is `prefix` or lies below it. */
export function startsWith(path: Path, prefix: Path): boolean {
  return prefix.length <= path.length && prefix.every((s, i) => s === path[i]);
}

/** What the items of a list are: a section, or an element-like kind of the owning layout (docs 5). */
export type ListKind = ContainerKind | 'section_list';

export function listKind(def: FormDefinition, list: Path): ListKind | null {
  if (list.length === 1 && list[0] === 'header') return 'element';
  if (list.length === 1 && list[0] === 'sections') return 'section_list';
  const key = list[list.length - 1];
  const owner = getAt(def, list.slice(0, -1)) as Json | undefined;
  if (!owner || typeof key !== 'string' || typeof owner !== 'object') return null;
  return containersOf(owner.layout as string).find((c) => c.key === key)?.kind ?? null;
}

/** A column and an element share the field shape, so they may swap when the type is one both allow. */
function accepts(target: ListKind, source: ListKind, item: unknown): boolean {
  if (target === source) return true;
  const fieldLike = (k: ListKind) => k === 'element' || k === 'column';
  if (fieldLike(target) && fieldLike(source)) {
    const type = (item as Json | undefined)?.type as string | undefined;
    return type === undefined || typesFor(target as ContainerKind).includes(type);
  }
  if (target === 'section' && source === 'section_list') return true;
  if (target === 'section_list' && source === 'section') return true;
  return false;
}

/** Whether an item of `from` may be dropped into `to` (same kind, or a field-like swap the type allows). */
export function canMove(def: FormDefinition, from: ItemRef, to: ItemRef): boolean {
  const fk = listKind(def, from.list);
  const tk = listKind(def, to.list);
  if (!fk || !tk) return false;
  const item = listAt(def, from.list)?.[from.index];
  if (item === undefined) return false;
  // A section can never go inside itself.
  if (startsWith(to.list, [...from.list, from.index])) return false;
  return accepts(tk, fk, item);
}

/** Move an item. `to.index` is the gap in the destination list as it is now (0 to length). */
export function moveItem(def: FormDefinition, from: ItemRef, to: ItemRef): FormDefinition | null {
  if (!canMove(def, from, to)) return null;
  const next = clone(def);
  const src = listAt(next, from.list);
  const dst = listAt(next, to.list);
  if (!src || !dst) return null;
  const [item] = src.splice(from.index, 1);
  let at = Math.max(0, Math.min(to.index, dst.length + (src === dst ? 1 : 0)));
  if (src === dst && from.index < to.index) at -= 1;
  at = Math.max(0, Math.min(at, dst.length));
  dst.splice(at, 0, item);
  return next;
}

export function insertItem(def: FormDefinition, to: ItemRef, item: unknown): FormDefinition | null {
  const next = clone(def);
  const dst = listAt(next, to.list);
  if (!dst) return null;
  dst.splice(Math.max(0, Math.min(to.index, dst.length)), 0, item);
  return next;
}

export function removeItem(def: FormDefinition, ref: ItemRef): FormDefinition | null {
  const next = clone(def);
  const list = listAt(next, ref.list);
  if (!list || ref.index < 0 || ref.index >= list.length) return null;
  list.splice(ref.index, 1);
  return next;
}

/** One step up (-1) or down (+1) inside the list. Null at the ends. */
export function moveBy(def: FormDefinition, ref: ItemRef, delta: -1 | 1): FormDefinition | null {
  const list = listAt(def, ref.list);
  if (!list) return null;
  const target = ref.index + delta;
  if (target < 0 || target >= list.length) return null;
  return moveItem(def, ref, { list: ref.list, index: delta === 1 ? target + 1 : target });
}

/** Keys of an item and everything inside it, rewritten to be free in the form (`name`, `name_copy`...). */
function rekey(item: unknown, taken: Set<string>): void {
  if (Array.isArray(item)) { for (const x of item) rekey(x, taken); return; }
  if (item === null || typeof item !== 'object') return;
  const o = item as Json;
  if (typeof o.key === 'string' && o.key !== '') {
    o.key = uniqueKey(`${o.key.replace(/_copy(_\d+)?$/, '')}_copy`, taken);
    taken.add(o.key as string);
  }
  for (const [k, v] of Object.entries(o)) {
    if (k === 'key' || k === 'label' || k === 'title') continue;
    if (v && typeof v === 'object') rekey(v, taken);
  }
}

/** A copy of the item right after it, with fresh keys. */
export function duplicateItem(def: FormDefinition, ref: ItemRef): FormDefinition | null {
  const next = clone(def);
  const list = listAt(next, ref.list);
  const item = list?.[ref.index];
  if (!list || item === undefined) return null;
  const copy = clone(item);
  rekey(copy, allKeys(next));
  list.splice(ref.index + 1, 0, copy);
  return next;
}

/** Move an element to the end of another section's element list (the "Move to section..." command). */
export function moveToSection(def: FormDefinition, from: ItemRef, sectionPath: Path): FormDefinition | null {
  const section = getAt(def, sectionPath) as Json | undefined;
  if (!section) return null;
  const fk = listKind(def, from.list);
  const target = containersOf(section.layout as string).find((c) => accepts(c.kind, fk as ListKind, listAt(def, from.list)?.[from.index]));
  if (!target) return null;
  const list = listAt(def, [...sectionPath, target.key]);
  const to: ItemRef = { list: [...sectionPath, target.key], index: list ? list.length : 0 };
  if (!list) {
    const withList = clone(def);
    (getAt(withList, sectionPath) as Json)[target.key] = [];
    return moveItem(withList, from, to);
  }
  return moveItem(def, from, to);
}

// ---- new things ----------------------------------------------------------------------------------

const NEW_LABEL = (text: string) => ({ en: text });

/** A new element of this type for a field-like container. Choice types start with two options. */
export function newElement(type: string, kind: ContainerKind, taken: Set<string>, labelText = 'New field'): Json {
  const base = type === 'blank' ? 'blank' : suggestKey(type);
  const key = uniqueKey(base, taken);
  taken.add(key);
  if (type === 'blank') return { type: 'blank' };
  if (type === 'heading') return { key, type, label: NEW_LABEL('Heading') };
  if (type === 'static_text') return { key, type, text: NEW_LABEL('Printed text') };
  const el: Json = { key, type, label: NEW_LABEL(labelText) };
  if (type === 'single_choice' || type === 'multi_choice' || type === 'checkbox_group') {
    el.options = [{ value: 'option_1', label: NEW_LABEL('Option 1') }, { value: 'option_2', label: NEW_LABEL('Option 2') }];
  }
  if (type === 'calculated') el.calc = '0';
  if (type === 'auto') el.source = 'period.label';
  if (kind === 'column') delete el.no;
  return el;
}

export function newItemForKind(kind: ListKind, taken: Set<string>): Json | null {
  switch (kind) {
    case 'element': return newElement('integer', kind, taken);
    case 'column': return newElement('integer', kind, taken);
    case 'table_column': { const key = uniqueKey('column', taken); taken.add(key); return { key, label: NEW_LABEL('Column') }; }
    case 'matrix_row': { const key = uniqueKey('row', taken); taken.add(key); return { key, label: NEW_LABEL('Row') }; }
    case 'entry': return { role: 'submitter', label: NEW_LABEL('Submitted by') };
    case 'section_list':
    case 'section': return newSection('fields', taken);
  }
}

/** A new empty section of a layout, with the arrays the layout needs. */
export function newSection(layout: string, taken: Set<string>): Json {
  const key = uniqueKey(suggestKey(layout === 'fields' ? 'section' : layout), taken);
  taken.add(key);
  const section: Json = { key, title: NEW_LABEL('New section'), layout };
  for (const c of containersOf(layout as Layout)) {
    if (c.kind === 'entry') section[c.key] = [{ role: 'submitter', label: NEW_LABEL('Submitted by') }];
    else section[c.key] = [];
  }
  if (layout === 'matrix') {
    const rowKey = uniqueKey('row_1', taken);
    taken.add(rowKey);
    section.rows = [{ key: rowKey, label: NEW_LABEL('Row 1') }];
  }
  if (layout === 'table') {
    const item = uniqueKey('item', taken);
    taken.add(item);
    const value = uniqueKey('value', taken);
    taken.add(value);
    section.columns = [{ key: item, label: NEW_LABEL('Item') }, { key: value, label: NEW_LABEL('Value') }];
  }
  return section;
}

/**
 * Insert something the palette offers at a gap. `kind` says what is wanted: a section layout
 * (`{section: layout}`) or an element type (`{element: type}`).
 */
export type PaletteItem = { section: string } | { element: string };

export function insertFromPalette(def: FormDefinition, item: PaletteItem, to: ItemRef): FormDefinition | null {
  const kind = listKind(def, to.list);
  if (!kind) return null;
  const taken = allKeys(def);
  if ('section' in item) {
    if (kind !== 'section_list' && kind !== 'section') return null;
    return insertItem(def, to, newSection(item.section, taken));
  }
  if (kind !== 'element' && kind !== 'column') return null;
  if (!typesFor(kind).includes(item.element)) return null;
  return insertItem(def, to, newElement(item.element, kind, taken));
}

/**
 * Where a click on a palette item puts it: after the selected element, else at the end of the selected
 * section's element list, else at the end of the first section that can take it.
 */
export function targetForPalette(def: FormDefinition, selected: Path | null, item: PaletteItem): ItemRef | null {
  const sections = def.sections ?? [];
  if ('section' in item) {
    // after the selected top-level section, or at the end
    if (selected && selected[0] === 'sections' && typeof selected[1] === 'number') return { list: ['sections'], index: selected[1] + 1 };
    return { list: ['sections'], index: sections.length };
  }
  const accepting = (sectionPath: Path): ItemRef | null => {
    const section = getAt(def, sectionPath) as Json | undefined;
    if (!section) return null;
    const c = containersOf(section.layout as string).find((x) => x.kind === 'element' || x.kind === 'column');
    if (!c) return null;
    const len = listAt(def, [...sectionPath, c.key])?.length ?? 0;
    return { list: [...sectionPath, c.key], index: len };
  };
  if (selected && selected.length >= 2) {
    const last = selected[selected.length - 1];
    if (typeof last === 'number') {
      const list = selected.slice(0, -1);
      const k = listKind(def, list);
      if (k === 'element' || k === 'column') return { list, index: last + 1 };
    }
    // a section is selected: its own element list
    const ref = accepting(selected);
    if (ref) return ref;
    // an item of a non-element list (a table header column): the section holding it
    const holder = accepting(selected.slice(0, -2));
    if (holder) return holder;
  }
  for (let i = 0; i < sections.length; i++) {
    const ref = accepting(['sections', i]);
    if (ref) return ref;
  }
  return null;
}

// ---- drop targets -------------------------------------------------------------------------------

export type Rect = { x: number; y: number; width: number; height: number };
/** One registered drop area: an existing item (gap before or after it) or an empty list. */
export type DropArea = { list: Path; index: number; rect: Rect; empty?: boolean };

const area = (r: Rect) => r.width * r.height;

/**
 * Which gap a pointer at (x, y) means. Among the areas the point lies in (with `slop` pixels around), the
 * smallest wins, so an element inside a section beats the section. The upper half of an item is the gap
 * before it and the lower half the gap after it; an empty list takes the point as its gap 0.
 */
export function dropTarget(areas: readonly DropArea[], x: number, y: number, slop = 8): ItemRef | null {
  let best: DropArea | null = null;
  for (const a of areas) {
    const r = a.rect;
    if (x < r.x - slop || x > r.x + r.width + slop || y < r.y - slop || y > r.y + r.height + slop) continue;
    if (!best || area(r) < area(best.rect)) best = a;
  }
  if (!best) return null;
  if (best.empty) return { list: best.list, index: 0 };
  const mid = best.rect.y + best.rect.height / 2;
  return { list: best.list, index: y < mid ? best.index : best.index + 1 };
}

/** The path of an item as a stable string (for React keys and selection comparison). */
export function pathId(path: Path): string {
  return path.join('/');
}
