import { describe, expect, it, vi } from 'vitest';

// types.ts reads the app language from i18next, which needs the Expo runtime; the rules under test do not.
vi.mock('../src/i18n', () => ({ default: { language: 'en' } }));

import {
  blankValue, choiceMode, fieldIssue, isMonth, maskMonth, normType, orderedSelection, ratingScale, toggleOption,
} from '../src/features/forms/fieldValue';
import { bottomBarPadding, clampSection, fillLayout, overallPercent } from '../src/features/forms/fillLayout';
import { missingFields } from '../src/features/forms/missing';
import { sectionProgress } from '../src/features/forms/progress';
import type { FieldDef, SectionDef } from '../src/features/forms/types';
import { isVisible, visibleItems } from '../src/features/forms/visibility';

const opts = (...v: string[]) => v.map((x) => ({ value: x, label: x.toUpperCase() }));

describe('field values and messages', () => {
  it('upgrades the client-only choice type', () => {
    expect(normType('choice')).toBe('single_choice');
    expect(normType(undefined)).toBe('text');
    expect(normType('rating')).toBe('rating');
  });

  it('single_choice and multi_choice refuse unknown options', () => {
    const one: FieldDef = { key: 'k', type: 'single_choice', options: opts('a', 'b') };
    expect(fieldIssue(one, 'a')).toBeNull();
    expect(fieldIssue(one, 'z')).toEqual({ key: 'forms.err_option' });
    const many: FieldDef = { key: 'k', type: 'multi_choice', options: opts('a', 'b') };
    expect(fieldIssue(many, ['a', 'b'])).toBeNull();
    expect(fieldIssue(many, ['a', 'z'])).toEqual({ key: 'forms.err_option' });
    expect(fieldIssue(many, 'a')).toEqual({ key: 'forms.err_option' });
  });

  it('checkbox_group stores an array in option order', () => {
    const f: FieldDef = { key: 'k', type: 'checkbox_group', options: opts('a', 'b', 'c') };
    const picked = toggleOption(toggleOption([], 'c'), 'a');
    expect(orderedSelection(f.options, picked)).toEqual(['a', 'c']);
    expect(toggleOption(['a', 'c'], 'a')).toEqual(['c']);
    expect(fieldIssue(f, ['a', 'c'])).toBeNull();
    expect(fieldIssue(f, ['x'])).toEqual({ key: 'forms.err_option' });
  });

  it('blank values never raise an issue (required is checked elsewhere)', () => {
    const f: FieldDef = { key: 'k', type: 'month' };
    for (const v of [null, undefined, '', []]) {
      expect(blankValue(v)).toBe(true);
      expect(fieldIssue(f, v)).toBeNull();
    }
  });

  it('month is YYYY-MM', () => {
    const f: FieldDef = { key: 'k', type: 'month' };
    expect(isMonth('2026-03')).toBe(true);
    expect(isMonth('2026-13')).toBe(false);
    expect(isMonth('2026-3')).toBe(false);
    expect(fieldIssue(f, '2026-03')).toBeNull();
    expect(fieldIssue(f, '2026-00')).toEqual({ key: 'forms.err_month' });
    expect(maskMonth('202603')).toBe('2026-03');
    expect(maskMonth('2026')).toBe('2026');
    expect(maskMonth('20a26-0')).toBe('2026-0');
    expect(maskMonth('2026031')).toBe('2026-03');
  });

  it('rating scale, default 1 to 5, custom step, bounds', () => {
    expect(ratingScale({})).toEqual([1, 2, 3, 4, 5]);
    expect(ratingScale({ min: 0, max: 10, step: 5 })).toEqual([0, 5, 10]);
    const f: FieldDef = { key: 'k', type: 'rating', min: 1, max: 4 };
    expect(fieldIssue(f, 4)).toBeNull();
    expect(fieldIssue(f, '3')).toBeNull();
    expect(fieldIssue(f, 5)).toEqual({ key: 'forms.err_rating', params: { min: 1, max: 4 } });
    expect(fieldIssue(f, 2.5)).not.toBeNull();
  });

  it('numbers: min, max, integer and zero', () => {
    const f: FieldDef = { key: 'k', type: 'integer', min: 1, max: 9, zero: 'not_allowed' };
    expect(fieldIssue(f, 5)).toBeNull();
    expect(fieldIssue(f, 0)).toEqual({ key: 'forms.err_min', params: { min: 1 } });
    expect(fieldIssue(f, 10)).toEqual({ key: 'forms.err_max', params: { max: 9 } });
    expect(fieldIssue(f, 2.5)).toEqual({ key: 'forms.err_integer' });
    expect(fieldIssue({ key: 'k', type: 'currency', zero: 'not_allowed' }, 0)).toEqual({ key: 'forms.err_zero' });
    expect(fieldIssue({ key: 'k', type: 'decimal' }, 'abc')).toEqual({ key: 'forms.err_number' });
  });

  it('chooses segmented for up to four short options, combobox otherwise', () => {
    expect(choiceMode(opts('a', 'b', 'c'))).toBe('segmented');
    expect(choiceMode(opts('a', 'b', 'c', 'd', 'e'))).toBe('combobox');
    expect(choiceMode([{ label: 'A very long option label here' }, { label: 'b' }])).toBe('combobox');
    expect(choiceMode([])).toBe('combobox');
    expect(choiceMode([{ label: { en: 'Yes', lg: 'Yee' } }, { label: 'No' }])).toBe('segmented');
  });
});

