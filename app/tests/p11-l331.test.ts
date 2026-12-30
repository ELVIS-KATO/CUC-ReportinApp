/**
 * L331: the app reads other sections as the server does, on every form, and a calculated figure never starts a save loop.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

import { describe, expect, it } from 'vitest';

import { recalculate } from '../src/features/forms/calc';
import { reconcile } from '../src/features/forms/afterSave';
import type { Answers, FormDefinition } from '../src/features/forms/types';
import { editedPaths } from '../src/features/forms/calculatedPaths';
import { diffPaths, readPath, removePath, writePath } from '../src/features/forms/paths';
import { toV2 } from '../src/features/forms/upgrade';

const form = (name: string) =>
  toV2(JSON.parse(readFileSync(resolve(__dirname, `../../api/database/forms/${name}.json`), 'utf8'))) as FormDefinition;
/** The fill screen's call. */
const filled = (name: string, answers: Answers) => recalculate(form(name).sections, answers);

describe('forms that are not the treasury\'s read other sections as the server does', () => {
  it('district_monthly: churches not submitted is counted from section A', () => {
    const answers = filled('district_monthly', { a: { a_organised_churches: 5 }, e: { e_submitted: 3 } });
    expect((answers.e as Record<string, unknown>).e_not_submitted).toBe(2);
  });

  it('land_q: the summary starts from the rows of the other sections', () => {
    const answers = filled('land_q', {
      a: [{ location: 'Kireka' }, { location: 'Bunga' }],
      b: [{ location: 'Kireka', title_available: 1 }],
      f: {},
    });
    expect(answers.f).toMatchObject({ f_total: 2, f_titles: 1, f_no_titles: 1 });
  });
});

describe('a plain name and a hidden field', () => {
  const sections = [
    { key: 'a', layout: 'fields', fields: [{ key: 'on', type: 'integer' }, { key: 'n', type: 'integer', visible_if: '$on = 1' }] },
    { key: 'b', layout: 'fields', fields: [{ key: 'twice', calc: '$n * 2', blank_as_zero: true }] },
  ] as never;

  it('reads a field hidden by visible_if as blank (L122)', () => {
    expect(recalculate(sections, { a: { on: 0, n: 4 }, b: {} }).b).toEqual({ twice: 0 });
    expect(recalculate(sections, { a: { on: 1, n: 4 }, b: {} }).b).toEqual({ twice: 8 });
  });
});

describe('the _district block is recalculated as it is typed (L332, L330.4)', () => {
  it('stewardship_q in district scope: the percentage and the TOTAL row follow', () => {
    const answers = filled('stewardship_q', {
      church: { _district: { head: { total_membership: 100, tithe_participants: 40 }, tithes: { tithe_returned: { m1: 5 }, offering_given: { m1: 7 } } } },
    });
    const block = (answers.church as Record<string, Record<string, Record<string, unknown>>>)._district!;
    expect(block.head!.tithe_pct).toBe(40);
    expect((block.tithes!._totals as Record<string, unknown>).m1).toBe(12);
  });
});

const clone = <T>(v: T): T => JSON.parse(JSON.stringify(v)) as T;

describe('a stewardship_q keystroke sends only what was typed (L334.6)', () => {
  const sections = form('stewardship_q').sections;
  for (const [scope, block] of [['church', 'church_1'], ['district', '_district']] as const) {
    it(`${scope} scope: one path, no empty sections, and nothing after its save`, () => {
      const baseline = { church: { church_1: {}, church_2: {}, _district: {} } } as Answers;
      const next = clone(baseline);
      writePath(next, `church.${block}.head.total_membership`, 100);
      recalculate(sections, next);
      expect(diffPaths(baseline, next)).toEqual([`church.${block}.head`]);
      const server = clone(baseline);
      writePath(server, `church.${block}.head`, { total_membership: 100 });
      expect(reconcile({ sections, changed: diffPaths(baseline, next), base: baseline, sent: clone(next), local: next, server }).dirty).toEqual([]);

      const again = clone(server);
      writePath(again, `church.${block}.head.tithe_participants`, 40);
      recalculate(sections, again);
      expect(editedPaths(sections, diffPaths(server, again))).toEqual([`church.${block}.head.tithe_participants`]);
    });
  }
});

describe('a plain name never reads a table, inside a block either (L333)', () => {
  const sections = [
    { key: 'main', layout: 'fields', fields: [{ key: 'outer', calc: '$items', blank_as_zero: true }] },
    { key: 'church', layout: 'blocks', block_sections: [
      { key: 'head', layout: 'fields', fields: [{ key: 'items', type: 'integer' }, { key: 'double', calc: '$items * 2', blank_as_zero: true }] },
      { key: 'items', layout: 'repeating_table', columns: [{ key: 'name', type: 'text' }] },
    ] },
  ] as never;

  it('an empty block table never answers for a field of the same name', () => {
    const out = recalculate(sections, { main: {}, church: { church_1: { items: [], head: { items: 4 } } } }) as never as {
      main: { outer: number }; church: { church_1: { head: { double: number }; items: unknown[] } };
    };
    expect(out.church.church_1.head.double).toBe(8);
    expect(out.main.outer).toBe(4);
    expect(out.church.church_1.items).toEqual([]);
  });

  it('a name outside the blocks never reads a table inside one (L330.5)', () => {
    const inner = [
      { key: 'main', layout: 'fields', fields: [{ key: 'outer', calc: '$m1', blank_as_zero: true }] },
      { key: 'church', layout: 'blocks', block_sections: [{ key: 'grid', layout: 'matrix', columns: [{ key: 'm1', total: 'sum' }], rows: [{ key: 'r1' }] }] },
    ] as never;
    for (const grid of [{ r1: { m1: 5 } }, { r1: { m1: 5 }, _totals: { m1: 5 } }]) {
      const out = recalculate(inner, { main: {}, church: { church_1: { grid } } }) as never as {
        main: { outer: number }; church: { church_1: { grid: { _totals: { m1: number } } } };
      };
      expect(out.main.outer).toBe(0);
      expect(out.church.church_1.grid._totals.m1).toBe(5);
    }
  });

  it('the weekly report adds the funds remitted cash when the declaration has no rows', () => {
    const weekly = (JSON.parse(readFileSync(resolve(__dirname, '../../api/database/forms/church_weekly.json'), 'utf8')) as FormDefinition).sections;
    const out = recalculate(weekly, { cash: [], funds_remitted: { cash: 500, bankslips_cash: 300, bankslips_cheques: 100 } }) as never as { funds_remitted: { grand_total: number } };
    expect(out.funds_remitted.grand_total).toBe(900);
  });
});
