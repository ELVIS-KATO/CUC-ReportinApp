import { describe, expect, it } from 'vitest';

import { CYCLES, periodLabelKey, periodShort } from '../src/features/reports/periods';

describe('period labels', () => {
  it('knows the five cycles', () => expect([...CYCLES]).toEqual(['weekly', 'monthly', 'quarterly', 'biannual', 'annual']));
  it('shortens each cycle', () => {
    expect(periodShort('quarterly', { label: 'Q4 2026', year: 2026, number: 4 })).toBe('Q4');
    expect(periodShort('biannual', { label: 'H1 2026', year: 2026, number: 1 })).toBe('H1');
    expect(periodShort('monthly', { label: 'March 2026', year: 2026, number: 3 })).toBe('Mar');
    expect(periodShort('weekly', { label: 'Sabbath 7 Mar 2026', year: 2026, number: 10 })).toBe('Sabbath 7 Mar');
    expect(periodShort('annual', { label: 'Year 2026', year: 2026, number: 1 })).toBe('2026');
  });
  it('picks the dropdown label key', () => {
    expect(periodLabelKey('weekly')).toBe('reports.filter_week');
    expect(periodLabelKey('annual')).toBe('reports.filter_year_cycle');
    expect(periodLabelKey(undefined)).toBe('reports.filter_period');
  });
});
