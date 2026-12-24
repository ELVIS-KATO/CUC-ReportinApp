import { describe, expect, it } from 'vitest';

import {
  addDays, addMonths, clampDate, daysInMonth, isDateDisabled, isIsoDate, monthGrid, monthTitle, moveFocusDate,
  openingMonth, safeLocale, todayIn, weekdayLabels, weekdayOrder, weekdayOf, weekStartIndex,
} from '../src/lib/calendar';

describe('calendar arithmetic', () => {
  it('validates ISO dates', () => {
    expect(isIsoDate('2026-02-28')).toBe(true);
    expect(isIsoDate('2026-02-29')).toBe(false);
    expect(isIsoDate('2028-02-29')).toBe(true);
    expect(isIsoDate('2026-2-1')).toBe(false);
    expect(isIsoDate('')).toBe(false);
  });
  it('adds days across month and year ends', () => {
    expect(addDays('2026-12-31', 1)).toBe('2027-01-01');
    expect(addDays('2026-03-01', -1)).toBe('2026-02-28');
    expect(addDays('2028-02-28', 2)).toBe('2028-03-01');
  });
  it('adds months both ways', () => {
    expect(addMonths(2026, 12, 1)).toEqual({ year: 2027, month: 1 });
    expect(addMonths(2026, 1, -1)).toEqual({ year: 2025, month: 12 });
    expect(addMonths(2026, 5, -17)).toEqual({ year: 2024, month: 12 });
  });
  it('knows month lengths and weekdays', () => {
    expect(daysInMonth(2026, 2)).toBe(28);
    expect(daysInMonth(2028, 2)).toBe(29);
    expect(daysInMonth(2026, 12)).toBe(31);
    expect(weekdayOf('2026-03-07')).toBe(6); // a Saturday
    expect(weekdayOf('2026-03-08')).toBe(0);
  });
  it('reads the week start setting', () => {
    expect(weekStartIndex('monday')).toBe(1);
    expect(weekStartIndex('Sunday')).toBe(0);
    expect(weekStartIndex('nonsense')).toBe(0);
    expect(weekdayOrder(1)).toEqual([1, 2, 3, 4, 5, 6, 0]);
  });
  it('computes today in the conference zone, not the device zone', () => {
    const instant = new Date('2026-03-07T23:30:00Z');
    expect(todayIn('UTC', instant)).toBe('2026-03-07');
    expect(todayIn('Africa/Kampala', instant)).toBe('2026-03-08'); // UTC+3
    expect(todayIn('America/New_York', instant)).toBe('2026-03-07');
    expect(todayIn('Africa/Kampala', new Date('2026-03-06T22:30:00Z'))).toBe('2026-03-07'); // 01:30 EAT is already Saturday
    expect(todayIn('Not/AZone', instant)).toBe('2026-03-07'); // unknown zone falls back to UTC
  });
});

describe('month grid', () => {
  it('lays out March 2026 with a Sunday week start', () => {
    const grid = monthGrid(2026, 3, 0);
    expect(grid.every((row) => row.length === 7)).toBe(true);
    expect(grid.length).toBe(5);
    expect(grid[0]?.[0]?.iso).toBe('2026-03-01'); // 1 March 2026 is a Sunday
    expect(grid[0]?.[0]?.inMonth).toBe(true);
    expect(grid[4]?.[6]?.iso).toBe('2026-04-04');
    expect(grid[4]?.[6]?.inMonth).toBe(false);
  });
  it('pads the first week with the previous month for a Monday start', () => {
    const grid = monthGrid(2026, 3, 1);
    expect(grid[0]?.[0]?.iso).toBe('2026-02-23');
    expect(grid[0]?.[0]?.inMonth).toBe(false);
    expect(grid[0]?.[6]?.iso).toBe('2026-03-01');
  });
  it('uses six rows only when the month needs them', () => {
    expect(monthGrid(2026, 2, 0).length).toBe(4); // 1 Feb 2026 is a Sunday and the month has 28 days
    expect(monthGrid(2026, 8, 0).length).toBe(6); // starts on a Saturday, 31 days
  });
  it('contains every day of the month exactly once as inMonth', () => {
    const days = monthGrid(2028, 2, 0).flat().filter((c) => c.inMonth);
    expect(days.map((c) => c.day)).toEqual(Array.from({ length: 29 }, (_, i) => i + 1));
  });
  it('labels the weekdays in display order', () => {
    expect(weekdayLabels(1, 'en')[0]).toMatch(/^Mon/);
    expect(weekdayLabels(0, 'en')[6]).toMatch(/^Sat/);
    expect(monthTitle(2026, 3, 'en')).toBe('March 2026');
    expect(safeLocale('xx-not-real-zz-qq')).toBe('en');
  });
});

