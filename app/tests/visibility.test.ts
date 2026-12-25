/**
 * Visibility rules (L107, L121) against the shared vectors in tests/visibility-vectors.json (the root; Pest
 * runs the same file). The server resolves `$key` as any scalar or list field of the form
 * (SubmissionContext::findScalar); these cases use nested answers as real reports have them.
 */
import { existsSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';

import { describe, expect, it, vi } from 'vitest';

import { nextSectionLabel, sectionHeadingText, stepName, validLetter } from '../src/features/forms/sectionLabel';
import { confirmationText, signOffConfirmations } from '../src/features/forms/signOff';
import { isVisible } from '../src/features/forms/visibility';
import { missingFields } from '../src/features/forms/missing';
import { sectionProgress } from '../src/features/forms/progress';
import { ratingMode } from '../src/features/forms/fieldValue';
import type { SectionDef } from '../src/features/forms/types';

vi.mock('../src/i18n', () => ({ default: { language: 'en' } }));

type Vec = { name: string; answers: Record<string, unknown>; rule: string; visible: boolean };
// The shared file is at the repository root (L121). Until the backend's move lands, the app's own copy is read.
const shared = resolve(__dirname, '../../tests/visibility-vectors.json');
const data = JSON.parse(readFileSync(existsSync(shared) ? shared : resolve(__dirname, 'visibility-vectors.json'), 'utf8')) as { cases: Vec[] };

describe('visibility vectors', () => {
  for (const v of data.cases) {
    it(v.name, () => {
      expect(isVisible(v.rule, undefined, v.answers)).toBe(v.visible);
    });
  }
});

describe('section rules over real nested answers', () => {
  const answers = { a: { has_school: true } };
  const sectionB: SectionDef = { key: 'b', layout: 'fields', visible_if: '$has_school = true', fields: [{ key: 'x', type: 'text', required: true }] };

  it('a section reading a field of another section is visible, counted and required', () => {
    expect(isVisible(sectionB.visible_if, undefined, answers)).toBe(true);
    expect(sectionProgress(sectionB, {}, answers)).toEqual({ done: 0, total: 1 });
    expect(missingFields(sectionB, {}, 3, answers)).toHaveLength(1);
  });

  it('a field rule reads a field in another section', () => {
    expect(isVisible('$n > 3', { other: 1 }, { a: { n: 5 }, b: { other: 1 } })).toBe(true);
  });

  it('the stepper tick works: a visible_if section reaches done = total when `all` is passed', () => {
    expect(sectionProgress(sectionB, { x: 'ok' }, answers)).toEqual({ done: 1, total: 1 });
  });
});

describe('section headings (L107)', () => {
  it('draws letter and title, and does not repeat a letter a translation already carries', () => {
    expect(sectionHeadingText({ letter: 'B', title: 'PASTORAL MINISTRY' })).toBe('B. PASTORAL MINISTRY');
    expect(sectionHeadingText({ letter: 'B', title: 'B. PASTORAL MINISTRY' })).toBe('B. PASTORAL MINISTRY');
    expect(sectionHeadingText({ title: 'GENERAL' })).toBe('GENERAL');
  });

  it('the Next label keeps the whole first word of the title', () => {
    const s = { letter: 'B', title: 'PASTORAL MINISTRY AND CHURCH VISITATION' };
    expect(nextSectionLabel(s, 1)).toBe('B PASTORAL MINISTRY');
    expect(nextSectionLabel({ letter: 'D', title: 'DECLARATION' }, 3)).toBe('D DECLARATION');
    expect(nextSectionLabel({ letter: 'B', title: 'B. PASTORAL MINISTRY' }, 1)).toBe('B PASTORAL MINISTRY');
    // never the internal id (R5)
    expect(nextSectionLabel({ title: 'EXTRA', id: 'GRID' } as never, 4)).toBe('EXTRA');
    expect(nextSectionLabel({ title: 'EXTRA' }, 4)).toBe('EXTRA');
    expect(nextSectionLabel({ id: 'DECL' } as never, 4)).toBe('');
  });

  it('an internal id in the letter is not a letter: the short title is used (images defect 2)', () => {
    expect(nextSectionLabel({ letter: 'DECL', title: 'DECLARATION' }, 1)).toBe('DECLARATION');
    expect(validLetter('GRID')).toBe('');
    expect(validLetter('N')).toBe('N');
  });

  it('stepName: letter, else short title, else Sign-off / Preview on the last step, else the number', () => {
    expect(stepName({ letter: 'N', title: 'DECLARATION', layout: 'fields' }, 13, 15)).toEqual({ kind: 'letter', text: 'N' });
    expect(stepName({ letter: 'GRID', title: 'DISTRICT CHURCH STATISTICS AND MORE', layout: 'church_table' }, 0, 2)).toEqual({ kind: 'title', text: 'DISTRICT CHURCH STATISTICS' });
    expect(stepName({ layout: 'sign_off' }, 14, 15)).toEqual({ kind: 'sign_off' });
    expect(stepName({ layout: 'fields' }, 1, 2)).toEqual({ kind: 'preview' });
    expect(stepName({ layout: 'fields' }, 3, 15)).toEqual({ kind: 'number', n: 4 });
  });
});

describe('rating mode', () => {
  it('a joined bar only for a few points; more wrap as pills', () => {
    expect(ratingMode(5)).toBe('joined');
    expect(ratingMode(6)).toBe('pills');
    expect(ratingMode(11)).toBe('pills');
  });
});

describe('sign_off confirmations come from the submission, not the answers', () => {
  it('maps submitter, treasurer, pastor and receiver', () => {
    const c = signOffConfirmations({
      sent: { by: { id: 7, name: 'Pr. Kato' }, at: '2027-01-05T10:00:00Z' },
      submitted_at: '2027-01-05T10:00:00Z',
      received_at: '2027-01-07T08:00:00Z',
      sign_off: { treasurer: { by: 'T. Mary', at: '2027-01-04T09:00:00Z' }, pastor: null },
    });
    expect(confirmationText(c.submitter)).toBe('Pr. Kato · 2027-01-05');
    expect(confirmationText(c.treasurer)).toBe('T. Mary · 2027-01-04');
    expect(confirmationText(c.pastor)).toBeNull();
    expect(confirmationText(c.receiver)).toBe('2027-01-07');
  });

  it('a draft has no confirmations', () => {
    expect(signOffConfirmations({ sent: null, submitted_at: null, received_at: null, sign_off: null })).toEqual({});
  });
});
