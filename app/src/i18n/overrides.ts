import type { i18n as I18n } from 'i18next';

import { cacheGet, cachePut } from '../offline/cache';
import { setTerms, type TermMap } from './terms';

/** `GET /i18n/{locale}` (API_CONTRACT). `app` holds only overrides; `term` is complete for en. */
export type TranslationPayload = {
  locale: string;
  version: string;
  app: Record<string, string>;
  term: TermMap;
};

export const i18nCacheKey = (locale: string) => `offline:i18n:${locale}`;

/** "a.b.c": "x" -> { a: { b: { c: "x" } } }, the shape of the bundled JSON. */
export function unflatten(flat: Record<string, string>): Record<string, unknown> {
  const out: Record<string, unknown> = {};
  for (const [path, value] of Object.entries(flat)) {
    const parts = path.split('.');
    let node = out;
    parts.forEach((part, i) => {
      if (i === parts.length - 1) {
        node[part] = value;
      } else {
        const next = node[part];
        node = typeof next === 'object' && next !== null ? (next as Record<string, unknown>) : (node[part] = {}) as Record<string, unknown>;
      }
    });
  }
  return out;
}

/** True when `path` ("a.b") is a string leaf in the bundled labels (overrides never replace an object). */
export function isLeafKey(bundled: Record<string, unknown>, path: string): boolean {
  let node: unknown = bundled;
  for (const part of path.split('.')) {
    if (typeof node !== 'object' || node === null || !(part in node)) return false;
    node = (node as Record<string, unknown>)[part];
  }
  return typeof node === 'string';
}

/**
 * Merge the overrides over the bundled labels with i18next's resource-bundle API
 * (`addResourceBundle(lng, ns, resources, deep, overwrite)`). The bundled copy is laid down
 * first so an override that was removed on the server disappears from the app too.
 */
export function applyTranslations(
  instance: I18n,
  bundled: Record<string, unknown>,
  payload: Pick<TranslationPayload, 'locale' | 'app' | 'term'>,
): void {
  // i18next keeps (and deep-merges into) the objects it is given, so drop the old bundle and hand it copies.
  instance.removeResourceBundle(payload.locale, 'translation');
  instance.addResourceBundle(payload.locale, 'translation', structuredClone(bundled), true, true);
  // Only keys that are leaves in the English bundle (the complete one) are applied; a key such as
  // "common" would otherwise replace the whole object.
  const en = (instance.getResourceBundle('en', 'translation') as Record<string, unknown> | undefined) ?? bundled;
  const safe = Object.fromEntries(
    Object.entries(payload.app ?? {}).filter(([k, v]) => typeof v === 'string' && (isLeafKey(bundled, k) || isLeafKey(en, k))),
  );
  if (Object.keys(safe).length > 0) {
    instance.addResourceBundle(payload.locale, 'translation', unflatten(safe), true, true);
  }
  setTerms(payload.locale, payload.term ?? {});
}

export async function readCachedTranslations(locale: string): Promise<TranslationPayload | null> {
  return cacheGet<TranslationPayload>(i18nCacheKey(locale));
}

/**
 * Bring one locale up to date. The cached copy is applied first (offline start); the network is
 * asked only when the version on the server differs from the cached one. Returns true if a
 * fresh copy was applied.
 */
export async function syncLocale(opts: {
  instance: I18n;
  bundled: Record<string, unknown>;
  locale: string;
  serverVersion: string | null;
  fetcher: (locale: string) => Promise<TranslationPayload>;
}): Promise<boolean> {
  const { instance, bundled, locale, serverVersion, fetcher } = opts;
  const cached = await readCachedTranslations(locale);
  if (cached) applyTranslations(instance, bundled, cached);
  if (serverVersion === null || cached?.version === serverVersion) return false;
  try {
    const fresh = await fetcher(locale);
    applyTranslations(instance, bundled, fresh);
    await cachePut(i18nCacheKey(locale), fresh);
    return true;
  } catch {
    return false; // offline or server down: keep what is applied
  }
}
