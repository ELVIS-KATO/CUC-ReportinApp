/**
 * Round 4 (R4-1 .. R4-6): the acknowledged warnings break between items, a table's closing rule is charged, a hyphen is a break
 * point, a sign-off breaks with DejaVu advances, and the measuring helpers.
 */
import { describe, expect, it } from 'vitest';

import { INTER_REGULAR } from '../src/features/forms/paper/glyphs';
import {
  CLOSING_RULE_PX, PAGE_SLACK_PX, buildUnits, dejavuEm, exactBoxHeight, firstRowTop, headerTop, paginate, ptToPx, sameHeight, signOffCellPx, wholeText, wrapLike, wrapRuns,
  type PaperUnit,
} from '../src/features/forms/paper/layout';
import type { PaperRow, TableBlock } from '../src/features/forms/paper/types';

const cell = (text: string) => ({ kind: 'value' as const, text });
const row = (i: number): PaperRow => ({ kind: 'data', cells: [cell(`R${i}`)] });
const oneTable = (n: number): TableBlock => ({ kind: 'table', columns: [{ key: 'a', label: 'A', width: 1, align: 'left' }], header_rows: [], rows: Array.from({ length: n }, (_, i) => row(i)), totals: null });

describe('R4-1 acknowledged warnings break between the items, as the PDF', () => {
  const warnings = Array.from({ length: 30 }, (_, i) => ({ id: `w${i}`, message: `Warning ${i}`, note: null }));
  const units = buildUnits({ blocks: [{ kind: 'note', text: 'x' }], warnings });
  const heights = units.map((u) => ({ head: 100, note: 400, warnings_title: 20, warning: 20 }[u.kind as string] ?? 0));

  it('is a heading unit that keeps with the first item, then one unit per item', () => {
    expect(units.map((u) => u.kind).slice(2, 6)).toEqual(['warnings_title', 'warning', 'warning', 'warning']);
    expect((units[2] as { keepWithNext?: boolean }).keepWithNext).toBe(true);
    expect(units.filter((u) => u.kind === 'warning')).toHaveLength(30);
  });

  it('puts the heading and the first items on the page of what precedes them, the rest on the next page', () => {
    // Room 600: head 100 + note 400 leaves 98 px: the heading and 3 items (80), the rest on page 2.
    const pages = paginate(units, heights, 600);
    expect(pages).toHaveLength(2);
    expect(pages[0].units).toEqual([0, 1, 2, 3, 4, 5]);
    expect(pages[1].units[0]).toBe(6);
  });

  it('the heading never ends a page alone', () => {
    // 98 px left less one item (20) cannot hold the heading and its first item: both move.
    const pages = paginate(units, heights.map((h, i) => (i === 1 ? 460 : h)), 600);
    expect(pages[0].units).toEqual([0, 1]);
    expect(pages[1].units.slice(0, 2)).toEqual([2, 3]);
  });
});

describe('R4-2 the closing rule of every table on the page is charged', () => {
  it('a row that fits only when the first table\'s rule is left out goes to the next page', () => {
    const units = buildUnits({ blocks: [oneTable(1), oneTable(1)], warnings: [] });
    const heights = units.map((u) => (u.kind === 'head' ? 0 : 10));
    // Table A (10 + its 1 px rule), then B's row (10 + its own rule) = 22 px; the limit leaves 21.5.
    const pages = paginate(units, heights, 21.5 + PAGE_SLACK_PX);
    expect(pages.map((p) => p.units.filter((u) => units[u].kind !== 'head').length)).toEqual([1, 1]);
    expect(paginate(units, heights, 22 + PAGE_SLACK_PX)).toHaveLength(1);
    expect(CLOSING_RULE_PX).toBe(1);
  });

  it('a last row kept with a sign-off charges its rule too', () => {
    const units = buildUnits({ blocks: [{ kind: 'note', text: 'n' }, oneTable(1), { kind: 'sign_off', entries: [] }], warnings: [] });
    const heights = units.map((u) => (u.kind === 'head' ? 0 : 10));
    // The note (10), then the row with its rule (11) and the sign-off (10) = 31.
    expect(paginate(units, heights, 30.5 + PAGE_SLACK_PX).map((p) => p.units.length)).toEqual([2, 2]);
    expect(paginate(units, heights, 31 + PAGE_SLACK_PX)).toHaveLength(1);
  });
});

describe('R4-3 a hyphen is a break point, as dompdf', () => {
  const px = ptToPx(8);
  it('breaks "church-based/government" after the hyphen when the whole word does not fit (land_q)', () => {
    const width = dejavuEm('Number of church-', false) * px + 1;
    expect(dejavuEm('church-based/government', false) * px).toBeGreaterThan(width);
    expect(wrapLike('Number of church-based/government aided', width, px).split('\n')).toEqual(['Number of church-', 'based/government', 'aided']);
  });

  it('does not break at a no-break space', () => {
    const width = dejavuEm('Non-SDA', false) * px;
    expect(wrapLike('Non-SDA\u00A0Women', width, px).split('\n')[0]).not.toBe('Non-SDA');
  });
});

