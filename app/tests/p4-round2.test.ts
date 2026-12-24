/** Phase 4 round 2: L121 list visibility, L123 receiver, L128 keys, percent rounding as the server prints it. */
import { describe, expect, it, vi } from 'vitest';

import { printNumber } from '../src/features/forms/fieldValue';
import { signOffConfirmations, confirmationText } from '../src/features/forms/signOff';
import { definitionIssues } from '../src/features/forms/validate';
import { isVisible } from '../src/features/forms/visibility';

vi.mock('../src/i18n', () => ({ default: { language: 'en' } }));

describe('visible_if with list fields and "0" (L121)', () => {
  const rule = 'countif($reasons, \'other\') > 0';
  it('a list-valued field resolves to its list: [] is falsy, a non-empty list truthy', () => {
    expect(isVisible('$tags', undefined, { a: { tags: [] } })).toBe(false);
    expect(isVisible('$tags', undefined, { a: { tags: ['x'] } })).toBe(true);
    expect(isVisible('not $tags', undefined, { a: { tags: [] } })).toBe(true);
    expect(isVisible(rule, undefined, { a: { reasons: ['other', 'x'] } })).toBe(true);
    expect(isVisible(rule, undefined, { a: { reasons: ['x'] } })).toBe(false);
  });
  it('the text "0" is truthy, the number 0 is not', () => {
    expect(isVisible('$v', undefined, { a: { v: '0' } })).toBe(true);
    expect(isVisible('$v', undefined, { a: { v: 0 } })).toBe(false);
  });
  it('row lists are still not scalar fields', () => {
    expect(isVisible('$x', undefined, { rows: [{ x: 1 }] })).toBe(false);
  });
});

describe('sign-off receiver (L123)', () => {
  it('names who received the report', () => {
    const c = signOffConfirmations({ sent: null, submitted_at: null, sign_off: null, received_at: '2026-12-02T09:10:00+03:00', received_by: { id: 4, name: 'Pr. Receiver' } });
    expect(c.receiver).toEqual({ name: 'Pr. Receiver', at: '2026-12-02T09:10:00+03:00' });
    expect(confirmationText(c.receiver)).toBe('Pr. Receiver · 2026-12-02');
  });
  it('without a name, the date alone as before', () => {
    const c = signOffConfirmations({ sent: null, submitted_at: null, sign_off: null, received_at: '2026-12-02T09:10:00+03:00' });
    expect(confirmationText(c.receiver)).toBe('2026-12-02');
  });
});

describe('schema keys print_as and decimals (L128)', () => {
  const base = (section: object, field: object = { key: 'a', type: 'integer', label: { en: 'A' } }) => ({
    schema_version: 2, key: 't', title: { en: 'T' }, cycle: 'monthly', subject_level: 'district', entry_mode: 'district',
    sections: [{ key: 's', layout: 'fields', fields: [field], ...section }],
  });
  const codes = (d: unknown) => [...new Set(definitionIssues(d as never).map((i) => i.code))];
  it('print_as "row" on a fields section is valid', () => {
    expect(codes(base({ print_as: 'row' }))).toEqual([]);
  });
  it('any other print_as, or print_as on another layout, is invalid_print_as', () => {
    expect(codes(base({ print_as: 'grid' }))).toEqual(['invalid_print_as']);
    expect(codes(base({ layout: 'narrative', print_as: 'row', fields: undefined, items: [] }))).toContain('invalid_print_as');
  });
  it('decimals on a percent field is valid', () => {
    expect(codes(base({}, { key: 'p', type: 'percent', decimals: 2, label: { en: 'P' } }))).toEqual([]);
  });
});

describe('numbers as the paper prints them', () => {
  it('a percent rounds to 1 place with "%", half away from zero', () => {
    expect(printNumber({}, 'percent', 85.7142857)).toBe('85.7%');
    expect(printNumber({}, 'percent', '85')).toBe('85%');
    expect(printNumber({}, 'percent', 0.25)).toBe('0.3%');
    expect(printNumber({}, 'percent', -0.25)).toBe('-0.3%');
    expect(printNumber({ decimals: 2 }, 'percent', 85.7142857)).toBe('85.71%');
    expect(printNumber({ decimals: 0 }, 'percent', 85.5)).toBe('86%');
  });
  it('other non-whole numbers round to 2 places and drop trailing zeros', () => {
    expect(printNumber({}, 'calculated', 3985.7142857143)).toBe('3985.71');
    expect(printNumber({}, 'calculated', '7.0')).toBe('7');
    expect(printNumber({}, 'decimal', 1.005)).toBe('1.01');
    expect(printNumber({ decimals: 4 }, 'decimal', 2.5)).toBe('2.5');
    expect(printNumber({}, 'calculated', 'abc')).toBeNull();
    expect(printNumber({}, 'calculated', -0.001)).toBe('0');
  });
});
