import { describe, expect, it } from 'vitest';

import {
  buildUnits, fitColumnPercents, minWidthPx, clampOffset, clampZoom, columnPercents, contentHeight, countDotted, fitScale, fontSizes, headerColumns, marginsPx,
  narrativeRuledLines, pagePx, paginate, placeRow, printDateTime, sectionHeading, stepZoom, zoomOffset, type PaperUnit,
} from '../src/features/forms/paper/layout';
import { footerLine, metaLines, type PaperT } from '../src/features/forms/paper/text';
import type { PaperBlock, PaperModel, TableBlock } from '../src/features/forms/paper/types';

const cols = [
  { key: '_no', label: 'No.', width: 0.5, align: 'center' as const },
  { key: '_label', label: 'Indicator', width: 4, align: 'left' as const },
  { key: 'value', label: 'Number', width: 1, align: 'right' as const },
];
const val = (text: string) => ({ kind: 'value' as const, text });
const dotted = { kind: 'dotted' as const, text: null };
const table = (rows: TableBlock['rows'], totals: TableBlock['totals'] = null): TableBlock => ({
  kind: 'table', columns: cols, repeat_header: true,
  header_rows: [[{ text: 'No.', colspan: 1, rowspan: 1 }, { text: 'Indicator', colspan: 1, rowspan: 1 }, { text: 'Number', colspan: 1, rowspan: 1 }]],
  rows, totals,
});

describe('page size and scale (L110)', () => {
  it('A4 at 96 dpi is 794 x 1123 portrait and 1123 x 794 landscape', () => {
    expect(pagePx({ orientation: 'portrait' })).toEqual({ width: 794, height: 1123 });
    expect(pagePx({ orientation: 'landscape' })).toEqual({ width: 1123, height: 794 });
    expect(pagePx({ orientation: 'landscape', width_mm: 297, height_mm: 210 })).toEqual({ width: 1123, height: 794 });
  });

  it('converts margins from mm', () => {
    expect(marginsPx({ margins_mm: { top: 18, right: 14, bottom: 18, left: 14 } })).toEqual({ top: 68, right: 53, bottom: 68, left: 53 });
    expect(contentHeight({ orientation: 'portrait', margins_mm: { top: 18, right: 14, bottom: 18, left: 14 } } as never)).toBe(1123 - 136);
  });

  it('fonts: pt to px, never below 8 pt', () => {
    expect(fontSizes(10).base).toBeCloseTo(13.333, 2);
    expect(fontSizes(6).base).toBeCloseTo(10.667, 2);
    expect(fontSizes(10).small).toBeCloseTo(10.667, 2);
  });

  it('fits to width and never enlarges past 100%', () => {
    expect(fitScale(397, 794)).toBeCloseTo(0.5, 5);
    expect(fitScale(1440, 794)).toBe(1);
    expect(fitScale(0, 794)).toBe(1);
  });

  it('zoom stays between fit and 4x fit; steps are a quarter', () => {
    const fit = 0.5;
    expect(clampZoom(0.1, fit)).toBe(0.5);
    expect(clampZoom(9, fit)).toBe(2);
    expect(stepZoom(0.5, 1, fit)).toBeCloseTo(0.625, 3);
    expect(stepZoom(0.5, -1, fit)).toBe(0.5);
    expect(stepZoom(2, 1, fit)).toBe(2);
  });

  it('pan offsets keep the page covering the viewport; focus point stays put', () => {
    expect(clampOffset(50, 400, 800)).toBe(0);
    expect(clampOffset(-900, 400, 800)).toBe(-400);
    expect(clampOffset(-10, 400, 300)).toBe(0); // page smaller than the view: no offset
    // the point under x=200 stays under it when the scale doubles
    const x = zoomOffset(0, 200, 1, 2);
    expect(x).toBe(-200);
    expect((200 - x) / 2).toBe(200);
  });
});

