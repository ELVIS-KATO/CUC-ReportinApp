/**
 * L129 and 8.3a: the paper view's metrics follow the PDF's, measured pt for pt (PDF against app, round 5): a dotted row is as
 * tall as the PDF's, text is wrapped with DejaVu Sans's advances so a cell breaks where the PDF breaks it, a narrative breaks
 * between its ruled lines, the sign-off takes the run of lines with it. Numbers in the expectations come from the PDFs.
 */
import { describe, expect, it } from 'vitest';

import { INTER_BOLD, INTER_REGULAR } from '../src/features/forms/paper/glyphs';
import {
  CELL_PAD_Y, CLOSING_RULE_PX, PAGE_SLACK_PX, buildUnits, dejavuEm, dottedCellPx, paginate, ptToPx, spacingEm, titleBlockRows, wrapLike,
  type PaperUnit,
} from '../src/features/forms/paper/layout';
import type { PaperBlock, PaperModel, PaperRow } from '../src/features/forms/paper/types';

const pt = (px: number) => (px * 72) / 96;

describe('row heights as the PDF', () => {
  it('a one-line row at 8 pt is 1.6 f + 3.6 pt, as the PDF', () => {
    const line = ptToPx(8) * 1.6;
    const row = line + 2 * CELL_PAD_Y + 1; // the 1 px rule
    expect(pt(row)).toBeCloseTo(8 * 1.6 + 3.6, 0);
    expect(Math.abs(pt(row) - (8 * 1.6 + 3.6))).toBeLessThan(0.1);
  });

  it('a dotted row at 8 pt is 16.1 pt, the PDF measured; it was 13.5 pt when the padding was left out', () => {
    const row = dottedCellPx(8) + 2 * CELL_PAD_Y + 1;
    expect(pt(row)).toBeGreaterThan(16.0);
    expect(pt(row)).toBeLessThan(16.3);
  });

  it('the dotted height is round(0.55 f, 1) mm, not rounded to whole px', () => {
    expect(dottedCellPx(10)).toBeCloseTo(5.5 * (96 / 25.4), 5);
    expect(dottedCellPx(8)).toBeCloseTo(4.4 * (96 / 25.4), 5);
  });
});

describe('DejaVu Sans widths', () => {
  it('an ASCII text takes the font advances, a capital letter wider in Inter gets a negative spacing', () => {
    expect(dejavuEm('NAKIKUNGUBE', false)).toBeCloseTo(7.344, 2);
    expect(spacingEm('NAKIKUNGUBE', false)).toBeLessThan(0.005);
    expect(spacingEm('followers', false)).toBeGreaterThan(0.01);
  });

  it('Inter plus the spacing takes the width DejaVu takes, for any text', () => {
    const inter = (text: string, bold: boolean) => [...text].reduce((a, ch) => a + (bold ? INTER_BOLD : INTER_REGULAR)[ch.charCodeAt(0) - 32] / 1000, 0);
    for (const [text, bold] of [['Churches that Submitted Sabbath School Reports', false], ['Month 1 Tithe Remitted to CUC', true], ['1,950,000', false]] as const) {
      expect(inter(text, bold) + spacingEm(text, bold) * text.length).toBeCloseTo(dejavuEm(text, bold), 2);
    }
  });

  it('text with no letters of its own keeps the average spacing', () => {
    expect(spacingEm('', false)).toBeGreaterThan(0);
    expect(spacingEm(null, true)).toBeGreaterThan(spacingEm(null, false));
  });
});

describe('cells break where the PDF breaks them (8.3a, 8.4)', () => {
  const px8 = ptToPx(8);
  it('"NAKIKUNGUBE" fits the 65.6 pt name column on one line at 8 pt (it wrapped in the app before)', () => {
    const inner = ptToPx(65.6) - ptToPx(5.1);
    expect(wrapLike('NAKIKUNGUBE', inner, px8)).toBe('NAKIKUNGUBE');
    expect(wrapLike('NAMAYUMBA B', inner, px8)).toBe('NAMAYUMBA B');
  });

  it('a header word wider than a 23 pt column breaks at letters, as the PDF: "Pre vio us Qua rter Tot al Rec eiv ed" (church_tithe_q)', () => {
    const inner = ptToPx(23.04) - ptToPx(5.1);
    expect(wrapLike('Previous Quarter Total Received', inner, px8, true).split('\n')).toEqual(['Pre', 'vio', 'us', 'Qua', 'rter', 'Tot', 'al', 'Rec', 'eiv', 'ed']);
  });

  it('a label 0.2 pt wider than the cell wraps, as the PDF does (sabbath_school_q row 4)', () => {
    // 0.5 px less than the cell's inner width: the PDF's cell is 0.2 pt (0.27 px) narrower than the column share and its glyph advances round up, which wraps this 0.2 pt overflow.
    const inner = ptToPx(253.5) - ptToPx(5.1) - 0.5;
    expect(wrapLike('Churches that Submitted Sabbath School Reports', inner, ptToPx(10))).toBe('Churches that Submitted Sabbath School\nReports');
    expect(wrapLike('Churches that Did Not Submit Reports', inner, ptToPx(10))).toBe('Churches that Did Not Submit Reports');
  });

  it('keeps the text and its own line breaks', () => {
    expect(wrapLike('A\nB C', 500, px8)).toBe('A\nB C');
    expect(wrapLike('', 100, px8)).toBe('');
    expect(wrapLike('word', 0, px8)).toBe('word');
  });
});

