/**
 * Phase 4 round 3 (R3-1, R3-2, R3-7): the paper view reads the block's own `font_pt` and `line_pt`, a column is never
 * narrower than its longest header word, and a titled sign-off keeps with the section before it.
 */
import { describe, expect, it } from 'vitest';

import { blockMetrics, buildUnits, fitColumnPercents, minWidthPx, mmToPx, paginate, ptToPx, type PaperUnit } from '../src/features/forms/paper/layout';
import type { PaperBlock, PaperCell, PaperColumn, TableBlock } from '../src/features/forms/paper/types';

describe('blockMetrics: a block draws at its own size and line pitch (R3-1)', () => {
  it('line_pt / font_pt is the line pitch; absent means the page size and 1.6', () => {
    expect(blockMetrics({ font_pt: 8, line_pt: 10.24 }, 10)).toEqual({ pt: 8, ratio: 1.28 });
    expect(blockMetrics({ font_pt: 9, line_pt: 14.4 }, 10)).toEqual({ pt: 9, ratio: 1.6 });
    expect(blockMetrics({ font_pt: 9 }, 10)).toEqual({ pt: 9, ratio: 1.6 });
    expect(blockMetrics({}, 10)).toEqual({ pt: 10, ratio: 1.6 });
    expect(blockMetrics(undefined, 11)).toEqual({ pt: 11, ratio: 1.6 });
  });

  it('every block kind of a sheet carries its size on the unit', () => {
    const sz = { font_pt: 8, line_pt: 10.24 };
    const units = buildUnits({
      blocks: [
        { kind: 'section_title', letter: null, title: 'X', instructions: null, ...sz },
        { kind: 'lines', items: [{ no: null, label: 'a', value: null }], ...sz },
        { kind: 'note', text: 'n', ...sz },
      ],
      warnings: [],
    });
    expect((units.find((u) => u.kind === 'section_title') as { block: typeof sz }).block.line_pt).toBe(10.24);
    expect((units.find((u) => u.kind === 'line') as { size: typeof sz }).size).toEqual(sz);
    expect((units.find((u) => u.kind === 'note') as { size: typeof sz }).size).toEqual(sz);
  });

  // The height a unit takes from its block's own metrics (what the screen measures, estimated).
  const lineH = (b: { font_pt?: number; line_pt?: number }) => {
    const m = blockMetrics(b, 10);
    return ptToPx(m.pt) * m.ratio;
  };
  const heightOf = (u: PaperUnit): number => {
    switch (u.kind) {
      case 'section_title': return lineH(u.block) + 9;
      case 'table_header': return lineH(u.table) + 4;
      case 'table_row': return lineH(u.table) + 5;
      case 'narrative': return lineH(u.block) * 3 + 4 * mmToPx(Math.round(blockMetrics(u.block, 10).pt * 6) / 10);
      case 'sign_off': return u.block.entries.length * (lineH(u.block) + 6) + 14;
      default: return 0;
    }
  };
  const sheet = (size: { font_pt?: number; line_pt?: number }): PaperBlock[] => [
    { kind: 'section_title', letter: null, title: 'Church', instructions: null, ...size },
    {
      kind: 'table', columns: [{ key: 'a', label: 'A', width: 1, align: 'left' }, { key: 'b', label: 'B', width: 1, align: 'right' }],
      header_rows: [[{ text: 'A', colspan: 1, rowspan: 1 }, { text: 'B', colspan: 1, rowspan: 1 }]],
      rows: Array.from({ length: 8 }, (_, i) => ({ kind: 'data' as const, cells: [{ kind: 'value' as const, text: `r${i}` }, { kind: 'value' as const, text: '1' }] })),
      totals: null, ...size,
    },
    { kind: 'narrative', label: 'Remedies', text: null, lines: 4, ...size },
    { kind: 'sign_off', entries: [{ role: 'a', label: 'A', name: null, at: null }, { role: 'b', label: 'B', name: null, at: null }], ...size },
  ];
  const pagesFor = (size: { font_pt?: number; line_pt?: number }, churches: number) => {
    const blocks: PaperBlock[] = [];
    for (let i = 0; i < churches; i++) blocks.push(...(i > 0 ? [{ kind: 'page_break' as const }] : []), ...sheet(size));
    const units = buildUnits({ blocks, warnings: [] });
    return paginate(units, units.map((u) => heightOf(u)), 400).length;
  };

  it('a church sheet with compact blocks takes one page; read at the page size it spills onto a second', () => {
    expect(pagesFor({ font_pt: 8, line_pt: 10.24 }, 5)).toBe(5);
    expect(pagesFor({}, 5)).toBe(10);
  });
});

