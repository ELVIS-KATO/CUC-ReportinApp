import { describe, expect, it } from 'vitest';

import { MOTION, MOTION_MS, countUpValue, motionDuration, type MotionKind } from '../src/lib/motion';

const KINDS = Object.keys(MOTION_MS) as MotionKind[];

describe('motion durations (L28)', () => {
  it('every transition is 150 to 250 ms, the KPI count-up is 250 ms', () => {
    for (const k of KINDS) {
      expect(motionDuration(k, false), k).toBeGreaterThanOrEqual(150);
      expect(motionDuration(k, false), k).toBeLessThanOrEqual(250);
    }
    expect(motionDuration('countUp', false)).toBe(250);
    expect(MOTION.countUp).toBe(250);
  });

  it('reduce motion makes every duration 0', () => {
    for (const k of KINDS) expect(motionDuration(k, true), k).toBe(0);
  });

  it('count-up runs from 0 to the target and is the target at once with no duration', () => {
    expect(countUpValue(100, 0, 250)).toBe(0);
    expect(countUpValue(100, 125, 250)).toBe(50);
    expect(countUpValue(100, 250, 250)).toBe(100);
    expect(countUpValue(100, 999, 250)).toBe(100);
    expect(countUpValue(100, 10, 0)).toBe(100);
  });
});
