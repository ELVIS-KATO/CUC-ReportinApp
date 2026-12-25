/**
 * Translations tab model (D43, docs/p5/DESIGN.md 4.1): every label of a draft with its English and
 * Luganda text, and the edit that writes a text back into the definition. Pure: no screen code.
 */
import { labelNeedsTranslation, translatableLabels } from '../forms/validateP5';
import type { FormDefinition } from '../forms/types';
import { clone } from './dnd/ops';
import { labelParts, withLabel } from './labels';

export type LabelEntry = {
  path: string;
  /** What the label is, for the "Where" column: `title`, `label`, `options`, `message` ... */
  kind: string;
  en: string;
  lg: string;
  /** English holds a letter, so a Luganda text is expected. Numbers and "No." need none. */
  needs: boolean;
  /** Needs a Luganda text and has none. */
  missing: boolean;
};

/** "sections[1].fields[0].label" -> ['sections', 1, 'fields', 0, 'label']. */
export function parseLabelPath(path: string): (string | number)[] {
  const out: (string | number)[] = [];
  for (const part of path.split('.')) {
    const m = part.match(/^([^[\]]+)((?:\[\d+\])*)$/);
    if (!m) return [];
    out.push(m[1]);
    for (const idx of m[2].matchAll(/\[(\d+)\]/g)) out.push(Number(idx[1]));
  }
  return out;
}

function kindOf(path: string): string {
  if (/\.options\[\d+\]\.label$/.test(path)) return 'option';
  if (/\.labels\.(min|max)$/.test(path)) return 'rating';
  if (/\.message$/.test(path)) return 'message';
  if (/\.text$/.test(path)) return 'text';
  if (/\.entries\[\d+\]\.label$/.test(path)) return 'sign_off';
  if (/\.title$/.test(path)) return path.startsWith('pages[') ? 'page' : 'title';
  const last = path.split('.').pop() ?? path;
  return last.replace(/\[\d+\]/g, '');
}

/** All labels of the definition in document order. */
export function labelEntries(def: FormDefinition): LabelEntry[] {
  return translatableLabels(def).map(({ path, label }) => {
    const { en, lg } = labelParts(label);
    const needs = labelNeedsTranslation(label);
    return { path, kind: kindOf(path), en, lg, needs, missing: needs && lg.trim() === '' };
  });
}

export function missingCount(entries: readonly LabelEntry[]): number {
  return entries.filter((e) => e.missing).length;
}

/** Entries after the filters of the tab: only the missing ones, and a text search over both languages and the path. */
export function filterEntries(entries: readonly LabelEntry[], opts: { missingOnly: boolean; search: string }): LabelEntry[] {
  const q = opts.search.trim().toLowerCase();
  return entries.filter((e) => {
    if (opts.missingOnly && !e.missing) return false;
    if (q === '') return true;
    return e.en.toLowerCase().includes(q) || e.lg.toLowerCase().includes(q) || e.path.toLowerCase().includes(q);
  });
}

/** Write one language of the label at `path` into a copy of the definition. An empty Luganda text removes `lg` (English shows, D43). */
export function setLabelText(def: FormDefinition, path: string, locale: 'en' | 'lg', text: string): FormDefinition {
  const segs = parseLabelPath(path);
  if (segs.length === 0) return def;
  const next = clone(def);
  let parent: Record<string | number, unknown> = next as unknown as Record<string | number, unknown>;
  for (const seg of segs.slice(0, -1)) {
    const child = parent[seg];
    if (child === null || typeof child !== 'object') return def;
    parent = child as Record<string | number, unknown>;
  }
  const leaf = segs[segs.length - 1];
  parent[leaf] = withLabel(parent[leaf], locale, text);
  return next;
}
