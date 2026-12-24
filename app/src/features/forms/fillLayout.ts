/**
 * Fill-screen layout rules (L115). Pure, so Vitest can check them.
 * Below 900 px (the existing stepper breakpoint) the screen shows one section at a time with a
 * sticky header and a fixed Back / Next bar. On a phone (below 768 px) inputs are at least 48 px
 * high with 16 px text, so iOS does not zoom on focus.
 */
import { Breakpoint } from '../../constants/theme';

export const STEPPER_BREAKPOINT = 900;

export type FillLayout = {
  /** One section at a time. */
  stepper: boolean;
  /** Sticky header (stepper + progress) and fixed Back / Next bar. */
  fixedChrome: boolean;
  inputMinHeight: number;
  inputFontSize: number;
};

export function fillLayout(width: number): FillLayout {
  const stepper = width < STEPPER_BREAKPOINT;
  const phone = width < Breakpoint.tablet;
  return {
    stepper,
    fixedChrome: phone,
    inputMinHeight: phone ? 48 : 44,
    inputFontSize: 16,
  };
}

/** Bottom padding of the fixed bar: the device inset, never below 12 px. */
export function bottomBarPadding(insetBottom: number): number {
  return Math.max(12, Math.round(insetBottom));
}

/** Overall progress over the visible sections only. */
export function overallPercent(parts: readonly { done: number; total: number }[]): number {
  const done = parts.reduce((a, p) => a + p.done, 0);
  const total = parts.reduce((a, p) => a + p.total, 0);
  return total > 0 ? Math.round((done / total) * 100) : 0;
}

/** Index of the section to show after sections appear or disappear (clamped). */
export function clampSection(index: number, count: number): number {
  return Math.max(0, Math.min(index, Math.max(0, count - 1)));
}
