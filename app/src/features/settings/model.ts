/**
 * Pure logic of the IT admin settings and translations screens (API_CONTRACT "Phase 2A").
 * No React, no react-native: unit-tested in node.
 */

// ---------------------------------------------------------------- settings registry

export type SettingType =
  | 'string' | 'text' | 'email' | 'url' | 'timezone' | 'enum' | 'integer' | 'list'
  | 'currencies' | 'fund_columns' | 'figures' | 'form_keys' | 'read_only';

export type SettingItem = {
  key: string;
  type: SettingType | string;
  value: unknown;
  default?: unknown;
  public?: boolean;
  applies?: 'now' | 'next_period' | string;
  pending?: { value: unknown; applies_from: string } | null;
  options?: unknown;
};

export type SettingGroup = { key: string; items: SettingItem[] };

/** Which control renders an item. Unknown types fall back to a read-only display. */
export type Control =
  | 'text' | 'multiline' | 'email' | 'url' | 'timezone' | 'select' | 'number'
  | 'multi' | 'denominations' | 'fund_columns' | 'figures' | 'forms' | 'readonly';

export function controlFor(item: Pick<SettingItem, 'type'>): Control {
  switch (item.type) {
    case 'string': return 'text';
    case 'text': return 'multiline';
    case 'email': return 'email';
    case 'url': return 'url';
    case 'timezone': return 'timezone';
    case 'enum': return 'select';
    case 'integer': return 'number';
    case 'list': return 'multi';
    case 'currencies': return 'denominations';
    case 'fund_columns': return 'fund_columns';
    case 'figures': return 'figures';
    case 'form_keys': return 'forms';
    default: return 'readonly';
  }
}

export type Choice = { value: string; label?: string };

/** `options: {forms: [{form_key, form_name}]}` of `exports.assembled_forms` as select choices. */
export function formOptionChoices(options: unknown): { value: string; label: string }[] {
  const forms = (options as { forms?: unknown } | null | undefined)?.forms;
  if (!Array.isArray(forms)) return [];
  return forms
    .filter((f): f is FigureForm => !!f && typeof f === 'object' && typeof (f as FigureForm).form_key === 'string')
    .map((f) => ({ value: f.form_key, label: `${f.form_name ?? f.form_key} (${f.form_key})` }));
}

/** `options` may be a list of strings or of `{value, label?}`; anything else is no choices. */
export function choicesOf(options: unknown): Choice[] {
  if (!Array.isArray(options)) return [];
  const out: Choice[] = [];
  for (const o of options) {
    if (typeof o === 'string' || typeof o === 'number') out.push({ value: String(o) });
    else if (o && typeof o === 'object' && 'value' in o) {
      const rec = o as { value: unknown; label?: unknown };
      out.push({ value: String(rec.value), label: typeof rec.label === 'string' ? rec.label : undefined });
    }
  }
  return out;
}

export function sameValue(a: unknown, b: unknown): boolean {
  return JSON.stringify(canonical(a)) === JSON.stringify(canonical(b));
}

function canonical(v: unknown): unknown {
  if (Array.isArray(v)) return v.map(canonical);
  if (v && typeof v === 'object') {
    return Object.fromEntries(Object.entries(v as Record<string, unknown>).sort(([a], [b]) => (a < b ? -1 : 1)).map(([k, x]) => [k, canonical(x)]));
  }
  return v;
}

/** What the editor starts from: a saved pending change when there is one, else the value in force. */
export function baselineOf(item: SettingItem): unknown {
  return item.pending ? item.pending.value : item.value;
}

/** Items that can be edited (read-only ones, such as the logo URL and fund columns, never travel in a PUT). */
export function editableItems(group: SettingGroup): SettingItem[] {
  return group.items.filter((i) => {
    const c = controlFor(i);
    return c !== 'readonly' && c !== 'fund_columns';
  });
}

/** `values` of one section's PUT: only keys whose draft differs from where the editor started. */
export function buildValuesPayload(group: SettingGroup, drafts: Record<string, unknown>): Record<string, unknown> {
  const values: Record<string, unknown> = {};
  for (const item of editableItems(group)) {
    if (!(item.key in drafts)) continue;
    if (!sameValue(drafts[item.key], baselineOf(item))) values[item.key] = drafts[item.key];
  }
  return values;
}

