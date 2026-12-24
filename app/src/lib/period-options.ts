import { addDays, addMonths, daysInMonth, parseIso, safeLocale, shortDate, toIso, weekdayOf, type Ymd } from './calendar';

/**
 * Period lists for the period picker, from the conference calendar settings (fiscal year start
 * month). Pure and independent of the API: each option carries its dates, so the caller can match
 * it against the API's own period records by `start` and `end`.
 */
export type PeriodKind = 'week' | 'month' | 'quarter' | 'half' | 'year';
export const PERIOD_KINDS: readonly PeriodKind[] = ['week', 'month', 'quarter', 'half', 'year'];

export type PeriodOption = {
  /** Stable id such as `month:2026-03`, `quarter:2026-2`, `week:2026-03-07`. */
  id: string;
  kind: PeriodKind;
  /** The fiscal year (named by the calendar year it starts in) the period belongs to. */
  year: number;
  /** Month 1..12, quarter 1..4, half 1..2, week ordinal in the calendar year; 1 for a year. */
  number: number;
  /** First and last day, inclusive, as `YYYY-MM-DD`. */
  start: string;
  end: string;
};

export type FiscalSetting = { fiscalYearStartMonth: number };

const clampMonth = (m: number) => (Number.isInteger(m) && m >= 1 && m <= 12 ? m : 1);

/** Sabbath is the seventh day of the week: Saturday. */
export const SABBATH_WEEKDAY = 6;

function monthSpan(year: number, month: number, months: number): { start: string; end: string } {
  const last = addMonths(year, month, months - 1);
  return { start: toIso({ year, month, day: 1 }), end: toIso({ ...last, day: daysInMonth(last.year, last.month) }) };
}

/** Options of one kind for a fiscal year. For `week` the options are every Sabbath week that ends in that fiscal year. */
export function periodOptions(kind: PeriodKind, fiscalYear: number, setting: FiscalSetting = { fiscalYearStartMonth: 1 }): PeriodOption[] {
  const startMonth = clampMonth(setting.fiscalYearStartMonth);
  const make = (number: number, id: string, span: { start: string; end: string }): PeriodOption => ({ id, kind, year: fiscalYear, number, ...span });

  if (kind === 'year') return [make(1, `year:${fiscalYear}`, monthSpan(fiscalYear, startMonth, 12))];
  if (kind === 'half' || kind === 'quarter') {
    const size = kind === 'half' ? 6 : 3;
    return Array.from({ length: 12 / size }, (_, i) => {
      const from = addMonths(fiscalYear, startMonth, i * size);
      return make(i + 1, `${kind}:${fiscalYear}-${i + 1}`, monthSpan(from.year, from.month, size));
    });
  }
  if (kind === 'month') {
    return Array.from({ length: 12 }, (_, i) => {
      const from = addMonths(fiscalYear, startMonth, i);
      return make(from.month, `month:${toIso({ ...from, day: 1 }).slice(0, 7)}`, monthSpan(from.year, from.month, 1));
    });
  }
  const year = monthSpan(fiscalYear, startMonth, 12);
  let sabbath = year.start;
  while (weekdayOf(sabbath) !== SABBATH_WEEKDAY) sabbath = addDays(sabbath, 1);
  const weeks: PeriodOption[] = [];
  for (let n = 1; sabbath <= year.end; n += 1) {
    weeks.push(make(n, `week:${sabbath}`, { start: addDays(sabbath, -6), end: sabbath }));
    sabbath = addDays(sabbath, 7);
  }
  return weeks;
}

/** The fiscal year (named by its starting calendar year) that holds a date. */
export function fiscalYearOf(iso: string, setting: FiscalSetting = { fiscalYearStartMonth: 1 }): number {
  const p = parseIso(iso) as Ymd | null;
  if (!p) return new Date().getUTCFullYear();
  return p.month >= clampMonth(setting.fiscalYearStartMonth) ? p.year : p.year - 1;
}

/** The option of a kind that holds a date (the Sabbath week is the one ending on the next Sabbath). */
export function periodContaining(kind: PeriodKind, iso: string, setting: FiscalSetting = { fiscalYearStartMonth: 1 }): PeriodOption | null {
  const year = fiscalYearOf(iso, setting);
  const found = periodOptions(kind, year, setting).find((o) => iso >= o.start && iso <= o.end);
  if (found) return found;
  // a Sabbath week can straddle two fiscal years: the week's end decides
  if (kind === 'week') {
    const next = periodOptions('week', year + 1, setting).find((o) => iso >= o.start && iso <= o.end);
    return next ?? null;
  }
  return null;
}

/** The fiscal years offered: `back` years before and `ahead` after the current one. */
export function yearChoices(current: number, back = 5, ahead = 1): number[] {
  return Array.from({ length: back + ahead + 1 }, (_, i) => current + ahead - i);
}

type Translate = (key: string, vars?: Record<string, string | number>) => string;

/**
 * Human name of a period, in the user's language: "March 2026", "Q2 2026", "H1 2026", "2026" or
 * "Sabbath 7 Mar 2026". Month and date names follow the language (English when Intl has no locale for it);
 * the words Quarter, Half and Sabbath come from the i18n files.
 */
export function periodLabel(o: PeriodOption, language: string, t: Translate, setting: FiscalSetting = { fiscalYearStartMonth: 1 }): string {
  const loc = safeLocale(language);
  const startsInJanuary = clampMonth(setting.fiscalYearStartMonth) === 1;
  switch (o.kind) {
    case 'year':
      return startsInJanuary ? String(o.year) : t('ui.fiscal_year', { year: o.year });
    case 'half':
      return t('ui.half_label', { n: o.number, year: o.year });
    case 'quarter':
      return t('ui.quarter_label', { n: o.number, year: o.year });
    case 'month': {
      const p = parseIso(o.start) as Ymd;
      return new Intl.DateTimeFormat(loc, { month: 'long', year: 'numeric', timeZone: 'UTC' }).format(new Date(Date.UTC(p.year, p.month - 1, 1)));
    }
    case 'week':
      return t('ui.sabbath_label', { date: shortDate(o.end, language) });
  }
}
