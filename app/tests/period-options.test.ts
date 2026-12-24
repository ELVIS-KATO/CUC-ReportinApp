import { describe, expect, it } from 'vitest';

import { fiscalYearOf, periodContaining, periodLabel, periodOptions, yearChoices } from '../src/lib/period-options';

const t = (key: string, vars: Record<string, string | number> = {}) => `${key}${JSON.stringify(vars)}`;
const CAL = { fiscalYearStartMonth: 1 };
const JULY = { fiscalYearStartMonth: 7 };

describe('period options, calendar fiscal year', () => {
  it('lists twelve months', () => {
    const months = periodOptions('month', 2026, CAL);
    expect(months.length).toBe(12);
    expect(months[0]).toMatchObject({ id: 'month:2026-01', start: '2026-01-01', end: '2026-01-31', number: 1 });
    expect(months[1]?.end).toBe('2026-02-28');
    expect(months[11]).toMatchObject({ start: '2026-12-01', end: '2026-12-31' });
  });
  it('lists four quarters, two halves and one year', () => {
    const q = periodOptions('quarter', 2026, CAL);
    expect(q.map((o) => [o.start, o.end])).toEqual([
      ['2026-01-01', '2026-03-31'], ['2026-04-01', '2026-06-30'], ['2026-07-01', '2026-09-30'], ['2026-10-01', '2026-12-31'],
    ]);
    expect(periodOptions('half', 2026, CAL).map((o) => [o.start, o.end])).toEqual([['2026-01-01', '2026-06-30'], ['2026-07-01', '2026-12-31']]);
    expect(periodOptions('year', 2026, CAL)).toMatchObject([{ id: 'year:2026', start: '2026-01-01', end: '2026-12-31' }]);
  });
  it('lists Sabbath weeks ending on Saturdays', () => {
    const weeks = periodOptions('week', 2026, CAL);
    expect(weeks.length).toBe(52);
    expect(weeks[0]).toMatchObject({ id: 'week:2026-01-03', start: '2025-12-28', end: '2026-01-03', number: 1 });
    expect(weeks[9]).toMatchObject({ end: '2026-03-07' });
    expect(weeks.every((w) => new Date(`${w.end}T00:00:00Z`).getUTCDay() === 6)).toBe(true);
    expect(weeks.every((w) => new Date(`${w.start}T00:00:00Z`).getUTCDay() === 0)).toBe(true);
    expect(weeks[weeks.length - 1]?.end).toBe('2026-12-26');
  });
});

describe('period options, fiscal year starting in July', () => {
  it('starts months, quarters, halves and the year in July', () => {
    expect(periodOptions('month', 2026, JULY)[0]).toMatchObject({ id: 'month:2026-07', start: '2026-07-01' });
    expect(periodOptions('month', 2026, JULY)[11]).toMatchObject({ end: '2027-06-30' });
    expect(periodOptions('quarter', 2026, JULY)[1]).toMatchObject({ start: '2026-10-01', end: '2026-12-31' });
    expect(periodOptions('quarter', 2026, JULY)[3]).toMatchObject({ start: '2027-04-01', end: '2027-06-30' });
    expect(periodOptions('half', 2026, JULY)[1]).toMatchObject({ start: '2027-01-01', end: '2027-06-30' });
    expect(periodOptions('year', 2026, JULY)[0]).toMatchObject({ start: '2026-07-01', end: '2027-06-30' });
  });
  it('finds the fiscal year of a date', () => {
    expect(fiscalYearOf('2026-06-30', JULY)).toBe(2025);
    expect(fiscalYearOf('2026-07-01', JULY)).toBe(2026);
    expect(fiscalYearOf('2026-03-07', CAL)).toBe(2026);
  });
  it('treats a bad start month as January', () => {
    expect(periodOptions('year', 2026, { fiscalYearStartMonth: 13 })[0]?.start).toBe('2026-01-01');
  });
});

describe('periodContaining and labels', () => {
  it('finds the period that holds a date', () => {
    expect(periodContaining('month', '2026-03-07', CAL)?.id).toBe('month:2026-03');
    expect(periodContaining('quarter', '2026-03-07', CAL)?.number).toBe(1);
    expect(periodContaining('half', '2026-08-01', CAL)?.number).toBe(2);
    expect(periodContaining('week', '2026-03-05', CAL)?.end).toBe('2026-03-07');
    expect(periodContaining('week', '2026-03-07', CAL)?.end).toBe('2026-03-07');
  });
  it('puts the week that straddles the new year in the year where it ends', () => {
    expect(periodContaining('week', '2025-12-30', CAL)?.id).toBe('week:2026-01-03');
    expect(periodContaining('week', '2026-12-30', CAL)?.id).toBe('week:2027-01-02');
  });
  it('lists year choices, newest first', () => {
    expect(yearChoices(2026, 2, 1)).toEqual([2027, 2026, 2025, 2024]);
  });
  it('names periods', () => {
    const q = periodOptions('quarter', 2026, CAL)[1]!;
    expect(periodLabel(q, 'en', t, CAL)).toBe('ui.quarter_label{"n":2,"year":2026}');
    expect(periodLabel(periodOptions('month', 2026, CAL)[2]!, 'en', t, CAL)).toBe('March 2026');
    expect(periodLabel(periodOptions('year', 2026, CAL)[0]!, 'en', t, CAL)).toBe('2026');
    expect(periodLabel(periodOptions('year', 2026, JULY)[0]!, 'en', t, JULY)).toBe('ui.fiscal_year{"year":2026}');
    expect(periodLabel(periodOptions('week', 2026, CAL)[9]!, 'en', t, CAL)).toBe('ui.sabbath_label{"date":"7 Mar 2026"}');
  });
});
