/**
 * Terminology (D43): names of levels, roles and departments, editable by the IT admin per language.
 * Keys follow the API: `level.zone.one|other`, `level.station.*`, `level.district.*`, `level.church.*`,
 * `role.<role_name>`, `department.<department_key>`. English is complete; other locales are partial
 * and fall back to English, then to the bundled defaults, then to a readable form of the key.
 * Pure module: unit-tested in node.
 */
export type TermMap = Record<string, string>;

/** Bundled English defaults, the offline first-run fallback. */
export const BUNDLED_TERMS: TermMap = {
  'level.zone.one': 'Zone',
  'level.zone.other': 'Zones',
  'level.station.one': 'Station',
  'level.station.other': 'Stations',
  'level.district.one': 'District',
  'level.district.other': 'Districts',
  'level.church.one': 'Church',
  'level.church.other': 'Churches',
  'role.it_admin': 'IT Administrator',
  'role.president': 'President',
  'role.executive_secretary': 'Executive Secretary',
  'role.executive_treasurer': 'Executive Treasurer',
  'role.officer_assistant': 'Officer Assistant',
  'role.departmental_director': 'Departmental Director',
  'role.zone_leader': 'Zone Leader',
  'role.district_pastor': 'District Pastor',
  'role.associate_pastor': 'Associate Pastor',
  'role.system_owner': 'System Owner',
  'role.church_treasurer': 'Church Treasurer',
  'role.delegated_user': 'Delegated User',
};

let current: Record<string, TermMap> = {};
const listeners = new Set<() => void>();
let revision = 0;

export function setTerms(locale: string, terms: TermMap): void {
  current = { ...current, [locale]: { ...terms } };
  revision += 1;
  listeners.forEach((l) => l());
}

export function resetTerms(): void {
  current = {};
  revision += 1;
  listeners.forEach((l) => l());
}

export function subscribeTerms(listener: () => void): () => void {
  listeners.add(listener);
  return () => listeners.delete(listener);
}

export function termsRevision(): number {
  return revision;
}

/** Keys of the terms with a prefix (`church_type.`), from the English terms and the bundled defaults, in order. */
export function termKeys(prefix: string): string[] {
  const keys = new Set<string>([...Object.keys(BUNDLED_TERMS), ...Object.keys(current.en ?? {})]);
  return [...keys].filter((k) => k.startsWith(prefix));
}

const plural = new Intl.PluralRules('en');

/** Humanise an unknown key: "role.church_treasurer" -> "Church treasurer". */
function readable(key: string): string {
  const last = key.split('.').filter((p) => p !== 'one' && p !== 'other').pop() ?? key;
  const text = last.replace(/_/g, ' ');
  return text.charAt(0).toUpperCase() + text.slice(1);
}

function lookup(key: string, locale: string): string | undefined {
  return current[locale]?.[key] ?? current.en?.[key] ?? BUNDLED_TERMS[key];
}

/**
 * Name for a term key. For level terms pass the base (`level.district`) and an optional count:
 * 1 gives the singular, anything else the plural. Role and department keys have one form.
 * `fallback` is used when no term exists at all (for example a department created before it was named).
 */
export function termFor(locale: string, key: string, count?: number, fallback?: string): string {
  const isLevel = key.startsWith('level.') && !/\.(one|other)$/.test(key);
  if (isLevel) {
    const form = count === undefined ? 'one' : plural.select(count);
    const name = lookup(`${key}.${form === 'one' ? 'one' : 'other'}`, locale) ?? lookup(`${key}.one`, locale);
    return name ?? fallback ?? readable(key);
  }
  return lookup(key, locale) ?? fallback ?? readable(key);
}