describe('table maths', () => {
  it('column weights become percentages that add to 100', () => {
    const p = columnPercents(cols);
    expect(p.reduce((a, b) => a + b, 0)).toBeCloseTo(100, 6);
    expect(p[1]).toBeCloseTo((4 / 5.5) * 100, 6);
  });

  it('places a heading cell over the whole table and a value cell on its column', () => {
    const [h] = placeRow([{ kind: 'heading', text: 'Hospital visits', colspan: 3 }], cols);
    expect(h.colspan).toBe(3);
    expect(h.percent).toBeCloseTo(100, 6);
    const placed = placeRow([{ kind: 'heading', text: 'TOTAL', colspan: 2 }, { kind: 'calc', text: '34' }], cols);
    expect(placed.map((p) => p.start)).toEqual([0, 2]);
  });

  it('groups: a spanning header holds the second row under it; ungrouped columns span both rows', () => {
    const c = ['a', 'b', 'c', 'd'].map((key) => ({ key, label: key, width: 1, align: 'right' as const }));
    const rows = [
      [{ text: 'Name', colspan: 1, rowspan: 2 }, { text: 'Views', colspan: 2, rowspan: 1 }, { text: 'Hours', colspan: 1, rowspan: 2 }],
      [{ text: 'Online', colspan: 1, rowspan: 1 }, { text: 'TV', colspan: 1, rowspan: 1 }],
    ];
    const h = headerColumns(c, rows);
    expect(h.map((x) => x.text)).toEqual(['Name', 'Views', 'Hours']);
    expect(h[1].children.map((x) => x.text)).toEqual(['Online', 'TV']);
    expect(h[0].children).toEqual([]);
    expect(h[1].percent).toBeCloseTo(50, 6);
  });

  it('counts dotted rows and ruled lines left in a narrative', () => {
    expect(countDotted([{ kind: 'data', cells: [] }, { kind: 'dotted', cells: [] }, { kind: 'dotted', cells: [] }])).toBe(2);
    expect(narrativeRuledLines({ text: null, lines: 6 }, 80)).toBe(6);
    expect(narrativeRuledLines({ text: 'Two baptisms at Kasubi.', lines: 6 }, 80)).toBe(5);
    expect(narrativeRuledLines({ text: 'x'.repeat(200), lines: 3 }, 80)).toBe(0);
  });
});

describe('block to unit mapping', () => {
  const blocks: PaperBlock[] = [
    { kind: 'section_title', letter: 'B', title: 'PASTORAL MINISTRY', instructions: null, keep_together: true },
    table(
      [
        { kind: 'data', cells: [val('1'), val('Homes visited'), val('34')] },
        { kind: 'heading', cells: [{ kind: 'heading', text: 'Hospital visits', colspan: 3 }] },
        { kind: 'dotted', cells: [dotted, dotted, dotted] },
      ],
      { cells: [{ kind: 'heading', text: 'TOTAL', colspan: 2 }, { kind: 'calc', text: '34' }] },
    ),
    { kind: 'lines', items: [{ no: '1', label: 'Churches', value: '12' }, { no: null, label: 'OTHER', value: null, heading: true }] },
    { kind: 'page_break' },
    { kind: 'note', text: 'I declare.' },
    { kind: 'sign_off', entries: [{ role: 'submitter', label: 'District leader', name: null, at: null }] },
  ];

  it('cuts blocks into the rows the paper has, in order, with the head first and warnings last', () => {
    const units = buildUnits({ blocks, warnings: [{ id: 'w', message: 'm', note: null }] });
    expect(units.map((u) => u.kind)).toEqual([
      'head', 'section_title', 'table_header', 'table_row', 'table_row', 'table_row', 'table_totals', 'line', 'line', 'page_break', 'note', 'sign_off', 'warnings_title', 'warning',
    ]);
  });

  it('a table row knows the header unit that repeats on the next page', () => {
    const units = buildUnits({ blocks, warnings: [] });
    const row = units[3] as Extract<PaperUnit, { kind: 'table_row' }>;
    expect(row.headerUnit).toBe(2);
    expect(units[2].kind).toBe('table_header');
  });

  it('a table with no header rows still starts with a first row', () => {
    const t = { ...table([{ kind: 'data', cells: [val('a'), val('b'), val('c')] }]), header_rows: [] };
    const units = buildUnits({ blocks: [t], warnings: [] });
    expect(units.map((u) => u.kind)).toEqual(['head', 'table_row']);
    expect((units[1] as Extract<PaperUnit, { kind: 'table_row' }>).first).toBe(true);
  });

  it('page_break_before adds a break once; a short section keeps together, a long one does not', () => {
    const many = table(Array.from({ length: 30 }, () => ({ kind: 'data' as const, cells: [val('1'), val('x'), val('2')] })));
    const units = buildUnits({
      blocks: [
        { kind: 'section_title', letter: 'A', title: 'A', instructions: null, page_break_before: true, keep_together: true },
        many,
        { kind: 'section_title', letter: 'B', title: 'B', instructions: null, keep_together: true },
      ],
      warnings: [],
    });
    const titles = units.filter((u) => u.kind === 'section_title') as Extract<PaperUnit, { kind: 'section_title' }>[];
    expect(titles.map((u) => u.keepGroup)).toEqual([false, true]);
    expect(units.filter((u) => u.kind === 'page_break')).toHaveLength(0); // nothing before the first title to break from
  });
});

