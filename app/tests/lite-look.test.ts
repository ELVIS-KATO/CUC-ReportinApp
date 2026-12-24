import { describe, expect, it } from 'vitest';

import { isLowMemory } from '../src/lib/low-memory';

const GB = 1024 * 1024 * 1024;

describe('isLowMemory (L26, D18: blur off on cheap phones)', () => {
  it('3 GB or less is low-end', () => {
    expect(isLowMemory(2 * GB)).toBe(true);
    expect(isLowMemory(3 * GB)).toBe(true);
  });
  it('more than 3 GB, unknown or zero is not', () => {
    expect(isLowMemory(4 * GB)).toBe(false);
    expect(isLowMemory(null)).toBe(false);
    expect(isLowMemory(undefined)).toBe(false);
    expect(isLowMemory(0)).toBe(false);
  });
});
