/** Property edits on a node of the definition, by path. Pure: returns a new definition. */
import type { FormDefinition } from '../forms/types';
import { clone, getAt, type Path } from './dnd/ops';

/** True when a value counts as "not set" in a definition: the key is removed instead of written. */
export function isUnset(v: unknown): boolean {
  if (v === undefined || v === null || v === '') return true;
  if (Array.isArray(v) && v.length === 0) return true;
  if (typeof v === 'object' && !Array.isArray(v) && Object.keys(v as object).length === 0) return true;
  return false;
}

/** Set `key` on the node at `path` (the document is `[]`). An unset value removes the key. */
export function setProp(def: FormDefinition, path: Path, key: string, value: unknown): FormDefinition {
  const next = clone(def);
  const node = getAt(next, path) as Record<string, unknown> | undefined;
  if (!node || typeof node !== 'object') return def;
  if (isUnset(value) && !(typeof value === 'boolean')) delete node[key];
  else node[key] = value;
  return next;
}

/** Replace the whole node at a path (used when a list item is edited as one object). */
export function setNode(def: FormDefinition, path: Path, value: unknown): FormDefinition {
  if (path.length === 0) return value as FormDefinition;
  const next = clone(def);
  const parent = getAt(next, path.slice(0, -1)) as Record<string | number, unknown> | undefined;
  if (!parent) return def;
  parent[path[path.length - 1]] = value;
  return next;
}
