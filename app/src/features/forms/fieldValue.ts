/**
 * Pure value rules for the v2 field types (L107): what a control accepts, what it stores and the
 * message key for a refused value. The server checks the same things again; these give instant
 * feedback only.
 */
import type { FieldDef, Label } from './types';

/** Longest text of a label, for sizing decisions (kept free of i18n so it stays testable). */
function labelLength(l: Label | undefined): number {
  if (!l) return 0;
  if (typeof l === 'string') return l.length;
  return Math.max((l.en ?? '').length, (l.lg ?? '').length);
}

export type FieldIssue = { key: string; params?: Record<string, unknown> };

/** The client-only `choice` of older drafts is `single_choice` (L107). */
export function normType(type: string | undefined): string {
  return type === 'choice' ? 'single_choice' : type ?? 'text';
}

/** Types that show no answer control. */
export function isAnswerless(type: string | undefined): boolean {
  return type === 'heading' || type === 'blank' || type === 'static_text';
}

export function blankValue(v: unknown): boolean {
  return v === null || v === undefined || v === '' || (Array.isArray(v) && v.length === 0);
}

// ---- month (stored YYYY-MM) ----

const MONTH_RE = /^(\d{4})-(0[1-9]|1[0-2])$/;

export function isMonth(value: unknown): boolean {
  return typeof value === 'string' && MONTH_RE.test(value);
}

/** Typing helper: digits only, a dash after the year ("202601" becomes "2026-01"), at most 7 characters. */
export function maskMonth(text: string): string {
  const digits = text.replace(/\D/g, '').slice(0, 6);
  return digits.length > 4 ? `${digits.slice(0, 4)}-${digits.slice(4)}` : digits;
}

// ---- rating ----

export function ratingScale(field: Pick<FieldDef, 'min' | 'max' | 'step'>): number[] {
  const min = field.min ?? 1;
  const max = field.max ?? 5;
  const step = field.step && field.step > 0 ? field.step : 1;
  const out: number[] = [];
  for (let v = min; v <= max + 1e-9 && out.length < 50; v += step) out.push(Math.round(v * 1e6) / 1e6);
  return out;
}

/** A joined bar fits up to five points on a 390 px phone; more points wrap as pills so each stays tappable. */
export function ratingMode(points: number): 'joined' | 'pills' {
  return points <= 5 ? 'joined' : 'pills';
}

// ---- choices ----

/** Segmented bar for up to four short options, the searchable list otherwise. */
export function choiceMode(options: readonly { label: Label }[] | undefined): 'segmented' | 'combobox' {
  const list = options ?? [];
  if (list.length === 0 || list.length > 4) return 'combobox';
  const short = list.every((o) => labelLength(o.label) <= 14);
  return short ? 'segmented' : 'combobox';
}

export function toggleOption(current: unknown, value: string): string[] {
  const list = Array.isArray(current) ? current.map(String) : [];
  return list.includes(value) ? list.filter((v) => v !== value) : [...list, value];
}

/** Stored order follows the definition's option order, so the same ticks always give the same array. */
export function orderedSelection(options: readonly { value: string }[] | undefined, selected: readonly string[]): string[] {
  const order = (options ?? []).map((o) => o.value);
  return [...selected].sort((a, b) => order.indexOf(a) - order.indexOf(b));
}

// ---- validation ----

/** First problem with a value, as an i18n key under `forms.`, or null. A blank value is never an issue here (required is checked elsewhere). */
export function fieldIssue(field: FieldDef, value: unknown): FieldIssue | null {
  if (blankValue(value)) return null;
  const type = normType(field.type);
  const values = (field.options ?? []).map((o) => o.value);
  switch (type) {
    case 'single_choice':
      return values.includes(String(value)) ? null : { key: 'forms.err_option' };
    case 'multi_choice':
    case 'checkbox_group': {
      if (!Array.isArray(value)) return { key: 'forms.err_option' };
      return value.every((v) => values.includes(String(v))) ? null : { key: 'forms.err_option' };
    }
    case 'month':
      return isMonth(value) ? null : { key: 'forms.err_month' };
    case 'rating': {
      const n = Number(value);
      if (Number.isNaN(n) || !ratingScale(field).includes(n)) {
        return { key: 'forms.err_rating', params: { min: field.min ?? 1, max: field.max ?? 5 } };
      }
      return null;
    }
    case 'integer':
    case 'decimal':
    case 'percent':
    case 'currency': {
      const n = Number(value);
      if (Number.isNaN(n)) return { key: 'forms.err_number' };
      if (type === 'integer' && !Number.isInteger(n)) return { key: 'forms.err_integer' };
      if (field.min !== undefined && n < field.min) return { key: 'forms.err_min', params: { min: field.min } };
      if (field.max !== undefined && n > field.max) return { key: 'forms.err_max', params: { max: field.max } };
      if (field.zero === 'not_allowed' && n === 0) return { key: 'forms.err_zero' };
      return null;
    }
    default:
      return null;
  }
}

// ---- numbers as the paper prints them ----

/** Rounds half away from zero to `places`, as PHP's round() does (the scaled value is first trimmed to 15 significant digits). */
export function roundHalfAway(n: number, places: number): number {
  const f = 10 ** places;
  const scaled = Number((Math.abs(n) * f).toPrecision(15)); // 1.005 * 100 is 100.49999999999999: trim before rounding
  return (Math.sign(n) * Math.round(scaled)) / f;
}

/** The places a number prints with: the definition's `decimals` (0 to 6), else the default. */
export function printDecimals(field: Pick<FieldDef, 'decimals'>, fallback: number): number {
  const d = field.decimals;
  return typeof d === 'number' && Number.isInteger(d) && d >= 0 && d <= 6 ? d : fallback;
}

/**
 * A number as the server prints it (PaperData::plain, API_CONTRACT "Phase 4 review fixes"): rounded to `decimals`,
 * trailing zeros dropped. A percent defaults to 1 place and ends with "%"; any other number to 2 places.
 */
export function printNumber(field: Pick<FieldDef, 'decimals'>, type: string, value: unknown): string | null {
  const n = typeof value === 'number' ? value : typeof value === 'string' && value.trim() !== '' ? Number(value) : NaN;
  if (!Number.isFinite(n)) return null;
  const places = printDecimals(field, type === 'percent' ? 1 : 2);
  const rounded = roundHalfAway(n, places);
  let text = Number.isInteger(rounded) ? String(rounded) : rounded.toFixed(places).replace(/0+$/, '').replace(/\.$/, '');
  if (text === '-0') text = '0';
  return type === 'percent' ? `${text}%` : text;
}