describe('the title block as the PDF table', () => {
  it('takes three to a row, each column as wide as its widest item, filling the row', () => {
    const items = [
      { label: 'QUARTER / YEAR', value: 'Q4 2026' }, { label: 'DISTRICT', value: 'Najjanankumbi' }, { label: 'SUBMITTED BY', value: 'Pr. Johnson Kasirye' },
      { label: 'A', value: null },
    ];
    const rows = titleBlockRows(items, ptToPx(10));
    expect(rows.map((r) => r.length)).toEqual([3, 1]);
    expect(rows[0].reduce((a, c) => a + c.percent, 0)).toBeCloseTo(100, 5);
    expect(rows[0][2].percent).toBeGreaterThan(rows[0][0].percent); // the longest value gets the most room, never a flat 33.3 %
  });
});

describe('narrative and sign-off as the PDF', () => {
  const page: PaperModel['page'] = { size: 'A4', orientation: 'landscape', margins_mm: { top: 18, right: 14, bottom: 18, left: 14 }, font_pt: 8 } as PaperModel['page'];
  const narrative: PaperBlock = { kind: 'narrative', label: 'Remarks', text: null, lines: 3 } as PaperBlock;
  const signOff: PaperBlock = { kind: 'sign_off', entries: [{ label: 'Signature', name: null, at: null }] } as PaperBlock;

  it('a narrative is a label and one unit per ruled line, so the page can break between them', () => {
    const units = buildUnits({ blocks: [narrative], warnings: [], page });
    expect(units.map((u) => u.kind)).toEqual(['head', 'narrative', 'ruled_line', 'ruled_line', 'ruled_line']);
    expect((units[1] as { ruled?: number }).ruled).toBe(3);
    expect((units[4] as { last: boolean }).last).toBe(true);
  });

  it('without the page it stays one unit', () => {
    expect(buildUnits({ blocks: [narrative], warnings: [] }).map((u) => u.kind)).toEqual(['head', 'narrative']);
  });

  it('the sign-off takes the whole run of ruled lines to its page and leaves the label (land_q: label on page 3, lines and signature on page 4)', () => {
    const units = buildUnits({ blocks: [narrative, signOff], warnings: [], page });
    const h = (u: PaperUnit) => ({ head: 100, narrative: 16, ruled_line: 15, sign_off: 20 } as Record<string, number>)[u.kind] ?? 0;
    const pages = paginate(units, units.map(h), 100 + 16 + 15 + 10);
    expect(pages.map((p) => p.units.map((i) => units[i].kind))).toEqual([['head', 'narrative'], ['ruled_line', 'ruled_line', 'ruled_line', 'sign_off']]);
  });

  it('a narrative with no sign-off breaks between its lines (sabbath_school_q: one line of three fits, the rest go on)', () => {
    const units = buildUnits({ blocks: [narrative], warnings: [], page });
    const h = (u: PaperUnit) => ({ head: 100, narrative: 16, ruled_line: 15 } as Record<string, number>)[u.kind] ?? 0;
    const pages = paginate(units, units.map(h), 100 + 16 + 15 + 2);
    expect(pages.map((p) => p.units.length)).toEqual([3, 2]);
  });
});

describe('a table row and the rule that closes its table', () => {
  const row = (i: number): PaperRow => ({ kind: 'data', cells: [{ kind: 'value', text: String(i) }] });
  it('a last row that fits only without its 1 px closing rule goes to the next page, as the PDF (district_monthly)', () => {
    const block = { kind: 'table', columns: [{ key: 'a', label: 'A', width: 1, align: 'left' }], header_rows: [], rows: [row(1), row(2), row(3), row(4)], totals: null } as PaperBlock;
    const units: PaperUnit[] = buildUnits({ blocks: [block], warnings: [] });
    const h = units.map((u) => (u.kind === 'head' ? 0 : 20));
    const room = 4 * 20 + PAGE_SLACK_PX; // four rows exactly, but not with the rule
    const rowsOn = (height: number) => paginate(units, h, height).map((p) => p.units.filter((i) => units[i].kind === 'table_row').length);
    expect(rowsOn(room)).toEqual([3, 1]);
    expect(rowsOn(room + CLOSING_RULE_PX)).toEqual([4]);
  });
});
