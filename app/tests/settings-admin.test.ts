import { describe, expect, it } from 'vitest';

import {
  baselineOf, buildAppRows, buildBatches, buildValuesPayload, choicesOf, cleanFigures, controlFor, countChanges, describeGroup,
  draftId, filterRows, flatten, initialText, isLockedTerm, isMissingLuganda, mapEntryErrors, mapFieldErrors,
  figureFieldText, figureFieldsOf, figureForms, formOptionChoices, logoProblem, normaliseDenominations, parseDenomination, pickFigureForm, referencePrefix, termGroup,
  type SettingGroup, type TranslationRow,
} from '../src/features/settings/model';

const orgGroup: SettingGroup = {
  key: 'organisation',
  items: [
    { key: 'org.name', type: 'string', value: 'Central Conference', applies: 'now' },
    { key: 'org.logo', type: 'read_only', value: null },
    { key: 'org.letterhead.email', type: 'email', value: '' },
    { key: 'calendar.week_start', type: 'enum', value: 'sunday', options: ['sunday', 'monday'], applies: 'next_period', pending: { value: 'monday', applies_from: '2026-12-27' } },
    { key: 'calendar.cycles', type: 'list', value: ['weekly'], options: ['weekly', 'monthly'] },
    { key: 'calendar.timezone', type: 'timezone', value: 'UTC' },
    { key: 'money.denominations', type: 'currencies', value: { UGX: [1000] } },
    { key: 'money.fund_columns', type: 'fund_columns', value: [] },
    { key: 'dashboard.figures', type: 'figures', value: {}, options: [{ figure: 'membership', kind: 'number' }] },
    { key: 'exports.assembled_forms', type: 'form_keys', value: [] },
    { key: 'session.idle_timeout_minutes', type: 'integer', value: 120 },
    { key: 'something.new', type: 'brand_new_type', value: 'x' },
  ],
};

describe('rendering a group by item type', () => {
  it('chooses a control for every type and falls back to read-only for unknown ones', () => {
    const controls = Object.fromEntries(describeGroup(orgGroup).map((d) => [d.key, d.control]));
    expect(controls).toEqual({
      'org.name': 'text', 'org.logo': 'readonly', 'org.letterhead.email': 'email', 'calendar.week_start': 'select',
      'calendar.cycles': 'multi', 'calendar.timezone': 'timezone', 'money.denominations': 'denominations',
      'money.fund_columns': 'fund_columns', 'dashboard.figures': 'figures', 'exports.assembled_forms': 'forms',
      'session.idle_timeout_minutes': 'number', 'something.new': 'readonly',
    });
    expect(controlFor({ type: 'text' })).toBe('multiline');
    expect(controlFor({ type: 'url' })).toBe('url');
  });

  it('never makes read-only and fund-column items editable', () => {
    const editable = describeGroup(orgGroup).filter((d) => d.editable).map((d) => d.key);
    expect(editable).not.toContain('org.logo');
    expect(editable).not.toContain('money.fund_columns');
    expect(editable).toContain('money.denominations');
  });

  it('accepts options as strings or {value,label}', () => {
    expect(choicesOf(['a', 'b'])).toEqual([{ value: 'a' }, { value: 'b' }]);
    expect(choicesOf([{ value: 'x', label: 'X' }])).toEqual([{ value: 'x', label: 'X' }]);
    expect(choicesOf(null)).toEqual([]);
  });
});

describe('section payload', () => {
  it('sends only changed keys', () => {
    expect(buildValuesPayload(orgGroup, { 'org.name': 'New', 'session.idle_timeout_minutes': 120, 'org.logo': 'x' })).toEqual({ 'org.name': 'New' });
  });

  it('starts from the pending value of a next-period key', () => {
    const item = orgGroup.items.find((i) => i.key === 'calendar.week_start')!;
    expect(baselineOf(item)).toBe('monday');
    expect(buildValuesPayload(orgGroup, { 'calendar.week_start': 'monday' })).toEqual({});
    expect(buildValuesPayload(orgGroup, { 'calendar.week_start': 'sunday' })).toEqual({ 'calendar.week_start': 'sunday' });
  });

  it('compares objects regardless of key order', () => {
    const g: SettingGroup = { key: 'money', items: [{ key: 'money.denominations', type: 'currencies', value: { UGX: [1000], USD: [1] } }] };
    expect(buildValuesPayload(g, { 'money.denominations': { USD: [1], UGX: [1000] } })).toEqual({});
    expect(buildValuesPayload(g, { 'money.denominations': { UGX: [1000, 500], USD: [1] } })).toEqual({ 'money.denominations': { UGX: [1000, 500], USD: [1] } });
  });
});