export type MappedErrors = { byKey: Record<string, string>; other: string[] };

/**
 * `ApiError.fields` is `{ "values.<key>": [messages] }` (details[].field). Maps it to one message
 * per settings key; anything not under `prefix` is returned in `other`.
 */
export function mapFieldErrors(fields: Record<string, string[]> | undefined, prefix = 'values.'): MappedErrors {
  const out: MappedErrors = { byKey: {}, other: [] };
  for (const [field, messages] of Object.entries(fields ?? {})) {
    const text = messages.join(' ');
    if (field.startsWith(prefix)) out.byKey[field.slice(prefix.length)] = text;
    else out.other.push(text);
  }
  return out;
}

// ---------------------------------------------------------------- denominations

/** Sorted highest first, no repeats, only positive numbers (what the API stores). */
export function normaliseDenominations(values: number[]): number[] {
  return [...new Set(values.filter((v) => Number.isFinite(v) && v > 0))].sort((a, b) => b - a);
}

export function parseDenomination(raw: string): number | null {
  const text = raw.replace(/[,\s]/g, '');
  if (!/^\d+(\.\d+)?$/.test(text)) return null;
  const n = Number(text);
  return n > 0 ? n : null;
}

// ---------------------------------------------------------------- letterhead preview

/** Fills the `{short_name}` and `{name}` tokens the PDF fills (org.reference_prefix, pdf.* texts). */
export function fillTokens(text: string, org: { name: string; short_name: string }): string {
  return text.replaceAll('{short_name}', org.short_name).replaceAll('{name}', org.name);
}

/** The reference prefix as the server derives it: tokens filled, upper-cased, only A-Z 0-9 and - kept. */
export function referencePrefix(raw: string, org: { name: string; short_name: string }, slugFallback: string): string {
  const base = raw.trim() === '' ? slugFallback : fillTokens(raw, org);
  return base.toUpperCase().replace(/[^A-Z0-9-]/g, '');
}

// ---------------------------------------------------------------- dashboard figures

export type FigureKind = 'number' | 'money' | 'report';
export type FigureSource = { form_key: string; field_key?: string; row_key?: string };
type LabelObj = { en?: string; lg?: string } | string | null | undefined;
/** One eligible field of a figure (`kind`: `scalar` reads no row, `total` reads the table's totals row, L55). */
export type FigureField = { form_key: string; form_name: string; field_key: string; label?: LabelObj; section_label?: LabelObj; kind?: 'scalar' | 'total' | string };
export type FigureForm = { form_key: string; form_name: string };
/** `options` entry of `dashboard.figures` (API_CONTRACT, L55): the server says what PUT accepts. */
export type FigureOption = { figure: string; kind: FigureKind | string; fields?: FigureField[]; forms?: FigureForm[] };

export function figureOptions(options: unknown): FigureOption[] {
  if (!Array.isArray(options)) return [];
  return options.filter((o): o is FigureOption => !!o && typeof o === 'object' && typeof (o as FigureOption).figure === 'string');
}

/** The forms a figure can use: those with an eligible field (number, money) or listed as eligible (report). */
export function figureForms(option: FigureOption): FigureForm[] {
  const seen = new Map<string, FigureForm>();
  for (const f of option.fields ?? []) if (!seen.has(f.form_key)) seen.set(f.form_key, { form_key: f.form_key, form_name: f.form_name });
  for (const f of option.forms ?? []) if (!seen.has(f.form_key)) seen.set(f.form_key, f);
  return [...seen.values()];
}

/** The eligible fields of one form for a figure, in the server's order. */
export function figureFieldsOf(option: FigureOption, formKey: string): FigureField[] {
  return (option.fields ?? []).filter((f) => f.form_key === formKey);
}