describe('pagination', () => {
  const rowUnits = (n: number) => {
    const t = table(Array.from({ length: n }, () => ({ kind: 'data' as const, cells: [val('1'), val('x'), val('2')] })));
    return buildUnits({ blocks: [{ kind: 'section_title', letter: 'A', title: 'T', instructions: null }, t], warnings: [] });
  };

  it('fills a page, then continues the table on the next page with its header again', () => {
    const units = rowUnits(14); // head, title, header, 14 rows: 4 on the first page, then 7, then 3
    const heights = units.map((u) => (u.kind === 'head' ? 100 : u.kind === 'section_title' ? 30 : u.kind === 'table_header' ? 40 : 50));
    const pages = paginate(units, heights, 400);
    expect(pages.length).toBe(3);
    expect(pages[0].repeat).toEqual([]);
    expect(pages[1].repeat).toEqual([2]);
    expect(pages[2].repeat).toEqual([2]);
    // every unit appears once, in order
    expect(pages.flatMap((p) => p.units)).toEqual(units.map((_, i) => i));
    // no page is taller than the room
    for (const p of pages) {
      expect(p.repeat.reduce((a, i) => a + heights[i], 0) + p.units.reduce((a, i) => a + heights[i], 0)).toBeLessThanOrEqual(400);
    }
  });

  it('a header taller than a page is not repeated, so the page count stays bounded (R7)', () => {
    const units = rowUnits(10);
    const heights = units.map((u) => (u.kind === 'head' ? 10 : u.kind === 'section_title' ? 10 : u.kind === 'table_header' ? 390 : 50));
    const pages = paginate(units, heights, 400);
    for (const p of pages) expect(p.repeat).toEqual([]);
    // the header leaves no room for a row: rows pack by themselves, not one per sheet
    expect(pages.length).toBeLessThanOrEqual(6); // without the guard: one row per sheet, 10 or more pages
  });

  it('keeps a title with the unit after it', () => {
    const units: PaperUnit[] = [
      { kind: 'head' },
      { kind: 'section_title', block: { kind: 'section_title', letter: 'A', title: 'T', instructions: null }, keepWithNext: true, sectionStart: true, keepGroup: false },
      { kind: 'note', text: 'n' },
    ];
    const pages = paginate(units, [330, 30, 60], 400); // title fits (360) but not with the note (420)
    expect(pages.map((p) => p.units)).toEqual([[0], [1, 2]]);
  });

  it('page_break starts a new page and is never drawn', () => {
    const units: PaperUnit[] = [{ kind: 'note', text: 'a' }, { kind: 'page_break' }, { kind: 'note', text: 'b' }];
    expect(paginate(units, [10, 0, 10], 400).map((p) => p.units)).toEqual([[0], [2]]);
  });

  it('a section that asks to be kept whole moves to the next page when it fits one page', () => {
    const t = (keep: boolean): PaperUnit => ({ kind: 'section_title', block: { kind: 'section_title', letter: 'B', title: 'B', instructions: null, keep_together: keep }, keepWithNext: true, sectionStart: true, keepGroup: keep });
    const units: PaperUnit[] = [{ kind: 'note', text: 'a' }, t(true), { kind: 'note', text: 'b' }, { kind: 'note', text: 'c' }];
    const heights = [200, 30, 100, 100];
    expect(paginate(units, heights, 400).map((p) => p.units)).toEqual([[0], [1, 2, 3]]);
    const loose = [units[0], t(false), units[2], units[3]];
    expect(paginate(loose, heights, 400).map((p) => p.units)).toEqual([[0, 1, 2], [3]]);
  });

  it('an empty report still has one page; a unit taller than a page sits alone', () => {
    expect(paginate([], [], 400)).toHaveLength(1);
    const units: PaperUnit[] = [{ kind: 'note', text: 'a' }, { kind: 'note', text: 'big' }, { kind: 'note', text: 'c' }];
    expect(paginate(units, [10, 900, 10], 400).map((p) => p.units)).toEqual([[0], [1], [2]]);
  });
});