describe('visible_if', () => {
  it('no rule means visible', () => {
    expect(isVisible(undefined, {})).toBe(true);
    expect(isVisible('', {})).toBe(true);
  });

  it('evaluates against the container, then the whole answers', () => {
    expect(isVisible("$has_land == 'yes'", { has_land: 'yes' })).toBe(true);
    expect(isVisible("$has_land == 'yes'", { has_land: 'no' })).toBe(false);
    expect(isVisible("$has_land == 'yes'", {})).toBe(false); // blank is not yes
    expect(isVisible('$n > 3', { n: 5 })).toBe(true);
    expect(isVisible('$n > 3', undefined, { n: 5 })).toBe(true);
    expect(isVisible('$n > 3', { n: 1 }, { n: 5 })).toBe(false); // container wins
  });

  it('a broken rule leaves the item visible', () => {
    expect(isVisible('$a +* (', {})).toBe(true);
  });

  it('filters items', () => {
    const items = [{ key: 'a' }, { key: 'b', visible_if: "$a == 'x'" }];
    expect(visibleItems(items, { a: 'x' }).map((i) => i.key)).toEqual(['a', 'b']);
    expect(visibleItems(items, { a: 'y' }).map((i) => i.key)).toEqual(['a']);
  });
});

describe('progress and missing with hidden items', () => {
  const section: SectionDef = {
    key: 's', layout: 'fields',
    fields: [
      { key: 'a', type: 'yes_no', required: true },
      { key: 'why', type: 'text', required: true, label: 'why', visible_if: '$a == false' },
      { key: 'note', type: 'static_text' },
      { key: 'tags', type: 'checkbox_group', options: opts('x', 'y') },
    ],
  };

  it('counts visible inputs only; static text never counts', () => {
    expect(sectionProgress(section, { a: true })).toEqual({ done: 1, total: 2 });
    expect(sectionProgress(section, { a: false, why: 'late' })).toEqual({ done: 2, total: 3 });
  });

  it('an empty checkbox group is not filled', () => {
    expect(sectionProgress(section, { a: true, tags: [] })).toEqual({ done: 1, total: 2 });
    expect(sectionProgress(section, { a: true, tags: ['x'] })).toEqual({ done: 2, total: 2 });
  });

  it('keeps a hidden value but does not count or require it', () => {
    const data = { a: true, why: 'kept' };
    expect(sectionProgress(section, data)).toEqual({ done: 1, total: 2 });
    expect(missingFields(section, { a: true })).toEqual([]);
    expect(missingFields(section, { a: false })).toEqual(['why is empty.']);
    expect(data.why).toBe('kept');
  });

  it('a hidden section counts nothing', () => {
    const hidden: SectionDef = { ...section, visible_if: '$gate == true' };
    expect(sectionProgress(hidden, { a: true }, { gate: false })).toEqual({ done: 0, total: 0 });
    expect(sectionProgress(hidden, { a: true }, { gate: true })).toEqual({ done: 1, total: 2 });
    expect(missingFields(hidden, {}, 3, { gate: false })).toEqual([]);
  });

  it('a column rule is decided once per table, not per row', () => {
    const grid: SectionDef = {
      key: 'g', layout: 'church_table',
      columns: [
        { key: 'open', type: 'yes_no' },
        { key: 'why', type: 'text', visible_if: '$open == false' },
      ],
    };
    // `open` is found as a scalar of the form (spec 7.2): the table's own rows are not scalar fields.
    expect(sectionProgress(grid, { r1: { open: true }, r2: { open: false } }, { other: { open: false } })).toEqual({ done: 2, total: 4 });
    expect(sectionProgress(grid, { r1: { open: true }, r2: { open: false } }, { other: { open: true } })).toEqual({ done: 2, total: 2 });
  });

  it('overall percent ignores sections that contribute nothing', () => {
    expect(overallPercent([{ done: 1, total: 2 }, { done: 0, total: 0 }])).toBe(50);
    expect(overallPercent([])).toBe(0);
  });
});

describe('phone fill layout (L115)', () => {
  it('phone: fixed chrome, 48 px inputs, 16 px text', () => {
    expect(fillLayout(390)).toEqual({ stepper: true, fixedChrome: true, inputMinHeight: 48, inputFontSize: 16 });
  });
  it('tablet keeps the stepper without fixed chrome; desktop shows every section', () => {
    expect(fillLayout(768)).toMatchObject({ stepper: true, fixedChrome: false, inputMinHeight: 44 });
    expect(fillLayout(1440)).toMatchObject({ stepper: false, fixedChrome: false });
  });
  it('bottom bar padding follows the inset with a floor', () => {
    expect(bottomBarPadding(0)).toBe(12);
    expect(bottomBarPadding(34)).toBe(34);
  });
  it('clamps the section index when sections disappear', () => {
    expect(clampSection(5, 3)).toBe(2);
    expect(clampSection(1, 3)).toBe(1);
    expect(clampSection(2, 0)).toBe(0);
  });
});
