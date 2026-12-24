import { useCallback, useMemo, useSyncExternalStore } from 'react';
import { useTranslation } from 'react-i18next';

import { subscribeTerms, termFor, termsRevision } from './terms';

/** Role, level and department names from the organisation's terminology, in the active language. */
export function useTerms() {
  const { i18n } = useTranslation();
  const revision = useSyncExternalStore(subscribeTerms, termsRevision, termsRevision);
  const locale = i18n.language;

  /** `term('level.district', count)`: singular for 1, plural otherwise; no count gives the singular. */
  // eslint-disable-next-line react-hooks/exhaustive-deps -- revision re-creates the function when terms change
  const term = useCallback((key: string, count?: number, fallback?: string) => termFor(locale, key, count, fallback), [locale, revision]);

  return useMemo(
    () => ({
      term,
      level: (level: 'zone' | 'station' | 'district' | 'church', count?: number) => term(`level.${level}`, count),
      role: (role: string) => term(`role.${role}`),
      department: (key: string, fallbackName?: string) => term(`department.${key}`, undefined, fallbackName),
      /** Church or district type name from the terms (`church_type.<key>`), English or the active language. */
      typeName: (level: 'church' | 'district', key: string, fallbackName?: string) => term(`${level}_type.${key}`, undefined, fallbackName),
    }),
    [term],
  );
}
