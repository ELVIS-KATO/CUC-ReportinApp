import { describe, expect, it } from 'vitest';

import { isSafeReturnTo, rememberReturnTo, takeReturnTo } from '../src/lib/return-to';
import { hasSuggestions, isBlank, planSuggestions, reportsSummary, sourceReports } from '../src/features/forms/paper/suggestions';
import { isPlausibleToken, verifyState } from '../src/features/forms/paper/verify';
import type { Suggestion, VerifyResponse } from '../src/features/forms/paper/types';

const cell = (path: string, value: unknown, ref = 'CUC-2027-Q1-MAKERERE-0042', form = 'secretary_stats_q'): Suggestion => ({ path, value, source: { form_key: form, reference_no: ref } });

describe('fill from other reports: only blank cells (D72)', () => {
  it('blank is null, empty text, an empty list or absent; 0 and false are values', () => {
    expect([null, undefined, '', '  ', []].every(isBlank)).toBe(true);
    expect([0, false, '0', 'x', [1]].some(isBlank)).toBe(false);
  });

  it('applies to blank and missing cells, skips what the filler typed, keeps 0', () => {
    const answers = { stats: { c12: { memberships: null, baptisms_ytd: 7, tithe_ytd: 0 }, c13: {} } };
    const plan = planSuggestions(answers, [
      cell('stats.c12.memberships', 55),
      cell('stats.c12.baptisms_ytd', 9),
      cell('stats.c12.tithe_ytd', 100),
      cell('stats.c13.memberships', 40),
    ]);
    expect(plan.apply.map((c) => c.path)).toEqual(['stats.c12.memberships', 'stats.c13.memberships']);
    expect(plan.skipped.map((c) => c.path)).toEqual(['stats.c12.baptisms_ytd', 'stats.c12.tithe_ytd']);
  });

  it('a value typed after the suggestions were fetched is not overwritten', () => {
    const fetched = [cell('stats.c12.memberships', 55)];
    expect(planSuggestions({ stats: { c12: { memberships: null } } }, fetched).apply).toHaveLength(1);
    expect(planSuggestions({ stats: { c12: { memberships: 61 } } }, fetched).apply).toHaveLength(0);
  });

  it('the first suggestion for a path wins and null values are ignored', () => {
    const plan = planSuggestions({}, [cell('a.b', 1, 'R1'), cell('a.b', 2, 'R2'), cell('a.c', null)]);
    expect(plan.apply.map((c) => c.value)).toEqual([1]);
  });

  it('names the source reports once each and shortens a long list', () => {
    const cells = [cell('a', 1, 'R1'), cell('b', 2, 'R1'), cell('c', 3, 'R2'), cell('d', 4, null as unknown as string, 'church_tithe_q')];
    expect(sourceReports(cells)).toEqual(['R1', 'R2', 'church_tithe_q']);
    expect(reportsSummary(['R1', 'R2'], 3, (n) => `and ${n} more`)).toBe('R1, R2');
    expect(reportsSummary(['R1', 'R2', 'R3', 'R4', 'R5'], 3, (n) => `and ${n} more`)).toBe('R1, R2, R3 and 2 more');
  });

  it('shows the button only for a form whose definition maps a figure (no form key in code)', () => {
    expect(hasSuggestions({ key: 'church_monthly', sections: [] })).toBe(false);
    expect(hasSuggestions({ key: 'x', sections: [] })).toBe(false);
    expect(hasSuggestions({ key: 'x', sections: [{ key: 's', layout: 'fields', fields: [{ key: 'f', suggest_from: { form: 'y' } }] } as never] })).toBe(true);
    expect(hasSuggestions(undefined)).toBe(false);
  });
});

class ApiError extends Error {
  constructor(public status: number, public code: string, message: string) { super(message); }
}

describe('verify states (D13)', () => {
  const data = (isLatest: boolean): VerifyResponse => ({
    verify: { submission_id: 1, reference_no: 'R', form: { key: 'k', name: 'N' }, period: 'P', subject: 'S', revision: 1, latest_revision: isLatest ? 1 : 2, is_latest: isLatest, sent_at: null },
    paper: {} as never,
  });

  it('loading until there is an answer', () => {
    expect(verifyState({ isLoading: true })).toEqual({ kind: 'loading' });
  });

  it('verified; says which version is the latest when they differ', () => {
    expect(verifyState({ data: data(true) })).toEqual({ kind: 'verified', latest: true });
    expect(verifyState({ data: data(false) })).toEqual({ kind: 'verified', latest: false, version: 1, latestVersion: 2 });
  });

  it('404 not_available is "not available to you", the same for every cause', () => {
    expect(verifyState({ error: new ApiError(404, 'not_available', 'This report is not available to you.') })).toEqual({ kind: 'not_available' });
    expect(verifyState({ error: new ApiError(404, 'not_found', 'x') })).toEqual({ kind: 'not_available' });
  });

  it('offline and other errors are told apart from not available', () => {
    expect(verifyState({ error: new ApiError(0, 'network', 'x') })).toEqual({ kind: 'offline' });
    expect(verifyState({ error: new ApiError(500, 'server', 'Boom') })).toEqual({ kind: 'error', message: 'Boom' });
  });

  it('a code that is not 32 letters and digits is refused without asking the server', () => {
    expect(isPlausibleToken('q8Zt3kLm0aB7xYc2Vd9eWf4gHi5jKl6M')).toBe(true);
    expect(isPlausibleToken('short')).toBe(false);
    expect(isPlausibleToken('q8Zt3kLm0aB7xYc2Vd9eWf4gHi5jKl6!')).toBe(false);
    expect(isPlausibleToken(undefined)).toBe(false);
  });
});

describe('sign in, then back to the verify page', () => {
  it('only a verify or report path is remembered', () => {
    expect(isSafeReturnTo('/v/q8Zt3kLm0aB7xYc2Vd9eWf4gHi5jKl6M')).toBe(true);
    expect(isSafeReturnTo('/reports/812')).toBe(true);
    expect(isSafeReturnTo('/verify/q8Zt3kLm0aB7xYc2Vd9eWf4gHi5jKl6M')).toBe(true);
    expect(isSafeReturnTo('/verify/../x')).toBe(false);
    expect(isSafeReturnTo('https://evil.example/v/abc')).toBe(false);
    expect(isSafeReturnTo('//evil.example')).toBe(false);
    expect(isSafeReturnTo('/admin/users')).toBe(false);
    expect(isSafeReturnTo(null)).toBe(false);
  });

  it('is handed back once', () => {
    rememberReturnTo('/admin/users');
    expect(takeReturnTo()).toBeNull();
    rememberReturnTo('/v/q8Zt3kLm0aB7xYc2Vd9eWf4gHi5jKl6M');
    expect(takeReturnTo()).toBe('/v/q8Zt3kLm0aB7xYc2Vd9eWf4gHi5jKl6M');
    expect(takeReturnTo()).toBeNull();
  });
});
