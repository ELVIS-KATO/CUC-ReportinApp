/**
 * Pure calendar helpers for the date and period pickers. Dates are plain `YYYY-MM-DD`
 * strings; arithmetic runs in UTC so the device zone never shifts a day. "Today" is
 * computed in the conference time zone from settings (never the device zone).
 */
export const ISO_DATE = /^\d{4}-\d{2}-\d{2}$/;

export type Ymd = { year: number; month: number; day: number };
/** 0 = Sunday ... 6 = Saturday. */
export type WeekDay = 0 | 1 | 2 | 3 | 4 | 5 | 6;

export function isIsoDate(value: string): boolean {
  if (!ISO_DATE.test(value)) return false;
  const d = new Date(`${value}T00:00:00Z`);
  return !Number.isNaN(d.getTime()) && d.toISOString().slice(0, 10) === value;
}

/** Today as `Y-m-d` in a given time zone (the conference's), by the device clock. */
export function todayIn(timeZone: string, now: Date = new Date()): string {
  try {
    const parts = new Intl.DateTimeFormat('en-US', { timeZone, year: 'numeric', month: 'numeric', day: 'numeric' }).formatToParts(now);
    const get = (type: string) => Number(parts.find((p) => p.type === type)?.value);
    const y = get('year');
    const m = get('month');
    const d = get('day');
    if (Number.isInteger(y) && Number.isInteger(m) && Number.isInteger(d) && y > 0) return toIso({ year: y, month: m, day: d });
  } catch {
    // unknown zone: fall through to UTC
  }
  return now.toISOString().slice(0, 10);
}

export function parseIso(value: string): Ymd | null {
  if (!isIsoDate(value)) return null;
  return { year: Number(value.slice(0, 4)), month: Number(value.slice(5, 7)), day: Number(value.slice(8, 10)) };
}

const pad = (n: number, width = 2) => String(n).padStart(width, '0');

export function toIso({ year, month, day }: Ymd): string {
  return `${pad(year, 4)}-${pad(month)}-${pad(day)}`;
}

function utc(year: number, month: number, day: number): Date {
  const d = new Date(0);
  d.setUTCFullYear(year, month - 1, day);
  return d;
}

function fromUtc(d: Date): Ymd {
  return { year: d.getUTCFullYear(), month: d.getUTCMonth() + 1, day: d.getUTCDate() };
}

export function addDays(iso: string, days: number): string {
  const p = parseIso(iso);
  if (!p) return iso;
  const d = utc(p.year, p.month, p.day);
  d.setUTCDate(d.getUTCDate() + days);
  return toIso(fromUtc(d));
}

/** Add whole months to a (year, month) pair; month is 1..12 in and out. */
export function addMonths(year: number, month: number, delta: number): { year: number; month: number } {
  const index = year * 12 + (month - 1) + delta;
  return { year: Math.floor(index / 12), month: (((index % 12) + 12) % 12) + 1 };
}

export function daysInMonth(year: number, month: number): number {
  return fromUtc(utc(year, month + 1, 0)).day;
}

export function weekdayOf(iso: string): WeekDay {
  const p = parseIso(iso);
  if (!p) return 0;
  return utc(p.year, p.month, p.day).getUTCDay() as WeekDay;
}

/** Week start from the calendar setting ('sunday' | 'monday' | ...); unknown values mean Sunday. */
export function weekStartIndex(setting: string): WeekDay {
  const names = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];
  const i = names.indexOf(setting.toLowerCase());
  return (i < 0 ? 0 : i) as WeekDay;
}

/** Weekday numbers in display order for a given week start, e.g. Monday -> [1,2,3,4,5,6,0]. */
export function weekdayOrder(weekStart: WeekDay): WeekDay[] {
  return Array.from({ length: 7 }, (_, i) => ((weekStart + i) % 7) as WeekDay);
}

export type DayCell = { iso: string; day: number; inMonth: boolean };

/**
 * The month as full weeks (always 6 rows of 7 would jump in height, so only the weeks the month needs:
 * 4 to 6 rows). Leading and trailing cells belong to the neighbouring months (`inMonth: false`).
 */
export function monthGrid(year: number, month: number, weekStart: WeekDay = 0): DayCell[][] {
  const first = toIso({ year, month, day: 1 });
  const lead = (weekdayOf(first) - weekStart + 7) % 7;
  const total = Math.ceil((lead + daysInMonth(year, month)) / 7) * 7;
  const rows: DayCell[][] = [];
  for (let i = 0; i < total; i += 7) {
    rows.push(
      Array.from({ length: 7 }, (_, j) => {
        const iso = addDays(first, i + j - lead);
        const p = parseIso(iso) as Ymd;
        return { iso, day: p.day, inMonth: p.month === month && p.year === year };
      }),
    );
  }
  return rows;
}