describe('fitColumnPercents keeps every header word whole (R3-2, 8.4)', () => {
  const labels = [
    'Church', 'Members', 'Tithe', 'Offerings', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October',
    'Previous Quarter Total Received', 'Change on Previous Quarter, percent',
  ];
  const columns: PaperColumn[] = labels.map((label, i) => ({ key: `c${i}`, label, width: i === 0 ? 3 : 1, align: i === 0 ? 'left' : 'right' }));
  const cells = (i: number): PaperCell[] => columns.map((_, c) => (c >= 14 ? { kind: 'value', text: null } : { kind: 'value', text: c === 0 ? 'Kasubi' : String(i * 1000 + c) }));
  const table: TableBlock = {
    kind: 'table', columns,
    header_rows: [labels.map((text) => ({ text, colspan: 1, rowspan: 1 }))],
    rows: [1, 2, 3].map((i) => ({ kind: 'data' as const, cells: cells(i) })),
    totals: null,
  };
  const width = mmToPx(269);
  const font = ptToPx(8);

  it('the two empty columns still get room for their longest header word', () => {
    const shares = fitColumnPercents(table, width, font);
    expect(shares.reduce((a, b) => a + b, 0)).toBeCloseTo(100, 3);
    labels.forEach((label, i) => {
      for (const word of label.split(/\s+/)) expect(minWidthPx([word], font, true)).toBeLessThanOrEqual((shares[i] / 100) * width + 0.5);
    });
  });

  it('the header stays under a third of the page: no header wraps to more lines than its words need', () => {
    const shares = fitColumnPercents(table, width, font);
    const lines = labels.map((label, i) => {
      const room = (shares[i] / 100) * width;
      let n = 1;
      let used = 0;
      for (const word of label.split(/\s+/)) {
        const w = minWidthPx([word], font, true);
        if (used > 0 && used + w > room) { n++; used = w; } else used += w;
      }
      return n;
    });
    expect(Math.max(...lines) * font * 1.6).toBeLessThan(mmToPx(210) / 3);
  });

  it('when the floors do not fit the page the model\'s fitted weights stay', () => {
    const tight = fitColumnPercents(table, 300, font);
    expect(tight.reduce((a, b) => a + b, 0)).toBeCloseTo(100, 3);
    expect(tight[0]).toBeCloseTo(3 / 18 * 100, 3);
  });
});

describe('a titled sign-off keeps with the section before it (R3-7)', () => {
  it('the unit before the sign-off title keeps with it, as the title keeps with the sign-off', () => {
    const units = buildUnits({
      blocks: [
        { kind: 'lines', items: [{ no: '1', label: 'a', value: null }, { no: '2', label: 'b', value: null }, { no: '3', label: 'c', value: null }, { no: '4', label: 'd', value: null }] },
        { kind: 'section_title', letter: 'N', title: 'Declaration', instructions: null },
        { kind: 'sign_off', entries: [] },
      ],
      warnings: [],
    });
    const lines = units.filter((u) => u.kind === 'line') as { keepWithNext: boolean }[];
    expect(lines.map((l) => l.keepWithNext)).toEqual([true, true, false, true]);
  });
});
