/** Pure scaling helpers for ChartCard (no React Native imports, so they are unit-testable). */

/**
 * Vertical range for one line series: its own min..max padded by 15% of the spread, never
 * below 0 for non-negative data, and never zero-height (a flat series sits mid-chart).
 */
export function lineRange(vals: number[]): { lo: number; hi: number } {
  if (vals.length === 0) return { lo: 0, hi: 1 };
  const min = Math.min(...vals);
  const max = Math.max(...vals);
  if (max === min) {
    const pad = Math.max(1, Math.abs(max) * 0.5);
    return { lo: min >= 0 ? Math.max(0, min - pad) : min - pad, hi: max + pad };
  }
  const pad = (max - min) * 0.15;
  return { lo: min >= 0 ? Math.max(0, min - pad) : min - pad, hi: max + pad };
}
