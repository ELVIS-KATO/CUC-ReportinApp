/**
 * A reminder-day box (days before / after the due date): blank = none ([]), a whole number
 * 0 to 30 = one value, anything else = null (invalid, must be shown as an error, never saved).
 */
export function parseReminderDays(raw: string): number[] | null {
  const text = raw.trim();
  if (text === '') return [];
  if (!/^\d+$/.test(text)) return null;
  const n = Number(text);
  return n >= 0 && n <= 30 ? [n] : null;
}