/** "Section · Field label", localised by `pick`; falls back to the field key. */
export function figureFieldText(f: FigureField, pick: (l: LabelObj) => string): string {
  const field = pick(f.label);
  const section = pick(f.section_label);
  const text = [section, field].filter(Boolean).join(' · ');
  return text ? `${text} (${f.field_key})` : f.field_key;
}

/** A figure changed to another form drops the field that belonged to the old one. */
export function pickFigureForm(source: FigureSource | undefined, form_key: string): FigureSource {
  if (!form_key) return { form_key: '' };
  if (source?.form_key === form_key) return source;
  return { form_key };
}

/** Figures with no form chosen are removed from the payload ("no data" on the server). */
export function cleanFigures(figures: Record<string, FigureSource>): Record<string, FigureSource> {
  const out: Record<string, FigureSource> = {};
  for (const [name, src] of Object.entries(figures)) {
    if (!src?.form_key) continue;
    const clean: FigureSource = { form_key: src.form_key };
    if (src.field_key) clean.field_key = src.field_key;
    if (src.row_key) clean.row_key = src.row_key;
    out[name] = clean;
  }
  return out;
}

// ---------------------------------------------------------------- translations

export type Locale = string;
export type LocaleTexts = Partial<Record<Locale, string | null>>;

/** One row of `GET /admin/translations`. */
export type TranslationRow = {
  key: string;
  default: LocaleTexts | null;
  override: LocaleTexts | null;
  missing: boolean | null;
  updated_at?: string | null;
  updated_by?: { id: number; name: string } | null;
};

export type Namespace = 'app' | 'term' | 'form';

export function flatten(node: unknown, prefix = ''): Record<string, string> {
  const out: Record<string, string> = {};
  if (node && typeof node === 'object') {
    for (const [k, v] of Object.entries(node as Record<string, unknown>)) {
      const path = prefix ? `${prefix}.${k}` : k;
      if (typeof v === 'string') out[path] = v;
      else Object.assign(out, flatten(v, path));
    }
  }
  return out;
}

/** L13: Luganda is missing when there is no override and the bundled text is absent or just the English copy. */
export function isMissingLuganda(enDefault: string | undefined, lgDefault: string | undefined, lgOverride: string | null | undefined): boolean {
  if (lgOverride) return false;
  return !lgDefault || lgDefault.trim() === '' || lgDefault === enDefault;
}

/**
 * The app namespace list: bundled English keys with the bundled Luganda, server overrides laid on top.
 * Keys that exist only as an override (a label that was removed from the bundle) are kept at the end.
 */
export function buildAppRows(
  bundledEn: Record<string, unknown>,
  bundledLg: Record<string, unknown>,
  overrides: TranslationRow[],
): TranslationRow[] {
  const en = flatten(bundledEn);
  const lg = flatten(bundledLg);
  const byKey = new Map(overrides.map((o) => [o.key, o]));
  const rows: TranslationRow[] = Object.keys(en).map((key) => {
    const o = byKey.get(key);
    byKey.delete(key);
    return {
      key,
      default: { en: en[key], lg: lg[key] ?? null },
      override: { en: o?.override?.en ?? null, lg: o?.override?.lg ?? null },
      missing: isMissingLuganda(en[key], lg[key], o?.override?.lg),
      updated_at: o?.updated_at ?? null,
      updated_by: o?.updated_by ?? null,
    };
  });
  for (const o of byKey.values()) {
    rows.push({ ...o, default: { en: null, lg: null }, missing: isMissingLuganda(undefined, undefined, o.override?.lg) });
  }
  return rows;
}

export function filterRows(rows: TranslationRow[], opts: { search: string; missingOnly: boolean }): TranslationRow[] {
  const q = opts.search.trim().toLowerCase();
  return rows.filter((r) => {
    if (opts.missingOnly && !r.missing) return false;
    if (!q) return true;
    const hay = [r.key, ...Object.values(r.default ?? {}), ...Object.values(r.override ?? {})]
      .filter((x): x is string => typeof x === 'string')
      .join('\n')
      .toLowerCase();
    return hay.includes(q);
  });
}

