/**
 * L129: the paper view paginates by the PDF's rules (api/resources/views/reports/submission.blade.php):
 * a table header stays with its first three rows, a heading row and the row before the totals never end a
 * page, a table header repeats after a break. Heights are a fixed estimate per unit, so the page counts are
 * the same on every machine.
 */
import { describe, expect, it } from 'vitest';

import { LETTER_SPACING_EM, LEAD_ROWS, LINE_HEIGHT, buildUnits, crispQr, narrativeCharsPerLine, paginate, qrSize, tableFontPt, type PaperUnit } from '../src/features/forms/paper/layout';
import { footerLine } from '../src/features/forms/paper/text';
import type { PaperBlock, PaperCell, PaperModel, PaperRow, TableBlock } from '../src/features/forms/paper/types';

const cols = [
  { key: 'no', label: 'No.', width: 1, align: 'center' as const },
  { key: 'label', label: 'Item', width: 6, align: 'left' as const },
  { key: 'n', label: 'Number', width: 2, align: 'right' as const },
];
const cell = (text: string): PaperCell => ({ kind: 'value', text });
const data = (i: number): PaperRow => ({ kind: 'data', cells: [cell(String(i)), cell(`Item ${i}`), cell(String(i * 3))] });
const heading = (text: string): PaperRow => ({ kind: 'heading', cells: [{ kind: 'heading', text, colspan: 3 }] });
const header = [[{ text: 'No.', colspan: 1, rowspan: 1 }, { text: 'Item', colspan: 1, rowspan: 1 }, { text: 'Number', colspan: 1, rowspan: 1 }]];
const table = (rows: PaperRow[], totals = false): TableBlock => ({
  kind: 'table', columns: cols, header_rows: header, rows,
  totals: totals ? { cells: [{ kind: 'heading', text: 'TOTAL', colspan: 2 }, { kind: 'calc', text: '9' }] } : null,
});
const title = (t: string, extra: Partial<Extract<PaperBlock, { kind: 'section_title' }>> = {}): PaperBlock => ({ kind: 'section_title', letter: null, title: t, instructions: null, ...extra });

const HEIGHT: Record<string, number> = { head: 150, section_title: 34, table_header: 30, table_row: 24, table_totals: 26, line: 22, narrative: 120, note: 20, sign_off: 80, warnings_title: 16, warning: 14 };
const heightsOf = (units: PaperUnit[]) => units.map((u) => HEIGHT[u.kind] ?? 0);
const run = (blocks: PaperBlock[], room = 400) => {
  const units = buildUnits({ blocks, warnings: [] });
  return { units, pages: paginate(units, heightsOf(units), room) };
};

describe('PDF break rules in the units (L129)', () => {
  it('rows 1 and 2 keep with the next row, so the header stays with the first three rows', () => {
    const units = buildUnits({ blocks: [table([1, 2, 3, 4, 5].map(data))], warnings: [] });
    const flags = units.filter((u) => u.kind === 'table_row').map((u) => (u as { keepWithNext: boolean }).keepWithNext);
    expect(LEAD_ROWS).toBe(3);
    expect(flags).toEqual([true, true, false, false, false]);
    expect((units.find((u) => u.kind === 'table_header') as { keepWithNext: boolean }).keepWithNext).toBe(true);
  });

  it('a heading row and the row before the totals keep with what follows; the last unit of a table chains to nothing', () => {
    const units = buildUnits({ blocks: [table([data(1), data(2), data(3), heading('Hospital'), data(4), data(5)], true), title('NEXT')], warnings: [] });
    const rows = units.filter((u) => u.kind === 'table_row' || u.kind === 'table_totals') as { kind: string; keepWithNext: boolean }[];
    expect(rows.map((r) => r.keepWithNext)).toEqual([true, true, false, true, false, true, false]);
  });

  it('a short table without totals does not chain on to the next section', () => {
    const units = buildUnits({ blocks: [table([data(1), data(2)]), title('NEXT')], warnings: [] });
    const rows = units.filter((u) => u.kind === 'table_row') as { keepWithNext: boolean }[];
    expect(rows.map((r) => r.keepWithNext)).toEqual([true, false]);
  });

  it('line lists: a sub-heading and the first lines keep with the next', () => {
    const units = buildUnits({ blocks: [{ kind: 'lines', items: [{ no: null, label: 'H', value: null, heading: true }, ...[1, 2, 3, 4].map((i) => ({ no: String(i), label: `L${i}`, value: null }))] }], warnings: [] });
    const flags = units.filter((u) => u.kind === 'line').map((u) => (u as { keepWithNext: boolean }).keepWithNext);
    expect(flags).toEqual([true, true, false, false, false]); // the PDF's rows 0 and 1 (the heading is row 0)
  });

  it('the form instructions and footnote are notes with their role', () => {
    const units = buildUnits({
      blocks: [{ kind: 'note', section: null, role: 'instructions', text: 'Fill in.' }, { kind: 'note', section: null, role: 'footnote', text: 'AWR.' }],
      warnings: [],
    });
    expect(units.filter((u) => u.kind === 'note').map((u) => (u as { role?: string | null }).role)).toEqual(['instructions', 'footnote']);
  });
});

