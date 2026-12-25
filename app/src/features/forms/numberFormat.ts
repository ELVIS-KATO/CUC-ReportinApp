/**
 * Thousand separators for numbers shown while reading (not while typing). The stored value is always the plain number;
 * this only changes what a resting input or a read-only figure shows. Luganda has no ICU locale on most devices, so it
 * groups as English (as `format.ts`).
 */
const localeFor = (lang?: string) => (lang === 'lg' || lang === 'en' || !lang ? 'en-GB' : lang);

const separators = new Map<string, string>();

/** The group separator of the locale ("," for English, a no-break space for some others). */
function groupSeparator(lang?: string): string {
  const locale = localeFor(lang);
  let sep = separators.get(locale);
  if (sep === undefined) {
    try {
      sep = new Intl.NumberFormat(locale).formatToParts(1_000_000).find((p) => p.type === 'group')?.value ?? ',';
    } catch {
      sep = ',';
    }
    separators.set(locale, sep);
  }
  return sep;
}

const PLAIN = /^(-?)(\d+)(\.\d+)?(%?)$/;

/**
 * "5150000" becomes "5,150,000"; "-1234.50" becomes "-1,234.50"; a trailing "%" is kept. Digits after the point are
 * never rounded or dropped. Anything that is not a plain number ("2026-11", "Masuliita", "12.", "") comes back as it is.
 */
export function groupDigits(raw: string | number | null | undefined, lang?: string): string {
  if (raw === null || raw === undefined) return '';
  const text = String(raw);
  const m = PLAIN.exec(text);
  if (!m) return text;
  const [, sign, int, frac = '', pct] = m;
  const grouped = int.replace(/\B(?=(\d{3})+(?!\d))/g, groupSeparator(lang));
  return `${sign}${grouped}${frac}${pct}`;
}
