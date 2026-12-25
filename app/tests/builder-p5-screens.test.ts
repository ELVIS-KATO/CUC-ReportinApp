/**
 * The pure parts of the phase 5 screens F5 to F10: translations, the publish impact, Home statistics,
 * the owner's requests and reviews, import reports and the audit detail.
 */
import { describe, expect, it } from 'vitest';

import { auditDetail, beforeAfterRows } from '../src/features/admin/auditMeta';
import type { Approval, HomeCard, Impact } from '../src/features/builder/api';
import { currentApproval, impactSummary } from '../src/features/builder/impact';
import { homeFields, homeStatProblem, newHomeStat, normaliseStats } from '../src/features/builder/homeStats';
import { importReport } from '../src/features/builder/importReport';
import { filterEntries, labelEntries, missingCount, parseLabelPath, setLabelText } from '../src/features/builder/translations';
import { homeCardView, pctChange } from '../src/features/dashboards/homeCard';
import { changeLine, myUnits, timeline, canAddScans, isClosed } from '../src/features/requests/model';
import { scanProblem } from '../src/features/requests/scanRules';
import { definitionWarnings } from '../src/features/forms/validateP5';
import type { FormDefinition } from '../src/features/forms/types';

const def = {
  schema_version: 2,
  key: 'youth_m',
  title: { en: 'MONTHLY YOUTH REPORT', lg: 'LIPOOTA' },
  cycle: 'monthly',
  subject_level: 'district',
  sections: [
    {
      key: 'a', layout: 'fields', title: { en: 'GENERAL' },
      fields: [
        { key: 'a1', type: 'integer', label: { en: 'Societies', lg: 'Ebibiina' } },
        { key: 'a2', type: 'currency', label: 'Offerings' },
        { key: 'a3', type: 'single_choice', label: { en: 'Level' }, options: [{ value: 'x', label: { en: 'High' } }, { value: 'y', label: { en: '12' } }] },
      ],
    },
    {
      key: 'g', layout: 'fields', title: { en: 'GIVING' }, personal_data: 'giving',
      fields: [{ key: 'g1', type: 'currency', label: { en: 'Tithe' } }],
    },
    {
      key: 't', layout: 'repeating_table', title: { en: 'TABLE' },
      columns: [
        { key: 'c1', type: 'integer', label: { en: 'Members' }, total: 'sum' },
        { key: 'c2', type: 'integer', label: { en: 'Baptised' } },
        { key: 'c3', type: 'text', label: { en: 'Name' } },
      ],
    },
  ],
} as unknown as FormDefinition;

describe('F5 translations', () => {
  const entries = labelEntries(def);
  it('lists every label with its two languages: the document, the sections, then their elements', () => {
    const paths = entries.map((e) => e.path);
    expect(paths.slice(0, 4)).toEqual(['title', 'sections[0].title', 'sections[1].title', 'sections[2].title']);
    expect(paths).toContain('sections[0].fields[0].label');
    expect(paths).toContain('sections[0].fields[2].options[0].label');
    expect(paths).toContain('sections[2].columns[0].label');
    const f = entries.find((e) => e.path === 'sections[0].fields[1].label')!;
    expect(f).toMatchObject({ en: 'Offerings', lg: '', needs: true, missing: true });
  });
  it('counts what the server warns about: the same labels, one per missing Luganda text', () => {
    expect(missingCount(entries)).toBe(definitionWarnings(def, ['lg']).length);
  });
  it('does not ask for a translation of a number', () => {
    const num = entries.find((e) => e.en === '12')!;
    expect(num).toMatchObject({ needs: false, missing: false });
  });
  it('filters to the missing ones and by search', () => {
    expect(filterEntries(entries, { missingOnly: true, search: '' }).every((e) => e.missing)).toBe(true);
    expect(filterEntries(entries, { missingOnly: false, search: 'ebibiina' }).map((e) => e.path)).toEqual(['sections[0].fields[0].label']);
  });
  it('parses a path', () => {
    expect(parseLabelPath('sections[1].fields[0].options[2].label')).toEqual(['sections', 1, 'fields', 0, 'options', 2, 'label']);
    expect(parseLabelPath('title')).toEqual(['title']);
  });
  it('writes a text into a copy, turning a plain label into {en, lg}', () => {
    const next = setLabelText(def, 'sections[0].fields[1].label', 'lg', 'Ebiweebwayo');
    expect((next.sections[0] as unknown as { fields: { label: unknown }[] }).fields[1].label).toEqual({ en: 'Offerings', lg: 'Ebiweebwayo' });
    expect((def.sections[0] as unknown as { fields: { label: unknown }[] }).fields[1].label).toBe('Offerings');
  });
  it('drops an emptied Luganda text so English shows (D43)', () => {
    const next = setLabelText(def, 'sections[0].fields[0].label', 'lg', '');
    expect((next.sections[0] as unknown as { fields: { label: unknown }[] }).fields[0].label).toEqual({ en: 'Societies' });
  });
  it('leaves the definition alone for a path that does not exist', () => {
    expect(setLabelText(def, 'sections[9].fields[0].label', 'lg', 'x')).toBe(def);
  });
});

