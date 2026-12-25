/** What a selected path points at, and the registry entries that describe it. */
import type { FormDefinition } from '../forms/types';
import { containersOf, type ContainerKind } from './containers';
import { getAt, listKind, type Path } from './dnd/ops';
import { DOCUMENT_PROPS, ITEM_PROPS, propsForItem, type PropertyDef } from './properties';

export type NodeKind = 'document' | 'section' | ContainerKind;
export type NodeInfo = {
  kind: NodeKind;
  node: Record<string, unknown>;
  props: PropertyDef[];
  /** The section that holds the item (or the section itself). Null for the document and its header items. */
  sectionPath: Path | null;
  layout?: string;
};

export function nodeInfo(def: FormDefinition, path: Path): NodeInfo | null {
  const node = getAt(def, path) as Record<string, unknown> | undefined;
  if (!node || typeof node !== 'object') return null;
  if (path.length === 0) {
    return { kind: 'document', node, props: DOCUMENT_PROPS.filter((p) => p.key !== 'schema_version'), sectionPath: null };
  }
  const list = path.slice(0, -1);
  const kind = listKind(def, list);
  if (!kind) return null;
  if (kind === 'section_list' || kind === 'section') {
    const layout = node.layout as string | undefined;
    return { kind: 'section', node, props: propsForItem('section', node as { type?: string }), sectionPath: path, layout };
  }
  // an item: its owner is the section (or the document header)
  const owner = path.slice(0, -2);
  const section = owner.length ? (getAt(def, owner) as Record<string, unknown> | undefined) : undefined;
  const layout = section?.layout as string | undefined;
  let props = propsForItem(kind, node as { type?: string }, layout);
  if (list[list.length - 1] === 'items') props = [...props, ...ITEM_PROPS];
  return { kind, node, props, sectionPath: owner.length ? owner : null, layout };
}

/** The plain label of a node for headings and the outline: label, title, else the key or role. */
export function nodeTitle(node: Record<string, unknown>): string {
  const l = (node.label ?? node.title ?? node.text) as unknown;
  const text = typeof l === 'string' ? l : (l as { en?: string } | undefined)?.en;
  return text && text.trim() !== '' ? text : String(node.key ?? node.role ?? node.type ?? '');
}

/** The element containers of a section, with their items, in the order the canvas draws them. */
export function sectionLists(section: Record<string, unknown>) {
  return containersOf(section.layout as string).map((c) => ({ ...c, items: (Array.isArray(section[c.key]) ? section[c.key] : []) as Record<string, unknown>[] }));
}
