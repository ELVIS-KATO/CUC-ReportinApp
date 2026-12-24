import { createInstance } from 'i18next';
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join } from 'node:path';
import { beforeEach, describe, expect, it } from 'vitest';

import { BUNDLED_CONFIG, CONFIG_CACHE_KEY, currencyOf, loadConfig, NEUTRAL_CURRENCY, type AppConfig } from '../src/lib/config';
import { applyTranslations, i18nCacheKey, syncLocale, unflatten, type TranslationPayload } from '../src/i18n/overrides';
import { resetTerms, setTerms, termFor } from '../src/i18n/terms';
import { formatMoney, toMillions } from '../src/lib/money';
import { cacheGet, cachePut } from '../src/offline/cache';

beforeEach(() => {
  const mem = new Map<string, string>();
  (globalThis as { localStorage?: Storage }).localStorage = {
    getItem: (k: string) => mem.get(k) ?? null,
    setItem: (k: string, v: string) => void mem.set(k, v),
    removeItem: (k: string) => void mem.delete(k),
    clear: () => mem.clear(),
    key: () => null,
    length: 0,
  } as Storage;
  resetTerms();
});

const config = (over: Partial<AppConfig> = {}): AppConfig => ({
  organisation: { name: 'Org', short_name: 'O', app_name: 'Org Reports', logo_url: null },
  languages: { enabled: ['en', 'lg'], default: 'en' },
  translations_version: 'v1',
  ...over,
});

describe('config', () => {
  it('caches the last good copy and serves it when the network fails', async () => {
    const fresh = config({ signed_in: { currency: { code: 'XYZ', symbol: 'x', decimals: 2 }, calendar: { timezone: 'UTC', week_start: 'monday', fiscal_year_start_month: 7 } } });
    expect(await loadConfig(async () => fresh)).toEqual(fresh);
    const offline = await loadConfig(async () => {
      throw new Error('offline');
    });
    expect(offline).toEqual(fresh);
    expect(await cacheGet(CONFIG_CACHE_KEY)).toEqual(fresh);
  });

  it('throws with neither network nor cache so the bundled fallback is used', async () => {
    await expect(loadConfig(async () => Promise.reject(new Error('offline')))).rejects.toThrow('offline');
    expect(BUNDLED_CONFIG.translations_version).toBeNull();
    expect(currencyOf(BUNDLED_CONFIG)).toEqual(NEUTRAL_CURRENCY);
  });

  it('keeps the cached signed_in block only when asked', async () => {
    const signed = config({ signed_in: { currency: { code: 'AAA', symbol: 'a', decimals: 0 }, calendar: { timezone: 'UTC', week_start: 'sunday', fiscal_year_start_month: 1 } } });
    await cachePut(CONFIG_CACHE_KEY, signed);
    expect((await loadConfig(async () => config())).signed_in).toBeUndefined();
    await cachePut(CONFIG_CACHE_KEY, signed);
    expect((await loadConfig(async () => config(), { keepSignedIn: true })).signed_in?.currency.code).toBe('AAA');
  });
});

describe('translations', () => {
  const bundledEn = { common: { save: 'Save', app_name: 'Bundled' }, only_en: 'English only' };
  const bundledLg = { common: { save: 'Wola' } };

  const make = () => {
    const i = createInstance();
    void i.init({ resources: { en: { translation: bundledEn }, lg: { translation: bundledLg } }, lng: 'lg', fallbackLng: 'en' });
    return i;
  };

  it('unflattens dotted keys', () => {
    expect(unflatten({ 'a.b.c': '1', 'a.d': '2' })).toEqual({ a: { b: { c: '1' }, d: '2' } });
  });

  it('merges overrides over the bundle and falls back to English for missing Luganda', () => {
    const i = make();
    applyTranslations(i, bundledLg, { locale: 'lg', app: { 'common.save': 'Tereka' }, term: {} });
    expect(i.t('common.save')).toBe('Tereka');
    expect(i.t('only_en')).toBe('English only');
  });

  it('ignores an override key that would replace an object, and keeps its leaves', () => {
    const i = make();
    applyTranslations(i, bundledLg, { locale: 'lg', app: { common: 'oops', 'common.save': 'Tereka', 'nope.key': 'x' }, term: {} });
    expect(i.t('common.save')).toBe('Tereka');
    expect(i.t('common.app_name')).toBe('Bundled');
    expect(i.exists('nope.key')).toBe(false);
  });

  it('drops an override that was removed on the server', () => {
    const i = make();
    applyTranslations(i, bundledLg, { locale: 'lg', app: { 'common.save': 'Tereka' }, term: {} });
    applyTranslations(i, bundledLg, { locale: 'lg', app: {}, term: {} });
    expect(i.t('common.save')).toBe('Wola');
  });

  it('applies the cached copy offline, fetches only when the version changes, then persists', async () => {
    const i = make();
    const calls: string[] = [];
    const payload = (version: string, save: string): TranslationPayload => ({ locale: 'lg', version, app: { 'common.save': save }, term: {} });
    const fetcher = async (l: string) => {
      calls.push(l);
      return payload('v2', 'Tereka 2');
    };
    await cachePut(i18nCacheKey('lg'), payload('v1', 'Tereka 1'));

    // offline: server version unknown -> cached copy is applied, no network
    expect(await syncLocale({ instance: i, bundled: bundledLg, locale: 'lg', serverVersion: null, fetcher })).toBe(false);
    expect(i.t('common.save')).toBe('Tereka 1');
    expect(calls).toEqual([]);

    // same version: no fetch
    await syncLocale({ instance: i, bundled: bundledLg, locale: 'lg', serverVersion: 'v1', fetcher });
    expect(calls).toEqual([]);

    // version changed: fetch, apply, persist
    expect(await syncLocale({ instance: i, bundled: bundledLg, locale: 'lg', serverVersion: 'v2', fetcher })).toBe(true);
    expect(i.t('common.save')).toBe('Tereka 2');
    expect((await cacheGet<TranslationPayload>(i18nCacheKey('lg')))?.version).toBe('v2');
  });

  it('keeps the applied copy when the fetch fails', async () => {
    const i = make();
    const ok = await syncLocale({
      instance: i, bundled: bundledLg, locale: 'lg', serverVersion: 'v9',
      fetcher: async () => Promise.reject(new Error('down')),
    });
    expect(ok).toBe(false);
    expect(i.t('common.save')).toBe('Wola');
  });
});