describe('F6 impact (D45)', () => {
  const period = (id: number, label: string) => ({ id, label, starts_on: '2026-10-01' });
  const impact: Impact = {
    first_version: false,
    current_period: period(1, 'Q4 2026'),
    next_period: period(2, 'Q1 2027'),
    choices: {
      next_period: { drafts_moved: 0, drafts_stay: 3, reports_unchanged: 12 },
      current_period: { drafts_moved: 3, returned_stay: 1, reports_unchanged: 12 },
    },
  };
  it('the default starts with the next period and leaves open drafts alone', () => {
    expect(impactSummary(impact, false)).toMatchObject({ kind: 'next_period', draftsStay: 3, reportsUnchanged: 12 });
  });
  it('the owner’s choice moves the open drafts and never the returned or sent ones', () => {
    expect(impactSummary(impact, true)).toMatchObject({ kind: 'current_period', draftsMoved: 3, returnedStay: 1, reportsUnchanged: 12 });
  });
  it('the first version applies from the start whatever the choice (L159)', () => {
    expect(impactSummary({ ...impact, first_version: true }, true).kind).toBe('first');
  });
  it('without an open period the choice can only start at the next one', () => {
    expect(impactSummary({ ...impact, current_period: null }, true).kind).toBe('next_period');
  });
  const approval = (over: Partial<Approval>): Approval => ({
    id: 1, version: 2, checksum: 'x', decision: 'approved', applies_to_current_period: false, note: null,
    decided_by: { id: 1, name: 'A' }, unit: { key: 'u', name: 'U' }, decided_at: '2026-12-25T10:00:00+03:00', current: true, ...over,
  });
  it('only a current approval counts for a publish', () => {
    expect(currentApproval([approval({})])?.id).toBe(1);
    expect(currentApproval([approval({ current: false })])).toBeNull();
    expect(currentApproval([approval({ decision: 'changes_requested' })])).toBeNull();
    expect(currentApproval([])).toBeNull();
  });
});