export type DateLimits = { min?: string; max?: string };

/** A date outside min/max (both inclusive) cannot be picked. */
export function isDateDisabled(iso: string, { min, max }: DateLimits): boolean {
  if (min && iso < min) return true;
  if (max && iso > max) return true;
  return false;
}

/** Pull a date inside min/max; returns the date unchanged when it already fits. */
export function clampDate(iso: string, { min, max }: DateLimits): string {
  if (min && iso < min) return min;
  if (max && iso > max) return max;
  return iso;
}

/** The (year, month) a calendar opens on: the value, else today, kept within the limits. */
export function openingMonth(value: string, today: string, limits: DateLimits): { year: number; month: number } {
  const base = isIsoDate(value) ? value : today;
  const p = parseIso(clampDate(base, limits)) as Ymd;
  return { year: p.year, month: p.month };
}

/**
 * Keyboard move inside the day grid: arrows, Home/End (week), PageUp/PageDown (month). Returns the
 * new date, or null for a key that does not move. Disabled days are skipped in the same direction
 * (up to a year) and the original date is kept when nothing is allowed.
 */
export function moveFocusDate(iso: string, key: string, limits: DateLimits, weekStart: WeekDay = 0): string | null {
  const dayInWeek = (weekdayOf(iso) - weekStart + 7) % 7;
  const step: Record<string, number> = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7, Home: -dayInWeek, End: 6 - dayInWeek };
  let next: string;
  if (key === 'PageUp' || key === 'PageDown') {
    const p = parseIso(iso) as Ymd;
    const m = addMonths(p.year, p.month, key === 'PageUp' ? -1 : 1);
    next = toIso({ ...m, day: Math.min(p.day, daysInMonth(m.year, m.month)) });
    return isDateDisabled(next, limits) ? clampDate(next, limits) : next;
  }
  if (!(key in step)) return null;
  const delta = step[key] as number;
  if (delta === 0) return iso;
  next = addDays(iso, delta);
  const dir = delta < 0 ? -1 : 1;
  for (let i = 0; i < 366 && isDateDisabled(next, limits); i += 1) next = addDays(next, dir);
  return isDateDisabled(next, limits) ? iso : next;
}

const localeCache = new Map<string, string>();

/** A locale Intl knows; Luganda and other unsupported codes fall back to English (never machine-translated). */
export function safeLocale(language: string): string {
  if (language === 'en') return 'en-GB'; // day before month, like the rest of the app
  const hit = localeCache.get(language);
  if (hit) return hit;
  let found = 'en';
  try {
    if (Intl.DateTimeFormat.supportedLocalesOf([language]).length > 0) found = language;
  } catch {
    found = 'en';
  }
  localeCache.set(language, found);
  return found;
}

const formatCache = new Map<string, Intl.DateTimeFormat>();

/** One Intl.DateTimeFormat per language and option set: building them is slow on Hermes. */
function fmt(language: string, key: string, options: Intl.DateTimeFormatOptions): Intl.DateTimeFormat {
  const id = `${language}|${key}`;
  let f = formatCache.get(id);
  if (!f) {
    f = new Intl.DateTimeFormat(safeLocale(language), { ...options, timeZone: 'UTC' });
    formatCache.set(id, f);
  }
  return f;
}

/** "March 2026" for the calendar header. */
export function monthTitle(year: number, month: number, language = 'en'): string {
  return fmt(language, 'month', { month: 'long', year: 'numeric' }).format(utc(year, month, 1));
}

/** Short weekday names in display order, e.g. Sun Mon ... for a Sunday week start. */
export function weekdayLabels(weekStart: WeekDay, language = 'en', width: 'short' | 'narrow' = 'short'): string[] {
  const f = fmt(language, `weekday-${width}`, { weekday: width });
  // 2023-01-01 was a Sunday
  return weekdayOrder(weekStart).map((d) => f.format(utc(2023, 1, 1 + d)));
}

/** "Saturday 7 March 2026" for a screen reader or a selected-date line. */
export function longDate(iso: string, language = 'en'): string {
  const p = parseIso(iso);
  if (!p) return iso;
  return fmt(language, 'long', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }).format(utc(p.year, p.month, p.day));
}

/** "7 Mar 2026". */
export function shortDate(iso: string, language = 'en'): string {
  const p = parseIso(iso);
  if (!p) return iso;
  return fmt(language, 'short', { day: 'numeric', month: 'short', year: 'numeric' }).format(utc(p.year, p.month, p.day));
}
