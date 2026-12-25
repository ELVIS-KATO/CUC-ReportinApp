/**
 * Round 5 (R5-2, R5-8, R5-10): the column floor splits where the PDF's ColumnFit::longestWord does, a soft hyphen fits with its
 * hyphen drawn where the line breaks, and the sign-off confirmation shows the instant in the conference's time zone.
 */
import { describe, expect, it } from 'vitest';

import { confirmationText } from '../src/features/forms/signOff';
import { dejavuEm, minWidthPx, ptToPx, wrapRuns } from '../src/features/forms/paper/layout';
import { formatDateTime } from '../src/lib/format';

const PX = 12;
const floor = (word: string, bold = false) => Math.ceil(dejavuEm(word, bold) * PX) + ptToPx(7);

describe('R5-2 minWidthPx splits as ColumnFit::longestWord', () => {
  it('floors a hyphenated compound at its widest piece, the part after the hyphen', () => {
    expect(minWidthPx(['church-based/government'], PX)).toBe(floor('based/government'));
    expect(minWidthPx(['Scholar-ships'], PX)).toBe(floor('Scholar-'));
  });

  it('holds a no-break space whole and breaks at an ordinary space', () => {
    expect(minWidthPx(['Shs\u00A0500,000'], PX)).toBe(floor('Shs\u00A0500,000'));
    expect(minWidthPx(['Number of'], PX)).toBe(floor('Number'));
  });

  it('holds a figure whole, a minus sign included', () => {
    expect(minWidthPx(['-12.5%'], PX)).toBe(floor('-12.5%'));
  });
});

describe('R5-8 a soft hyphen fits with the hyphen drawn where the line breaks', () => {
  it('moves a piece whose hyphen does not fit to the next line, and draws the hyphen there', () => {
    const w = dejavuEm('aaa Steward', false) * PX + 1;
    const lines = wrapRuns([{ text: 'aaa Steward\u00ADship', px: PX }], w).map((l) => l.map((r) => r.text).join(''));
    expect(lines[0]).toBe('aaa');
    const broken = wrapRuns([{ text: 'Steward\u00ADship', px: PX }], dejavuEm('Steward', false) * PX + dejavuEm('-', false) * PX + 0.5).map((l) => l.map((r) => r.text).join(''));
    expect(broken).toEqual(['Steward-', 'ship']);
  });
});

describe('R5-10 the sign-off date in the conference time zone', () => {
  const at = '2026-12-25T02:14:28+00:00';

  it('shows 05:14 on the 25th for a send at 02:14 UTC in Africa/Kampala, not the UTC date', () => {
    const text = confirmationText({ name: 'Pr. Kato', at }, (iso) => formatDateTime(iso, 'en', 'Africa/Kampala'));
    expect(text).toContain('25');
    expect(text).toContain('05:14');
    expect(text).not.toContain('2026-12-24');
  });

  it('keeps the date part of the text without a formatter', () => {
    expect(confirmationText({ at: '2026-12-02' })).toBe('2026-12-02');
  });
});
