import { describe, expect, it } from 'vitest';

import { isValidPassword, PASSWORD_MAX, PASSWORD_MIN, passwordProblems } from '../src/lib/passwordRule';

describe('password rule (D79)', () => {
  it('uses 8 and 12 as the bounds', () => {
    expect([PASSWORD_MIN, PASSWORD_MAX]).toEqual([8, 12]);
  });
  it('accepts 8 to 12 characters with a letter and a number', () => {
    expect(isValidPassword('abcdefg1')).toBe(true);
    expect(isValidPassword('abcdefghijk1')).toBe(true);
  });
  it('rejects too short and too long', () => {
    expect(passwordProblems('abc1')).toContain('length');
    expect(passwordProblems('abcdefghijkl1')).toContain('length');
  });
  it('requires a letter and a number', () => {
    expect(passwordProblems('12345678')).toEqual(['letter']);
    expect(passwordProblems('abcdefgh')).toEqual(['number']);
  });
});
