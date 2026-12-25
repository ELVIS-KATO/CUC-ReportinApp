import { describe, expect, it } from 'vitest';

import { generateSampleAnswers, sampleValue } from '../src/features/builder/sampleAnswers';
import { runChecks } from '../src/features/builder/testFill';
import { recalculate } from '../src/features/forms/calc';
import type { FormDefinition } from '../src/features/forms/types';

const def: FormDefinition = {
  key: 'demo_q', title: { en: 'Demo' }, cycle: 'quarterly', subject_level: 'district',
  checks: [{ id: 'c1', severity: 'error', expr: '$a > 100', message: { en: 'Too many' } }, { id: 'c2', severity: 'warning', expr: '$a > 1', message: { en: 'More than one' } }],
  sections: [
    { key: 'g', layout: 'fields', fields: [
      { key: 'a', type: 'integer', label: { en: 'A' } },
      { key: 'ok', type: 'yes_no', label: { en: 'Ok' } },
      { key: 'sum', type: 'calculated', label: { en: 'Sum' }, calc: '$a + 1' },
    ] },
    { key: 'm', layout: 'matrix', rows: [{ key: 'r1', label: { en: 'R1' } }, { key: 'r2', label: { en: 'R2' } }], columns: [{ key: 'v', type: 'integer', label: { en: 'V' }, total: 'sum' }] },
    { key: 'ch', layout: 'church_table', columns: [{ key: 'bap', type: 'integer', label: { en: 'Bap' } }] },
    { key: 'rep', layout: 'repeating_table', columns: [{ key: 'who', type: 'text', label: { en: 'Who' } }] },
    { key: 'bl', layout: 'blocks', block_sections: [{ key: 'in', layout: 'fields', fields: [{ key: 'n', type: 'integer', label: { en: 'N' } }] }] },
    { key: 'so', layout: 'sign_off', entries: [{ role: 'submitter' }] },
  ],
};

describe('sample answers have the shapes the renderer and the server read', () => {
  const a = generateSampleAnswers(def);

  it('yes_no is a boolean (spec 6.2)', () => {
    expect(a.g.ok).toBe(true);
    expect(sampleValue({ key: 'x', type: 'yes_no' })).toBe(true);
  });

  it('matrix: {rowKey: {columnKey: value}}', () => {
    expect(Object.keys(a.m)).toEqual(['r1', 'r2']);
    expect(typeof a.m.r1.v).toBe('number');
  });

  it('church_table: church_n rows with a name', () => {
    expect(a.ch.church_1._church_name).toBe('Church A');
    expect(typeof a.ch.church_2.bap).toBe('number');
  });

  it('repeating_table: a list of rows', () => {
    expect(Array.isArray(a.rep)).toBe(true);
    expect(a.rep[0].who).toBe('Sample entry');
  });

  it('blocks: a district block and church blocks, each holding the inner section data', () => {
    expect(a.bl._district.in.n).toBeGreaterThan(0);
    expect(a.bl.church_1._church_name).toBe('Church A');
    expect(a.bl.church_1.in.n).toBeGreaterThan(0);
  });

  it('leaves calculated fields and sign-off out, and recalculates', () => {
    expect(a.g.sum).toBeUndefined();
    expect(a.so).toBeUndefined();
    const r = recalculate(def.sections, a);
    expect(r.g.sum).toBe(6);
    expect(r.m._totals?.v).toBe(11);
  });

  it('respects min and max', () => {
    expect(sampleValue({ key: 'x', type: 'integer', min: 10 })).toBe(10);
    expect(sampleValue({ key: 'x', type: 'integer', min: 10, max: 8 })).toBe(8);
  });
});

describe('test-fill report', () => {
  it('counts the filled fields and the checks a check expression trips', () => {
    const answers = recalculate(def.sections, generateSampleAnswers(def));
    const report = runChecks(def, answers);
    expect(report.total).toBeGreaterThan(0);
    expect(report.sections.map((s) => s.key)).not.toContain('so');
    // a = 5: the warning "$a > 1" is tripped, the error "$a > 100" is not
    expect(report.violations).toEqual([{ id: 'c2', severity: 'warning', message: 'More than one' }]);
  });

  it('a check that cannot be evaluated is not a violation', () => {
    const broken = { ...def, checks: [{ id: 'x', severity: 'error', expr: '$a >', message: { en: 'Broken' } }] };
    expect(runChecks(broken, generateSampleAnswers(broken)).violations).toEqual([]);
  });
});