describe('pagination on fixtures (same count as the PDF)', () => {
  it('a header is never left alone at the foot of a page', () => {
    // head 150 + title 34 = 184; the header (30) and three rows (72) need 102 more: 286 fits in 300, 24-row units after do not.
    const { pages, units } = run([title('A'), table(Array.from({ length: 12 }, (_, i) => data(i + 1)))], 300);
    for (const p of pages) {
      const kinds = p.units.map((i) => units[i].kind);
      if (kinds.includes('table_header')) expect(kinds.filter((k) => k === 'table_row').length).toBeGreaterThanOrEqual(3);
    }
    // room 200: the title fits (184) but not its table header with three rows, so the title moves with them
    const tight = run([title('A'), table([1, 2, 3, 4].map(data))], 200);
    expect(tight.pages.map((p) => p.units.map((i) => tight.units[i].kind))[0]).toEqual(['head']);
  });

  it('a break repeats the header and the row before the totals goes with them', () => {
    const rows = Array.from({ length: 9 }, (_, i) => data(i + 1));
    const { pages, units } = run([title('A'), table(rows, true)], 330);
    expect(pages.length).toBeGreaterThan(1);
    const later = pages.slice(1);
    for (const p of later) expect(p.repeat.map((i) => units[i].kind)).toEqual(['table_header']);
    const last = pages[pages.length - 1];
    const kinds = last.units.map((i) => units[i].kind);
    expect(kinds[kinds.length - 1]).toBe('table_totals');
    expect(kinds[kinds.length - 2]).toBe('table_row'); // totals never alone
  });

  it('a heading row never ends a page', () => {
    const rows: PaperRow[] = [1, 2, 3, 4, 5, 6].map(data);
    rows.splice(4, 0, heading('Visits'));
    for (let room = 260; room <= 420; room += 6) {
      const { pages, units } = run([table(rows)], room);
      for (const p of pages) {
        const lastUnit = units[p.units[p.units.length - 1]];
        expect(lastUnit.kind === 'table_row' && lastUnit.row.kind === 'heading').toBe(false);
      }
    }
  });

  it('page counts for a few report shapes', () => {
    const district = [title('A. GENERAL'), table(Array.from({ length: 6 }, (_, i) => data(i + 1))), title('B. PASTORAL'), table(Array.from({ length: 30 }, (_, i) => data(i + 1)), true), { kind: 'sign_off', entries: [{ role: 'submitter', label: 'Leader', name: null, at: null }] } as PaperBlock];
    expect(run(district, 900).pages).toHaveLength(2);
    // room 600: page 2 could hold the last data row, but it goes with the totals row (and the totals never sit alone)
    const mid = run(district, 600);
    expect(mid.pages.map((p) => p.units.length)).toEqual([18, 22, 3]);
    expect(run(district, 400).pages).toHaveLength(4);
    const withBreak = [title('A'), table([data(1)]), { kind: 'page_break' } as PaperBlock, title('B'), table([data(2)])];
    expect(run(withBreak, 900).pages).toHaveLength(2);
  });
});

describe('text metrics follow the PDF font', () => {
  it('DejaVu Sans is wider than Inter: regular a little, bold more', () => {
    expect(LETTER_SPACING_EM.regular).toBeGreaterThan(0);
    expect(LETTER_SPACING_EM.bold).toBeGreaterThan(LETTER_SPACING_EM.regular);
  });
});

