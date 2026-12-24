import { describe, expect, it } from 'vitest';

import { MOTION, MOTION_MS, motionDuration, type MotionKind } from '../src/lib/motion';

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
});