describe('R4-4 a sign-off name breaks with DejaVu advances, with its smaller note', () => {
  const base = ptToPx(10);
  const small = ptToPx(8);
  const width = signOffCellPx(1000, 0.38);
  it('wraps a name that fits in Inter but not in DejaVu, the note on the second line', () => {
    const name = 'Name: NAKAWOOYA KATENDE-SSEMAKULA';
    const inter = [...name].reduce((a, ch) => a + (INTER_REGULAR[ch.charCodeAt(0) - 32] / 1000) * base, 0) + [...' (Confirmed)'].reduce((a, ch) => a + (INTER_REGULAR[ch.charCodeAt(0) - 32] / 1000) * small, 0);
    const dejavu = dejavuEm(name, false) * base + dejavuEm(' (Confirmed)', false) * small;
    expect(dejavu).toBeGreaterThan(inter);
    const room = (inter + dejavu) / 2;
    const lines = wrapRuns([{ text: name, px: base }, { text: ' (Confirmed)', px: small }], room);
    expect(lines).toHaveLength(2);
    expect(lines[1].map((r) => r.text).join('')).toContain('(Confirmed)');
    expect(wrapRuns([{ text: name, px: base }, { text: ' (Confirmed)', px: small }], dejavu + 1)).toHaveLength(1);
  });
  it('one run gives the lines wrapLike gives', () => {
    const t = 'Name: NAKAWOOYA KATENDE-SSEMAKULA JUNIOR';
    expect(wrapRuns([{ text: t, px: base }], width).map((l) => l.map((r) => r.text).join('')).join('\n')).toBe(wrapLike(t, width, base));
  });
  it('the cell is its share of the body less 6 px', () => {
    expect(signOffCellPx(700, 0.38)).toBeCloseTo(260, 5);
  });
});

describe('R4-6 measuring', () => {
  const el = (box: { width: number; height: number }, offsetWidth: number) => ({ getBoundingClientRect: () => box, offsetWidth });
  it('exactBoxHeight undoes the zoom: a 52.66 px box over 1000/500 gives 26.33', () => {
    expect(exactBoxHeight(el({ width: 1000, height: 52.66 }, 500), 99)).toBeCloseTo(26.33, 5);
  });
  it('falls back to the event height when the box cannot be read', () => {
    expect(exactBoxHeight(null, 24)).toBe(24);
    expect(exactBoxHeight(el({ width: 0, height: 5 }, 0), 24)).toBe(24);
    expect(exactBoxHeight(el({ width: 0, height: 5 }, 10), 24)).toBe(24);
  });
  it('a change under 0.01 px is the same height', () => {
    expect(sameHeight(10, 10.005)).toBe(true);
    expect(sameHeight(10, 10.02)).toBe(false);
    expect(sameHeight(undefined, 10)).toBe(false);
  });
  it('exact heights keep 25 units on one page where rounded ones (0.33 px each) need two', () => {
    const units: PaperUnit[] = buildUnits({ blocks: [oneTable(25)], warnings: [] });
    const exact = units.map((u) => (u.kind === 'head' ? 0 : 20.33));
    const rounded = units.map((u) => (u.kind === 'head' ? 0 : 20.66));
    const limit = 25 * 20.33 + CLOSING_RULE_PX + PAGE_SLACK_PX + 0.1;
    expect(paginate(units, exact, limit)).toHaveLength(1);
    expect(paginate(units, rounded, limit)).toHaveLength(2);
  });
  it('margins collapse under a title and at a page top', () => {
    expect(headerTop(false, false)).toBe(2);
    expect(headerTop(true, false)).toBe(0);
    expect(headerTop(false, true)).toBe(0);
    expect(firstRowTop(true, false)).toBe(2);
    expect(firstRowTop(true, true)).toBe(0);
    expect(firstRowTop(false, false)).toBe(0);
  });
});

describe('R4-5 pre-broken text keeps its accessible text', () => {
  it('a header cut inside words is labelled with the whole text, a text that was not cut is not labelled', () => {
    const inner = ptToPx(23.04) - ptToPx(5.1);
    const broken = wrapLike('Previous Quarter Total Received', inner, ptToPx(8), true);
    expect(broken).not.toBe('Previous Quarter Total Received');
    expect(wholeText('Previous Quarter Total Received', broken)).toEqual({ accessibilityLabel: 'Previous Quarter Total Received' });
    expect(wholeText('Total', 'Total')).toEqual({});
    expect(wholeText(null, '')).toEqual({});
  });
});
