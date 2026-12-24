import { useQuery } from '@tanstack/react-query';
import { createContext, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';

import i18n from '../i18n';
import en from '../i18n/en.json';
import lg from '../i18n/lg.json';
import { syncLocale, type TranslationPayload } from '../i18n/overrides';
import { api } from './api';
import { useAuth } from './auth';
import {
  appNameOf,
  BUNDLED_CONFIG,
  currencyOf,
  dropSignedInConfig,
  loadConfig,
  NEUTRAL_CALENDAR,
  readCachedConfig,
  type AppConfig,
  type Currency,
} from './config';
import { formatMoney } from './money';

const BUNDLED_LABELS: Record<string, Record<string, unknown>> = { en, lg };

type ConfigState = {
  config: AppConfig;
  /** Organisation app name; the bundled label until a config copy is available. */
  appName: string;
  currency: Currency;
  calendar: { timezone: string; week_start: string; fiscal_year_start_month: number };
  /** Money in the organisation's currency, e.g. `money(1500)`. */
  money: (value: number | null | undefined, style?: 'code' | 'symbol') => string;
};

const ConfigContext = createContext<ConfigState | null>(null);

/** Config (`GET /config`) and translations (`GET /i18n/{locale}`), cached on the device for offline start. */
export function ConfigProvider({ children }: { children: ReactNode }) {
  const { user, loading } = useAuth();
  const { t, i18n: i18nInstance } = useTranslation();
  const signedInId = user?.id ?? null;
  const [cached, setCached] = useState<AppConfig | null>(null);

  // Re-read when the user changes, so a previous user's copy never outlives sign-out.
  useEffect(() => {
    let live = true;
    void readCachedConfig().then((c) => live && setCached(c));
    return () => {
      live = false;
    };
  }, [signedInId]);

  // Refetched after sign-in (the key changes), so the signed-in block arrives with the user.
  const query = useQuery({
    queryKey: ['config', signedInId],
    queryFn: async () => {
      if (signedInId === null) await dropSignedInConfig();
      return loadConfig(() => api<AppConfig>('config'), { keepSignedIn: signedInId !== null });
    },
    staleTime: 5 * 60_000,
    enabled: !loading, // cold start: wait for the session, so the first fetch is for the right user
  });

  const config = useMemo(() => {
    const base = query.data ?? cached ?? BUNDLED_CONFIG;
    if (signedInId !== null || !base.signed_in) return base;
    const { signed_in: _dropped, ...rest } = base; // signed out: never show the signed-in block
    void _dropped;
    return rest as AppConfig;
  }, [query.data, cached, signedInId]);
  const version = config.translations_version;
  const language = i18nInstance.language;

  // English carries the complete terminology; the active language adds its own overrides.
  useEffect(() => {
    const locales = language === 'en' ? ['en'] : ['en', language];
    let cancelled = false;
    void (async () => {
      for (const locale of locales) {
        if (cancelled) return;
        await syncLocale({
          instance: i18n,
          bundled: BUNDLED_LABELS[locale] ?? {},
          locale,
          serverVersion: version,
          fetcher: (l) => api<TranslationPayload>(`i18n/${l}`),
        });
      }
      // Re-render every useTranslation consumer with the merged labels.
      if (!cancelled) await i18n.changeLanguage(i18n.language);
    })();
    return () => {
      cancelled = true;
    };
  }, [language, version]);

  const value = useMemo<ConfigState>(() => {
    const currency = currencyOf(config);
    return {
      config,
      appName: appNameOf(config, t('common.app_name')),
      currency,
      calendar: config.signed_in?.calendar ?? NEUTRAL_CALENDAR,
      money: (v, style) => formatMoney(v, currency, { style }),
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps -- t changes with the language
  }, [config, t, language]);

  return <ConfigContext.Provider value={value}>{children}</ConfigContext.Provider>;
}

export function useConfig(): ConfigState {
  const ctx = useContext(ConfigContext);
  if (!ctx) throw new Error('useConfig must be used inside ConfigProvider');
  return ctx;
}