describe('words around the paper (D53: never "late")', () => {
  const t: PaperT = (key, o) => ({
    'paper.period': 'Period', 'paper.reference': 'Reference', 'paper.submitted': 'Submitted', 'paper.received': 'Date received', 'paper.draft': 'Draft',
    'paper.by': `by ${o?.name}`, 'paper.version': `version ${o?.n}`, 'paper.verify_at': `Verify at ${o?.url}`, 'paper.edited': `Edited ${o?.count} time(s); last on ${o?.at}`,
  }[key] ?? key);
  const base = {
    meta: { period: 'November 2026', subject: 'Makerere', subject_level: 'district' as const, submitted_by: 'Pastor Example', submitted_at: '2026-11-30T14:05:00+03:00', received_at: null },
    footer: { reference_no: 'CUC/DM/2026/00042', version: 2, verify: { code: 'abc', path: '/v/abc' }, edited: { count: 1, at: '2026-12-02T09:10:00+03:00', by: 'Pastor Example' }, text: 'Central Uganda Conference' },
    submission: { id: 1, status: 'submitted', revision: 2, latest_revision: 2 },
  };

  it('prints the date as d/m/Y H:i in conference time', () => {
    expect(printDateTime('2026-11-30T14:05:00+03:00')).toBe('30/11/2026 14:05');
    expect(printDateTime(null)).toBeNull();
    expect(sectionHeading({ letter: 'A', title: 'GENERAL' })).toBe('A. GENERAL');
    expect(sectionHeading({ letter: null, title: 'GENERAL' })).toBe('GENERAL');
  });

  it('footer: wording, reference, version, verify link, Edited note', () => {
    const line = footerLine(base as unknown as PaperModel, t, 'https://app.example');
    expect(line).toBe('Central Uganda Conference — reference CUC/DM/2026/00042, version 2. Verify at https://app.example/v/abc. Edited 1 time(s); last on 02/12/2026 09:10 by Pastor Example.');
    expect(line.toLowerCase()).not.toContain('late');
    expect(line.toLowerCase()).not.toContain('on time');
  });

  it('footer of a draft has no version and no verify link', () => {
    const draft = { ...base, footer: { reference_no: null, version: null, verify: null, edited: null, text: null } };
    expect(footerLine(draft as unknown as PaperModel, t, '')).toBe('Reference —.');
  });

  it('meta lines carry period, level name, reference, then who sent it and when received', () => {
    const lines = metaLines(base as unknown as PaperModel, t, (l) => l.toUpperCase());
    expect(lines[0].map((p) => p.label)).toEqual(['Period', 'DISTRICT', 'Reference']);
    expect(lines[1][0]).toEqual({ label: 'Submitted', value: '30/11/2026 14:05 by Pastor Example' });
    expect(lines[1][1]).toEqual({ label: 'Date received', value: '—' });
  });
});

describe('column floors keep figures and names whole (R10)', () => {
  const col = (key: string, width: number) => ({ key, label: key, width, align: 'left' as const });
  const cell = (text: string) => ({ kind: 'value' as const, text });
  const table = (rows: string[][], totals: string[] | null, widths: number[]) => ({
    columns: widths.map((w, i) => col(`c${i}`, w)),
    rows: rows.map((r) => ({ kind: 'data' as const, cells: r.map(cell) })),
    totals: totals ? { cells: totals.map(cell) } : null,
  });

  it('the floor grows with the longest word, and a bold total needs more than regular text', () => {
    expect(minWidthPx(['83,760,000'], 13)).toBeGreaterThan(minWidthPx(['83,760'], 13));
    expect(minWidthPx(['NABALANGA GRACE'], 13)).toBe(minWidthPx(['NABALANGA'], 13));
    expect(minWidthPx(['1,234'], 13, true)).toBeGreaterThan(minWidthPx(['1,234'], 13));
    expect(minWidthPx([null, ''], 13)).toBe(0);
  });

  it('a narrow figure column is widened to its longest value and the shares still add to 100', () => {
    const t = table([['Church', '83,760,000']], ['Total', '83,760,000'], [4, 0.5]);
    const base = columnPercents(t.columns);
    const fit = fitColumnPercents(t, 500, 13);
    expect(fit[1]).toBeGreaterThan(base[1]);
    expect((fit[1] / 100) * 500).toBeGreaterThanOrEqual(minWidthPx(['83,760,000'], 13, true) - 1);
    expect(fit.reduce((a, b) => a + b, 0)).toBeCloseTo(100, 5);
  });

  it('leaves the weights alone when every column already fits, and scales down when nothing can', () => {
    const t = table([['A', '1']], null, [1, 1]);
    expect(fitColumnPercents(t, 800, 13)).toEqual(columnPercents(t.columns));
    const tight = fitColumnPercents(table([['NABALANGANABALANGA', '83,760,000,000']], null, [1, 1]), 100, 13);
    expect(tight.reduce((a, b) => a + b, 0)).toBeCloseTo(100, 5);
  });
});