describe('QR in the footer (D86)', () => {
  const page = (bottom: number) => ({ page: { margins_mm: { top: 18, right: 14, bottom, left: 14 } } }) as unknown as Pick<PaperModel, 'page'>;
  it('is never smaller than 14 mm at the sheet\'s 100 % scale, whatever the margin (L134)', () => {
    const px = Math.round((14 * 96) / 25.4);
    for (const bottom of [24, 18, 14, 10]) expect(qrSize()).toBe(px);
    expect(px).toBeGreaterThanOrEqual(52);
  });

  it('the SVG is drawn with crisp edges, once, and its quiet zone (the SVG\'s own viewBox) is left alone', () => {
    const svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 29 29"><path d="M2 2h1v1H2z"/></svg>';
    const out = crispQr(svg);
    expect(out).toContain('shape-rendering="crispEdges"');
    expect(out).toContain('viewBox="0 0 29 29"');
    expect(crispQr(out)).toBe(out);
  });

  it('the footer text shows the QR link; without a QR it falls back to the verify path', () => {
    const t = (k: string, o?: Record<string, unknown>) => (k === 'paper.verify_at' ? `Verify at ${o?.url}` : k === 'paper.reference' ? 'Reference' : k);
    const footer = { reference_no: 'R1', version: null, verify: { code: 'abc', path: '/v/abc' }, edited: null, text: null };
    expect(footerLine({ footer, qr: { url: 'https://cuc.example/verify/abc', svg: '<svg/>' } }, t, 'https://app.example')).toContain('Verify at https://cuc.example/verify/abc.');
    expect(footerLine({ footer, qr: null }, t, 'https://app.example')).toContain('Verify at https://app.example/v/abc.');
  });
});

describe('corrected metrics (8.3a, L129)', () => {
  it('one line is 1.6 x the font size', () => {
    expect(LINE_HEIGHT).toBe(1.6);
  });

  it('a table prints at its own font_pt, never under 8, else at the page size', () => {
    expect(tableFontPt({ font_pt: 8 }, 10)).toBe(8);
    expect(tableFontPt({ font_pt: 9 }, 10)).toBe(9);
    expect(tableFontPt({}, 10)).toBe(10);
    expect(tableFontPt({ font_pt: 6 }, 10)).toBe(8);
    expect(tableFontPt({}, 0)).toBe(10);
  });

  it('a narrative line holds max(30, floor(body width in mm / (0.19 x f))) characters', () => {
    const bodyPx = (182 * 96) / 25.4; // A4 portrait, 14 mm margins
    expect(narrativeCharsPerLine(bodyPx, 10)).toBe(Math.floor(182 / 1.9));
    expect(narrativeCharsPerLine(100, 10)).toBe(30);
  });

  it('repeat_header false prints the header once: a later page has nothing repeated', () => {
    const rows = Array.from({ length: 14 }, (_, i) => data(i + 1));
    const once = run([{ ...table(rows), repeat_header: false }], 200);
    // page 1 holds the head, page 2 starts with the header itself; from page 3 on the header would repeat
    expect(once.pages.length).toBeGreaterThan(2);
    for (const p of once.pages) expect(p.repeat).toEqual([]);
    const repeated = run([{ ...table(rows), repeat_header: true }], 200);
    for (const p of repeated.pages.slice(2)) expect(p.repeat).toHaveLength(1);
  });

  it('the table\'s font_pt rides on the block so the unit draws with it', () => {
    const units = buildUnits({ blocks: [{ ...table([data(1)]), font_pt: 8 }], warnings: [] });
    expect((units.find((u) => u.kind === 'table_row') as { table: TableBlock }).table.font_pt).toBe(8);
  });

  it('a sign-off never starts a page alone: the last row before it moves with it', () => {
    const sign = { kind: 'sign_off', entries: [{ role: 'submitter', label: 'Leader', name: null, at: null }] } as PaperBlock;
    const blocks = [title('A'), table(Array.from({ length: 6 }, (_, i) => data(i + 1))), sign];
    // head 150 + title 34 + header 30 + 6 rows 144 = 358; the sign-off (80) does not fit in 400 beside them
    const { pages, units } = run(blocks, 400);
    const last = pages[pages.length - 1];
    const kinds = last.units.map((i) => units[i].kind);
    expect(pages).toHaveLength(2);
    expect(kinds).toEqual(['table_row', 'sign_off']);
    // and when it fits, nothing moves
    expect(run(blocks, 500).pages).toHaveLength(1);
  });

  it('a sign-off after line items takes the last item with it', () => {
    const sign = { kind: 'sign_off', entries: [{ role: 'submitter', label: 'Leader', name: null, at: null }] } as PaperBlock;
    const items = [1, 2, 3, 4, 5].map((i) => ({ no: String(i), label: `L${i}`, value: null }));
    const { pages, units } = run([{ kind: 'lines', items }, sign], 270);
    const kinds = pages[pages.length - 1].units.map((i) => units[i].kind);
    expect(kinds).toEqual(['line', 'sign_off']);
  });
});
