/** Date helpers. Luganda has no ICU locale on most devices, so it formats as English; English is en-GB (24 h). */
const localeFor = (lang?: string) => (lang === 'lg' || lang === 'en' || !lang ? 'en-GB' : lang);

/** "23 Dec 2026, 14:05" from an ISO timestamp; returns the input if it is not a date. */
export function formatDateTime(iso: string | null | undefined, lang?: string): string {
  if (!iso) return '';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return iso;
  return d.toLocaleString(localeFor(lang), { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', hour12: false });
}