describe('F8 Home statistics (D41)', () => {
  const fields = homeFields(def);
  it('offers numeric fields only, never a giving section (D2)', () => {
    expect(fields.map((f) => f.value)).toEqual(['a.a1', 'a.a2', 't.c1', 't.c2']);
  });
  it('flags a table column without a sum total', () => {
    expect(fields.find((f) => f.value === 't.c1')!.blocked).toBeNull();
    expect(fields.find((f) => f.value === 't.c2')!.blocked).toBe('no_total_row');
  });
  it('a new row takes the field’s label, in both languages when it has them', () => {
    expect(newHomeStat(def, 'a.a1', 1)).toMatchObject({ kind: 'kpi', total: 'sum', active: true, label: { en: 'Societies', lg: 'Ebibiina' } });
    expect(newHomeStat(def, 'a.a2', 2).label).toEqual({ en: 'Offerings' });
  });
  it('numbers the rows from 1 and leaves out an empty Luganda label', () => {
    const rows = normaliseStats([
      { field_key: 'a.a2', kind: 'line', label: { en: 'B', lg: ' ' }, total: 'sum', sort: 9, active: true },
      { field_key: 'a.a1', kind: 'kpi', label: { en: 'A' }, total: 'sum', sort: 3, active: true },
    ]);
    expect(rows.map((r) => [r.field_key, r.sort])).toEqual([['a.a1', 1], ['a.a2', 2]]);
    expect(rows[1].label).toEqual({ en: 'B' });
  });
  it('names the first row the server would refuse', () => {
    const ok = newHomeStat(def, 'a.a1', 1);
    expect(homeStatProblem([ok], fields)).toBeNull();
    expect(homeStatProblem([ok, { ...ok, field_key: 'g.g1' }], fields)).toEqual({ index: 1, code: 'unknown_field' });
    expect(homeStatProblem([{ ...ok, field_key: 't.c2' }], fields)).toEqual({ index: 0, code: 'no_total_row' });
    expect(homeStatProblem([{ ...ok, label: { en: ' ' } }], fields)).toEqual({ index: 0, code: 'missing_label' });
    expect(homeStatProblem(Array.from({ length: 21 }, () => ok), fields)?.code).toBe('too_many');
  });
});

describe('HomeStatCard mapping (D41)', () => {
  const card = (over: Partial<HomeCard>): HomeCard => ({
    id: 1, form_key: 'f', field_key: 'a.a1', kind: 'kpi', label: 'Societies', total: 'sum', value: 120, previous: 100,
    period: { id: 1, label: 'Q4' }, unit: null, series: [], by: [], sample: false, ...over,
  });
  it('kpi: a tile with the change against the previous period', () => {
    expect(homeCardView(card({}))).toMatchObject({ shape: 'kpi', value: 120, previous: 100, deltaPct: 20 });
    expect(homeCardView(card({ previous: 0 }))).toMatchObject({ deltaPct: null });
    expect(homeCardView(card({ value: null }))).toMatchObject({ value: null, deltaPct: null });
  });
  it('line: one point per period; fewer than two is empty', () => {
    const s = [{ label: 'Q1', value: 1 }, { label: 'Q2', value: 2 }];
    expect(homeCardView(card({ kind: 'line', series: s }))).toMatchObject({ shape: 'line', labels: ['Q1', 'Q2'], data: [1, 2], empty: false });
    expect(homeCardView(card({ kind: 'line', series: [s[0]] }))).toMatchObject({ empty: true });
  });
  it('bars by zone and by district are the same bars', () => {
    const by = [{ name: 'North', value: 5 }, { name: 'South', value: 7 }];
    for (const kind of ['bars_zone', 'bars_district'] as const) {
      expect(homeCardView(card({ kind, by }))).toMatchObject({ shape: 'bar', data: [{ label: 'North', value: 5 }, { label: 'South', value: 7 }] });
    }
  });
  it('donut: zero slices are left out and the centre is the total', () => {
    expect(homeCardView(card({ kind: 'donut', by: [{ name: 'N', value: 3 }, { name: 'S', value: 0 }, { name: 'E', value: 4 }] }))).toMatchObject({ shape: 'donut', total: 7, data: [{ label: 'N', value: 3 }, { label: 'E', value: 4 }] });
  });
  it('a sample card says so', () => {
    expect(homeCardView(card({ sample: true })).sample).toBe(true);
    expect(homeCardView(card({})).sample).toBe(false);
  });
  it('percent change uses the size of the previous figure', () => {
    expect(pctChange(50, 100)).toBe(-50);
    expect(pctChange(5, -10)).toBe(150);
  });
});

