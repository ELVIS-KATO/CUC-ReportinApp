import { describe, expect, it, vi } from 'vitest';

vi.mock('../src/i18n', () => ({ default: { language: 'en', t: (_k: string, o: { n: number }) => `row ${o.n}` } }));

import { fieldLabelForPath } from '../src/features/forms/fieldLabel';

const def = {
  sections: [
    { key: 'a', layout: 'fields' as const, title: 'Sec A', fields: [{ key: 'x', label: { en: 'Baptisms' } }] },
    { key: 'm', layout: 'repeating_table' as const, columns: [{ key: 'org', label: 'Organisation' }] },
  ],
};

describe('fieldLabelForPath', () => {
  it('uses the field label', () => expect(fieldLabelForPath(def, 'a.x')).toBe('Baptisms'));
  it('handles repeating rows', () => expect(fieldLabelForPath(def, 'm.2.org')).toBe('Organisation (row 3)'));
  it('numbers the first row 1', () => expect(fieldLabelForPath(def, 'm.0.org')).toBe('Organisation (row 1)'));
  it('falls back to the path', () => {
    expect(fieldLabelForPath(def, 'zz.q')).toBe('zz.q');
    expect(fieldLabelForPath(null, 'a.x')).toBe('a.x');
  });
});
