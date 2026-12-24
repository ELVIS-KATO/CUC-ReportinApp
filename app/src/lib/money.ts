import type { Currency } from './config';

/**
 * The one money formatter. Every amount shown in the app goes through here, using the
 * organisation's currency (code, symbol, decimals) from `GET /config`.
 */
export function formatAmount(value: number, decimals = 0): string {
  return value.toLocaleString('en-US', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
}

/** "CODE 1,234" (default) or "SYMBOL 1,234" with `style: 'symbol'`. Plain number when the currency is unknown. */
export function formatMoney(
  value: number | null | undefined,
  currency: Currency,
  options: { style?: 'code' | 'symbol' } = {},
): string {
  if (value == null || Number.isNaN(value)) return '—';
  const n = formatAmount(value, currency.decimals);
  const prefix = options.style === 'symbol' ? currency.symbol || currency.code : currency.code;
  return prefix ? `${prefix} ${n}` : n;
}

/** Millions with one decimal, for chart axes: 2,500,000 -> 2.5 (money amounts only). */
export function toMillions(value: number): number {
  return Math.round(value / 100_000) / 10;
}

export const MILLION = 1_000_000;
