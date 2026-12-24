/**
 * Motion durations (L28). Every animation takes its duration from here through
 * `useMotion()`; with "reduce motion" on, every duration is 0 and nothing moves.
 */
export const MOTION = {
  /** Toast, small fades, list insert. */
  fast: 150,
  /** Screen change, card expand, dialog open. */
  base: 200,
  /** Sheet open. */
  slow: 250,
  /** KPI count-up. */
  countUp: 250,
} as const;

export type MotionKind = 'screen' | 'card' | 'sheet' | 'dialog' | 'listInsert' | 'toast' | 'countUp';

export const MOTION_MS: Record<MotionKind, number> = {
  screen: MOTION.base,
  card: MOTION.base,
  sheet: MOTION.slow,
  dialog: MOTION.base,
  listInsert: MOTION.fast,
  toast: MOTION.fast,
  countUp: MOTION.countUp,
};

/** Duration for `kind`, or 0 when the user asked for reduced motion. */
export function motionDuration(kind: MotionKind, reduced: boolean): number {
  return reduced ? 0 : MOTION_MS[kind];
}

/** Value after `elapsed` ms of a count-up from 0 to `target` (linear, clamped). */
export function countUpValue(target: number, elapsed: number, duration: number): number {
  if (duration <= 0 || elapsed >= duration) return target;
  if (elapsed <= 0) return 0;
  return Math.round((target * elapsed) / duration);
}
