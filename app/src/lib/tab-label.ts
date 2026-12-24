/** Phone tab bar label sizing: shrink to fit down to a floor, then wrap to two lines (no truncation). */
export const TAB_FONT_MAX = 11;
export const TAB_FONT_MIN = 10;
/** Average glyph width as a fraction of the font size (semi-bold UI font, conservative). */
const GLYPH_EM = 0.58;
const SLOT_PADDING = 4;

export type TabLabelFit = { fontSize: number; lines: 1 | 2 };

export function tabLabelFit(label: string, slotWidth: number): TabLabelFit {
  const usable = Math.max(0, slotWidth - SLOT_PADDING * 2);
  const length = Math.max(1, label.length);
  const fitting = Math.floor(usable / (GLYPH_EM * length));
  if (fitting >= TAB_FONT_MAX) return { fontSize: TAB_FONT_MAX, lines: 1 };
  if (fitting >= TAB_FONT_MIN) return { fontSize: fitting, lines: 1 };
  return { fontSize: TAB_FONT_MIN, lines: 2 };
}

/**
 * A label that must wrap and has a word longer than one line gets a soft hyphen in the middle of that
 * word, so it breaks as "Announ-cements" instead of being cut mid-letter. The wording is unchanged.
 */
export function tabLabelBreaks(label: string, slotWidth: number, fontSize: number): string {
  const perLine = Math.max(1, Math.floor(Math.max(0, slotWidth - SLOT_PADDING * 2) / (GLYPH_EM * 1.07 * fontSize)));
  return label
    .split(' ')
    .map((w) => (w.length > perLine ? `${w.slice(0, Math.ceil(w.length / 2))}\u00AD${w.slice(Math.ceil(w.length / 2))}` : w))
    .join(' ');
}
