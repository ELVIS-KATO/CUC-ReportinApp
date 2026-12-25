/** Label values are a plain string or `{en, lg}` (docs/form-definition-v2.md 2); the builder always writes `{en, lg?}`. */
import type { Label } from '../forms/types';

export type LabelParts = { en: string; lg: string };

export function labelParts(v: unknown): LabelParts {
  if (typeof v === 'string') return { en: v, lg: '' };
  const o = (v ?? {}) as { en?: unknown; lg?: unknown };
  return { en: typeof o.en === 'string' ? o.en : '', lg: typeof o.lg === 'string' ? o.lg : '' };
}

/** Set one language of a label. An empty Luganda text is dropped (English shows instead, D43). */
export function withLabel(v: unknown, locale: 'en' | 'lg', text: string): Label {
  const cur = labelParts(v);
  const next = { ...cur, [locale]: text };
  return next.lg.trim() === '' ? { en: next.en } : { en: next.en, lg: next.lg };
}

/** "calc" -> "Calc", "page_break_before" -> "Page break before" (the fallback when no translation exists). */
export function humanize(key: string): string {
  const s = key.replace(/^_+/, '').replace(/_/g, ' ').trim();
  return s.charAt(0).toUpperCase() + s.slice(1);
}