describe('error mapping from details[].field', () => {
  it('maps values.<key> to the key and keeps the rest', () => {
    const r = mapFieldErrors({ 'values.org.name': ['Too long'], 'values.dashboard.figures.membership': ['Not a number field'], other: ['x'] });
    expect(r.byKey).toEqual({ 'org.name': 'Too long', 'dashboard.figures.membership': 'Not a number field' });
    expect(r.other).toEqual(['x']);
  });

  it('maps entries.<i>.key back to the translation key', () => {
    const batch = { namespace: 'term' as const, locale: 'en', entries: [{ key: 'a', value: '1' }, { key: 'department.x', value: '2' }] };
    const r = mapEntryErrors({ 'entries.1.key': ['English department names are edited on the departments screen'], '_': ['boom'] }, batch);
    expect(r.byKey).toEqual({ 'department.x': 'English department names are edited on the departments screen' });
    expect(r.other).toEqual(['boom']);
  });
});

describe('denominations, prefix and logo', () => {
  it('sorts highest first, drops repeats and non-positive numbers', () => {
    expect(normaliseDenominations([50, 1000, 50, 0, -5, 500])).toEqual([1000, 500, 50]);
    expect(parseDenomination('1,000')).toBe(1000);
    expect(parseDenomination('abc')).toBeNull();
    expect(parseDenomination('0')).toBeNull();
  });

  it('derives the reference prefix as the server does', () => {
    expect(referencePrefix('{short_name} x!', { name: 'N', short_name: 'cuc' }, 'slug')).toBe('CUCX');
    expect(referencePrefix('', { name: 'N', short_name: 'cuc' }, 'my-conf')).toBe('MY-CONF');
  });

  it('pre-checks logo type and size', () => {
    expect(logoProblem({ size: 10, type: 'image/svg+xml' })).toBe('type');
    expect(logoProblem({ size: 2 * 1024 * 1024, type: 'image/png' })).toBe('size');
    expect(logoProblem({ size: 1000, type: 'image/webp' })).toBeNull();
  });
});

describe('dashboard figures', () => {
  const option = {
    figure: 'membership', kind: 'number',
    fields: [
      { form_key: 'a', form_name: 'Form A', field_key: 'stats.6', label: { en: 'At end', lg: 'Enkomerero' }, section_label: { en: 'Membership' }, kind: 'total' },
      { form_key: 'a', form_name: 'Form A', field_key: 'tithe.sum', label: { en: 'Sum' }, section_label: null, kind: 'scalar' },
      { form_key: 'b', form_name: 'Form B', field_key: 'x.y', kind: 'scalar' },
    ],
  };
  const pick = (l: unknown) => (typeof l === 'string' ? l : ((l as { en?: string } | null)?.en ?? ''));
  it('lists the forms and fields the server offers, never computing them', () => {
    expect(figureForms(option).map((f) => f.form_key)).toEqual(['a', 'b']);
    expect(figureFieldsOf(option, 'a').map((f) => f.field_key)).toEqual(['stats.6', 'tithe.sum']);
    expect(figureFieldsOf(option, 'zzz')).toEqual([]);
    expect(figureFieldText(option.fields[0], pick)).toBe('Membership · At end (stats.6)');
    expect(figureFieldText(option.fields[2], pick)).toBe('x.y');
    expect(figureForms({ figure: 'church_grid', kind: 'report', forms: [{ form_key: 'c', form_name: 'C' }] })).toEqual([{ form_key: 'c', form_name: 'C' }]);
  });
  it('reads the assembled-forms options', () => {
    expect(formOptionChoices({ forms: [{ form_key: 'w', form_name: 'Women' }] })).toEqual([{ value: 'w', label: 'Women (w)' }]);
    expect(formOptionChoices(undefined)).toEqual([]);
  });
  it('drops the field when the form changes and removes figures with no form', () => {
    expect(pickFigureForm({ form_key: 'a', field_key: 'x.y' }, 'b')).toEqual({ form_key: 'b' });
    expect(pickFigureForm({ form_key: 'a', field_key: 'x.y' }, 'a')).toEqual({ form_key: 'a', field_key: 'x.y' });
    expect(cleanFigures({ membership: { form_key: 'a', field_key: 'x.y' }, baptisms: { form_key: '' } })).toEqual({ membership: { form_key: 'a', field_key: 'x.y' } });
  });
});

