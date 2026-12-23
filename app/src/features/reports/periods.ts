/** Form cycles (D59: weekly and annual are real cycles, D32/D39). */
export const CYCLES = ['weekly', 'monthly', 'quarterly', 'biannual', 'annual'] as const;
export type Cycle = (typeof CYCLES)[number];

type PeriodLike = { label: string; year: number; number: number };

/** Short period name for the period dropdown: Sabbath 7 Mar, Mar, Q4, H1, 2026 (the year has its own dropdown, except for annual). */
export function periodShort(cycle: string | undefined, period: PeriodLike): string {
  if (cycle === 'quarterly') return `Q${period.number}`;
  if (cycle === 'biannual') return `H${period.number}`;
  if (cycle === 'monthly') return new Date(period.year, period.number - 1, 1).toLocaleDateString('en-GB', { month: 'short' });
  if (cycle === 'weekly') return period.label.replace(/\s+\d{4}$/, '');
  if (cycle === 'annual') return String(period.year);
  return period.label;
}

/** i18n key for the period dropdown's label. */
export function periodLabelKey(cycle: string | undefined): string {
  if (cycle === 'weekly') return 'reports.filter_week';
  if (cycle === 'quarterly') return 'reports.filter_quarter';
  if (cycle === 'monthly') return 'reports.filter_month';
  if (cycle === 'biannual') return 'reports.filter_half';
  if (cycle === 'annual') return 'reports.filter_year_cycle';
  return 'reports.filter_period';
}