/** What the box shows before any edit. Luganda that is only a copy of the English stays empty (never prefilled). */
export function initialText(row: TranslationRow, locale: Locale): string {
  const override = row.override?.[locale];
  if (override) return override;
  if (locale !== 'en' && row.missing) return '';
  return row.default?.[locale] ?? '';
}

export type DraftMap = Record<string, string>;
export const draftId = (locale: Locale, key: string) => `${locale}\u0000${key}`;

export type Batch = {
  namespace: Namespace;
  form_key?: string;
  locale: Locale;
  entries: { key: string; value: string | null }[];
};

export const MAX_ENTRIES = 500;

/**
 * Drafts to PUT batches: one per locale, at most 500 entries each. An entry is sent when its draft
 * differs from what the box started with; an empty draft clears the override (and is skipped when
 * there is no override to clear).
 */
export function buildBatches(
  namespace: Namespace,
  formKey: string | undefined,
  rows: TranslationRow[],
  drafts: DraftMap,
  locales: Locale[],
): Batch[] {
  const batches: Batch[] = [];
  for (const locale of locales) {
    const entries: Batch['entries'] = [];
    for (const row of rows) {
      const id = draftId(locale, row.key);
      if (!(id in drafts)) continue;
      if (namespace === 'term' && isLockedTerm(row.key, locale)) continue;
      const draft = drafts[id];
      if (draft === initialText(row, locale)) continue;
      if (draft.trim() === '') {
        if (row.override?.[locale]) entries.push({ key: row.key, value: '' });
      } else {
        entries.push({ key: row.key, value: draft });
      }
    }
    for (let i = 0; i < entries.length; i += MAX_ENTRIES) {
      batches.push({ namespace, ...(formKey ? { form_key: formKey } : {}), locale, entries: entries.slice(i, i + MAX_ENTRIES) });
    }
  }
  return batches;
}

export function countChanges(batches: Batch[]): number {
  return batches.reduce((n, b) => n + b.entries.length, 0);
}

/** `entries.<i>.key` errors from one batch back to the translation keys they concern. */
export function mapEntryErrors(fields: Record<string, string[]> | undefined, batch: Batch): { byKey: Record<string, string>; other: string[] } {
  const out: { byKey: Record<string, string>; other: string[] } = { byKey: {}, other: [] };
  for (const [field, messages] of Object.entries(fields ?? {})) {
    const m = /^entries\.(\d+)\./.exec(field);
    const entry = m ? batch.entries[Number(m[1])] : undefined;
    if (entry) out.byKey[entry.key] = messages.join(' ');
    else out.other.push(messages.join(' '));
  }
  return out;
}

// ---------------------------------------------------------------- terminology

export type TermGroup = 'level' | 'role' | 'department' | 'other';

export function termGroup(key: string): TermGroup {
  if (key.startsWith('level.')) return 'level';
  if (key.startsWith('role.')) return 'role';
  if (key.startsWith('department.')) return 'department';
  return 'other';
}

/** `department.health_ministries` -> `health_ministries` (the departments screen link target). */
export function termSubject(key: string): string {
  return key.split('.').slice(1).join('.');
}

/** English department names are changed on the departments screen; the API refuses `department.*` in `en`. */
export function isLockedTerm(key: string, locale: Locale): boolean {
  return locale === 'en' && key.startsWith('department.');
}

/** The controls a group renders, in order: what the screen shows for `groups[].items[]`. */
export function describeGroup(group: SettingGroup): { key: string; control: Control; editable: boolean }[] {
  const editable = new Set(editableItems(group).map((i) => i.key));
  return group.items.map((i) => ({ key: i.key, control: controlFor(i), editable: editable.has(i.key) }));
}

export const MAX_LOGO_BYTES = 1024 * 1024;
export const LOGO_TYPES = ['image/png', 'image/jpeg', 'image/webp'];

/** Client-side pre-check; the server decides (PNG, JPEG or WebP up to 1 MB, never SVG). */
export function logoProblem(file: { size: number; type: string }): 'type' | 'size' | null {
  if (!LOGO_TYPES.includes(file.type)) return 'type';
  if (file.size > MAX_LOGO_BYTES) return 'size';
  return null;
}