describe('limits', () => {
  const limits = { min: '2026-03-10', max: '2026-03-20' };
  it('disables outside min and max, inclusive', () => {
    expect(isDateDisabled('2026-03-09', limits)).toBe(true);
    expect(isDateDisabled('2026-03-10', limits)).toBe(false);
    expect(isDateDisabled('2026-03-20', limits)).toBe(false);
    expect(isDateDisabled('2026-03-21', limits)).toBe(true);
    expect(isDateDisabled('1999-01-01', {})).toBe(false);
  });
  it('clamps into the range', () => {
    expect(clampDate('2026-01-01', limits)).toBe('2026-03-10');
    expect(clampDate('2026-12-01', limits)).toBe('2026-03-20');
    expect(clampDate('2026-03-15', limits)).toBe('2026-03-15');
  });
  it('opens on the value, else today, kept within the limits', () => {
    expect(openingMonth('2026-03-15', '2026-07-01', limits)).toEqual({ year: 2026, month: 3 });
    expect(openingMonth('', '2026-07-01', {})).toEqual({ year: 2026, month: 7 });
    expect(openingMonth('garbage', '2026-07-01', limits)).toEqual({ year: 2026, month: 3 });
  });
});

describe('keyboard moves in the day grid', () => {
  it('moves by day and week', () => {
    expect(moveFocusDate('2026-03-15', 'ArrowRight', {})).toBe('2026-03-16');
    expect(moveFocusDate('2026-03-15', 'ArrowLeft', {})).toBe('2026-03-14');
    expect(moveFocusDate('2026-03-15', 'ArrowDown', {})).toBe('2026-03-22');
    expect(moveFocusDate('2026-03-15', 'ArrowUp', {})).toBe('2026-03-08');
  });
  it('goes to the ends of the week', () => {
    expect(moveFocusDate('2026-03-11', 'Home', {}, 0)).toBe('2026-03-08'); // Wednesday, Sunday start
    expect(moveFocusDate('2026-03-11', 'End', {}, 0)).toBe('2026-03-14');
    expect(moveFocusDate('2026-03-11', 'Home', {}, 1)).toBe('2026-03-09');
  });
  it('changes month with PageUp and PageDown and clamps the day', () => {
    expect(moveFocusDate('2026-01-31', 'PageDown', {})).toBe('2026-02-28');
    expect(moveFocusDate('2026-03-15', 'PageUp', {})).toBe('2026-02-15');
  });
  it('skips disabled days and stays put when nothing is allowed', () => {
    expect(moveFocusDate('2026-03-12', 'ArrowRight', { max: '2026-03-12' })).toBe('2026-03-12');
    expect(moveFocusDate('2026-03-12', 'ArrowLeft', { min: '2026-03-12' })).toBe('2026-03-12');
    expect(moveFocusDate('2026-03-12', 'ArrowDown', { max: '2026-03-15' })).toBe('2026-03-12');
  });
  it('ignores other keys', () => {
    expect(moveFocusDate('2026-03-15', 'a', {})).toBeNull();
    expect(moveFocusDate('2026-03-15', 'Enter', {})).toBeNull();
  });
});