describe('app translation list and the missing rule (L13)', () => {
  const en = { common: { save: 'Save', cancel: 'Cancel' }, nav: { home: 'Home' }, home: { hello: 'Hello' } };
  const lg = { common: { save: 'Tereka', cancel: 'Cancel' }, nav: { home: 'Ennyumba' } };
  const overrides: TranslationRow[] = [
    { key: 'common.cancel', default: null, override: { en: null, lg: 'Sazaamu' }, missing: null },
    { key: 'nav.home', default: null, override: { en: 'Start', lg: null }, missing: null },
    { key: 'removed.label', default: null, override: { en: 'Old', lg: null }, missing: null },
  ];
  const rows = buildAppRows(en, lg, overrides);
  const by = (k: string) => rows.find((r) => r.key === k)!;

  it('flattens the bundles', () => {
    expect(flatten(en)).toEqual({ 'common.save': 'Save', 'common.cancel': 'Cancel', 'nav.home': 'Home', 'home.hello': 'Hello' });
  });
  it('flags missing: identical to English, absent, but not translated or overridden', () => {
    expect(by('common.save').missing).toBe(false);
    expect(by('common.cancel').missing).toBe(false); // Luganda override saved
    expect(by('home.hello').missing).toBe(true); // absent from lg.json
    expect(isMissingLuganda('Same', 'Same', null)).toBe(true);
    expect(isMissingLuganda('Same', 'Same', 'Different')).toBe(false);
    expect(by('nav.home').missing).toBe(false);
  });
  it('overlays the server overrides and keeps override-only keys', () => {
    expect(by('nav.home').override).toEqual({ en: 'Start', lg: null });
    expect(by('nav.home').default).toEqual({ en: 'Home', lg: 'Ennyumba' });
    expect(by('removed.label').override?.en).toBe('Old');
  });
  it('filters by search and by missing', () => {
    expect(filterRows(rows, { search: 'ennyumba', missingOnly: false }).map((r) => r.key)).toEqual(['nav.home']);
    expect(filterRows(rows, { search: '', missingOnly: true }).map((r) => r.key)).toContain('home.hello');
    expect(filterRows(rows, { search: 'start', missingOnly: false }).map((r) => r.key)).toEqual(['nav.home']);
  });
  it('never prefills Luganda that is only the English copy', () => {
    expect(initialText(by('home.hello'), 'lg')).toBe('');
    expect(initialText(by('common.save'), 'lg')).toBe('Tereka');
    expect(initialText(by('home.hello'), 'en')).toBe('Hello');
  });
});

describe('batch payload', () => {
  const rows: TranslationRow[] = [
    { key: 'a', default: { en: 'A', lg: 'A' }, override: { en: null, lg: null }, missing: true },
    { key: 'b', default: { en: 'B', lg: 'Bb' }, override: { en: 'B2', lg: 'Bb2' }, missing: false },
    { key: 'department.health', default: { en: 'Health', lg: null }, override: { en: null, lg: null }, missing: true },
  ];
  it('sends changed boxes per locale and clears an override with an empty value', () => {
    const drafts = {
      [draftId('lg', 'a')]: 'Eka',
      [draftId('en', 'b')]: '',
      [draftId('lg', 'b')]: 'Bb2',
      [draftId('en', 'a')]: 'A',
    };
    const batches = buildBatches('app', undefined, rows, drafts, ['en', 'lg']);
    expect(batches).toEqual([
      { namespace: 'app', locale: 'en', entries: [{ key: 'b', value: '' }] },
      { namespace: 'app', locale: 'lg', entries: [{ key: 'a', value: 'Eka' }] },
    ]);
    expect(countChanges(batches)).toBe(2);
  });
  it('skips clearing something that has no override, and the locked English department names', () => {
    const drafts = { [draftId('lg', 'a')]: '', [draftId('en', 'department.health')]: 'Hospital', [draftId('lg', 'department.health')]: 'Eddwaliro' };
    const batches = buildBatches('term', undefined, rows, drafts, ['en', 'lg']);
    expect(batches).toEqual([{ namespace: 'term', locale: 'lg', entries: [{ key: 'department.health', value: 'Eddwaliro' }] }]);
    expect(isLockedTerm('department.health', 'en')).toBe(true);
    expect(isLockedTerm('department.health', 'lg')).toBe(false);
  });
  it('splits more than 500 entries and carries the form key', () => {
    const many: TranslationRow[] = Array.from({ length: 1100 }, (_, i) => ({ key: `k${i}`, default: { en: 'x', lg: 'x' }, override: null, missing: true }));
    const drafts = Object.fromEntries(many.map((r) => [draftId('lg', r.key), 'y']));
    const batches = buildBatches('form', 'church_tithe_q', many, drafts, ['lg']);
    expect(batches.map((b) => b.entries.length)).toEqual([500, 500, 100]);
    expect(batches.every((b) => b.form_key === 'church_tithe_q' && b.locale === 'lg')).toBe(true);
  });
  it('groups terms', () => {
    expect(termGroup('level.zone.one')).toBe('level');
    expect(termGroup('role.president')).toBe('role');
    expect(termGroup('department.x')).toBe('department');
  });
});