describe('terms', () => {
  it('uses the bundled defaults, then the server terms with singular and plural', () => {
    expect(termFor('en', 'level.district', 1)).toBe('District');
    expect(termFor('en', 'level.district', 3)).toBe('Districts');
    setTerms('en', { 'level.district.one': 'Pastorate', 'level.district.other': 'Pastorates', 'role.president': 'Head' });
    expect(termFor('en', 'level.district', 1)).toBe('Pastorate');
    expect(termFor('en', 'level.district', 0)).toBe('Pastorates');
    expect(termFor('en', 'level.district')).toBe('Pastorate');
    expect(termFor('en', 'role.president')).toBe('Head');
  });

  it('falls back from a partial locale to English', () => {
    setTerms('en', { 'level.zone.one': 'Region', 'level.zone.other': 'Regions' });
    setTerms('lg', { 'level.zone.one': 'Ekitundu' });
    expect(termFor('lg', 'level.zone', 1)).toBe('Ekitundu');
    expect(termFor('lg', 'level.zone', 2)).toBe('Regions');
    expect(termFor('lg', 'level.church', 1)).toBe('Church');
  });

  it('uses a readable name or the given fallback for unknown roles and departments', () => {
    expect(termFor('en', 'role.some_new_role')).toBe('Some new role');
    expect(termFor('en', 'department.youth', undefined, 'Youth Ministries')).toBe('Youth Ministries');
    setTerms('lg', { 'department.youth': 'Abavubuka' });
    expect(termFor('lg', 'department.youth', undefined, 'Youth Ministries')).toBe('Abavubuka');
  });
});

describe('money', () => {
  it('formats with the configured decimals, code or symbol', () => {
    expect(formatMoney(1234567, { code: 'AAA', symbol: 'a', decimals: 0 })).toBe('AAA 1,234,567');
    expect(formatMoney(1234.5, { code: 'BBB', symbol: 'b$', decimals: 2 })).toBe('BBB 1,234.50');
    expect(formatMoney(1234.5, { code: 'BBB', symbol: 'b$', decimals: 2 }, { style: 'symbol' })).toBe('b$ 1,234.50');
    expect(formatMoney(null, NEUTRAL_CURRENCY)).toBe('—');
    expect(formatMoney(5000, NEUTRAL_CURRENCY)).toBe('5,000');
  });

  it('scales to millions with one decimal', () => {
    expect(toMillions(2_540_000)).toBe(2.5);
  });
});

/**
 * D80: no organisation wording hard-coded in the app. The bundled `common.app_name` label is the one
 * allowed offline first-run fallback (kept in en.json and lg.json); build-time brand values live in
 * brand.json, outside src/.
 */
describe('no organisation literals in app/src', () => {
  const root = join(__dirname, '..', 'src');
  const files: string[] = [];
  const walk = (dir: string) => {
    for (const name of readdirSync(dir)) {
      const full = join(dir, name);
      if (statSync(full).isDirectory()) walk(full);
      else if (/\.(ts|tsx|json)$/.test(name)) files.push(full);
    }
  };
  walk(root);

  const FORBIDDEN: (string | RegExp)[] = ['UGX', 'CUC Reporting', 'Africa/Kampala', 'Central Uganda', 'Kampala Central', 'Kampala', /\bCUC\b/];

  it('finds none', () => {
    const hits: string[] = [];
    for (const file of files) {
      readFileSync(file, 'utf8').split(/\r?\n/).forEach((line, i) => {
        if (/i18n[\\/](en|lg)\.json$/.test(file) && line.includes('"app_name"')) return; // bundled fallback
        for (const word of FORBIDDEN) if (typeof word === 'string' ? line.includes(word) : word.test(line)) hits.push(`${file}:${i + 1} ${word}`);
      });
    }
    expect(hits).toEqual([]);
  });
});

describe('currency labels', () => {
  it('drops the brackets while no currency is set', async () => {
    const { currencyKey } = await import('../src/lib/config');
    expect(currencyKey('dashboard.tithe_zone_title', '')).toBe('dashboard.tithe_zone_title_nocur');
    expect(currencyKey('dashboard.tithe_zone_title', 'AAA')).toBe('dashboard.tithe_zone_title');
  });
});