describe('F7 requests and reviews', () => {
  it('lists the units of the account once each', () => {
    const u = { key: 'youth', name: 'Youth', kind: 'department' };
    expect(myUnits({ all_postings: [{ unit: u }, { unit: null }, { unit: u }, { unit: { key: 'pres', name: 'President', kind: 'office' } }] })).toEqual([u, { key: 'pres', name: 'President', kind: 'office' }]);
    expect(myUnits(null)).toEqual([]);
  });
  it('the timeline marks done, current and todo; a side exit marks nothing', () => {
    expect(timeline('in_review').map((s) => s.state)).toEqual(['done', 'done', 'current', 'todo', 'todo']);
    expect(timeline('declined').every((s) => s.state === 'todo')).toBe(true);
  });
  it('closed requests take no more scans; scans may be added until the build is in review', () => {
    expect(isClosed('published')).toBe(true);
    expect(isClosed('building')).toBe(false);
    expect(canAddScans('open')).toBe(true);
    expect(canAddScans('in_review')).toBe(false);
  });
  it('scans: JPEG, PNG or PDF up to 5 MB', () => {
    expect(scanProblem({ type: 'image/png', size: 1000 })).toBeNull();
    expect(scanProblem({ type: 'application/pdf', size: 5 * 1024 * 1024 })).toBeNull();
    expect(scanProblem({ type: 'image/gif', size: 1 })).toBe('type');
    expect(scanProblem({ type: 'image/jpeg', size: 5 * 1024 * 1024 + 1 })).toBe('size');
  });
  it('words a diff entry by where it is and what it is', () => {
    expect(changeLine({ path: 'sections[b].fields[b2].label.en', kind: 'changed', before: 'Old', after: 'New' })).toEqual({
      kind: 'changed', where: [{ list: 'sections', id: 'b' }, { list: 'fields', id: 'b2' }], property: 'label.en', before: 'Old', after: 'New',
    });
    expect(changeLine({ path: 'sections[g].columns[c1]', kind: 'added', before: null, after: { key: 'c1', type: 'integer', label: { en: 'Members' } } })).toMatchObject({ property: '', after: 'Members (integer)' });
    expect(changeLine({ path: 'sections[g]', kind: 'added', before: null, after: { key: 'g', layout: 'matrix' } }).after).toBe('g (matrix)');
    expect(changeLine({ path: 'pages[0]', kind: 'removed', before: 'x', after: null }).where).toEqual([{ list: 'pages', id: '0' }]);
  });
});

describe('F9 import report', () => {
  it('splits errors, warnings and left-out rows', () => {
    const r = importReport({
      issues: [{ path: 'a', message: 'x', severity: 'error' }, { path: 'b', message: 'y', severity: 'warning' }, { path: null, message: 'z' }],
      warnings: [{ code: 'unknown_unit', key: 'zz' }],
    });
    expect(r.errors).toHaveLength(2);
    expect(r.warnings).toHaveLength(1);
    expect(r.dropped).toEqual([{ code: 'unknown_unit', key: 'zz' }]);
  });
});

describe('F10 audit detail', () => {
  it('lines up before and after by key', () => {
    expect(beforeAfterRows({ status: 'published', retired_from: null }, { status: 'retired', retired_from: '2027-01-01' })).toEqual([
      { label: 'status', before: 'published', after: 'retired' },
      { label: 'retired_from', before: '', after: '2027-01-01' },
    ]);
  });
  it('a plain value is one row', () => {
    expect(beforeAfterRows('a', 'b')).toEqual([{ label: '', before: 'a', after: 'b' }]);
  });
  it('shows changes and the other facts, never a secret', () => {
    const d = auditDetail({ version: 3, checksum: 'abc', token: 'SECRET', before: { state: 'draft' }, after: { state: 'in_review' }, changes: [{ path: 'sections[a].title.en', before: 'A', after: 'B' }], truncated: true });
    expect(d.rows).toEqual([{ label: 'state', before: 'draft', after: 'in_review' }]);
    expect(d.changes).toEqual([{ label: 'sections[a].title.en', before: 'A', after: 'B' }]);
    expect(d.facts).toEqual([{ label: 'version', value: '3' }, { label: 'checksum', value: 'abc' }]);
    expect(d.truncated).toBe(true);
  });
  it('an old row without meta has no detail', () => {
    expect(auditDetail(null)).toEqual({ rows: [], changes: [], facts: [], truncated: false });
  });
});
