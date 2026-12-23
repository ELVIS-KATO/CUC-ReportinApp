import { describe, expect, it } from 'vitest';

import { lineRange } from '../src/ui/chartScale';

describe('lineRange', () => {
  it('pads a series around its own min and max', () => {
    const { lo, hi } = lineRange([48000, 48100, 48210]);
    expect(lo).toBeGreaterThan(47900);
    expect(lo).toBeLessThan(48000);
    expect(hi).toBeGreaterThan(48210);
    expect(hi).toBeLessThan(48300);
  });

  it('keeps a small series readable instead of flat against a large one', () => {
    const { lo, hi } = lineRange([12, 30, 21]);
    expect(lo).toBeGreaterThanOrEqual(0);
    expect(hi - lo).toBeLessThan(40);
  });

  it('never goes below zero for non-negative data', () => {
    expect(lineRange([0, 5, 100]).lo).toBe(0);
  });

  it('gives a flat series a non-zero height', () => {
    const { lo, hi } = lineRange([7, 7, 7]);
    expect(hi).toBeGreaterThan(lo);
    expect(lo).toBeLessThan(7);
    expect(hi).toBeGreaterThan(7);
  });

  it('handles an empty series', () => {
    expect(lineRange([])).toEqual({ lo: 0, hi: 1 });
  });
});
