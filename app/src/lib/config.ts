import { cacheGet, cachePut } from '../offline/cache';

/**
 * Public and signed-in configuration of the organisation (`GET /config`, API_CONTRACT).
 * Pure module (no React, no react-native) so it is unit-tested in node.
 */
export type Currency = { code: string; symbol: string; decimals: number };

export type AppConfig = {
  organisation: { name: string; short_name: string; app_name: string; logo_url: string | null };
  languages: { enabled: string[]; default: string };
  translations_version: string | null;
  signed_in?: {
    currency: Currency;
    /** Note and coin values per currency code, highest first (settings money.denominations, L5). */
    denominations?: Record<string, number[]>;
    calendar: { timezone: string; week_start: string; fiscal_year_start_month: number };
  };
};

export const CONFIG_CACHE_KEY = 'offline:config';

/**
 * First-run fallback, used until a copy has been fetched or cached. Neutral: no organisation
 * wording. The app name falls back to the bundled `common.app_name` label (see `appNameOf`).
 */
export const BUNDLED_CONFIG: AppConfig = {
  organisation: { name: '', short_name: '', app_name: '', logo_url: null },
  languages: { enabled: ['en', 'lg'], default: 'en' },
  translations_version: null,
};

/** Used before sign-in and offline-first-run: shows plain numbers, no currency code. */
export const NEUTRAL_CURRENCY: Currency = { code: '', symbol: '', decimals: 0 };

export const NEUTRAL_CALENDAR = { timezone: 'UTC', week_start: 'sunday', fiscal_year_start_month: 1 };

type Fetcher = () => Promise<AppConfig>;

/**
 * Fetch the config and keep the last good copy on the device. When the network fails the cached
 * copy is returned; with neither, the error is rethrown so callers fall back to BUNDLED_CONFIG.
 * A signed-out answer keeps the last cached `signed_in` block only if `keepSignedIn` is set.
 */
export async function loadConfig(fetcher: Fetcher, options: { keepSignedIn?: boolean } = {}): Promise<AppConfig> {
  try {
    const fresh = await fetcher();
    const cached = await cacheGet<AppConfig>(CONFIG_CACHE_KEY);
    const merged: AppConfig = {
      ...fresh,
      ...(!fresh.signed_in && options.keepSignedIn && cached?.signed_in ? { signed_in: cached.signed_in } : {}),
    };
    await cachePut(CONFIG_CACHE_KEY, merged);
    return merged;
  } catch (error) {
    const cached = await cacheGet<AppConfig>(CONFIG_CACHE_KEY);
    if (cached) return cached;
    throw error;
  }
}

export function readCachedConfig(): Promise<AppConfig | null> {
  return cacheGet<AppConfig>(CONFIG_CACHE_KEY);
}

/** Remove the signed-in block (on sign-out) so one person's settings never linger for the next. */
export async function dropSignedInConfig(): Promise<void> {
  const cached = await cacheGet<AppConfig>(CONFIG_CACHE_KEY);
  if (cached?.signed_in) {
    const { signed_in: _dropped, ...rest } = cached;
    void _dropped;
    await cachePut(CONFIG_CACHE_KEY, rest);
  }
}

export function appNameOf(config: AppConfig, bundledName: string): string {
  return config.organisation.app_name || bundledName;
}

export function currencyOf(config: AppConfig): Currency {
  return config.signed_in?.currency ?? NEUTRAL_CURRENCY;
}

/** A label that carries the currency in brackets; `<key>_nocur` is used while no currency is set (first run). */
export function currencyKey(key: string, code: string): string {
  return code ? key : `${key}_nocur`;
}
