import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';

import {
  actionKey, canCancelRetirement, cancelsPendingMove, contactVisible, errorCodeKey, errorField, importRowMessages, refusalSentence, startFailText,
} from '../src/features/structure/model';
import { registerReviewKey as registerReviewKeyForTest } from '../src/lib/registration';

class ApiError extends Error {
  constructor(public status: number, public code: string, message: string, public fields?: Record<string, string[]>, public details?: unknown) {
    super(message);
  }
}

const TODAY = '2026-12-24';
const say = (k: string) => `[${k}]`;

describe('L86: cancel a scheduled retirement', () => {
  it('is offered only while the retirement date is still ahead', () => {
    expect(canCancelRetirement({ retired_on: '2027-01-01' }, TODAY)).toBe(true);
    expect(canCancelRetirement({ retired_on: TODAY }, TODAY)).toBe(false);
    expect(canCancelRetirement({ retired_on: '2026-11-01' }, TODAY)).toBe(false);
    expect(canCancelRetirement({ retired_on: null }, TODAY)).toBe(false);
  });
  it('reads the history action as a plain sentence', () => {
    expect(actionKey('church.retire_cancelled')).toBe('retire_cancelled');
    for (const f of ['en', 'lg']) expect(json(f).structure.action.retire_cancelled).toBe('Retirement cancelled');
  });
  it('words parent_retired as a sentence', () => {
    expect(json('en').structure.err.parent_retired).toMatch(/retire/);
  });
});

describe('L89: subject_retired', () => {
  it.each(['en', 'lg'])('reads "not listed for that period" in %s', (f) => {
    expect(json(f).structure.err.subject_retired).toBe('This district or church is not listed for that period.');
  });
  it('is the sentence of a failed start, other failures keep their message', () => {
    expect(startFailText(new ApiError(422, 'subject_retired', 'raw'), say, 'fallback')).toBe('[structure.err.subject_retired]');
    expect(startFailText(new Error('offline'), say, 'fallback')).toBe('offline');
    expect(startFailText('x', say, 'fallback')).toBe('fallback');
  });
});

describe('L81: contacts that are null show nothing', () => {
  it('hides an empty read-only box, keeps an editable one', () => {
    expect(contactVisible(null, false)).toBe(false);
    expect(contactVisible('', false)).toBe(false);
    expect(contactVisible('  ', false)).toBe(false);
    expect(contactVisible('Jane', false)).toBe(true);
    expect(contactVisible(null, true)).toBe(true);
  });
});

describe('item_retired with a field', () => {
  it('gives the sentence and the field to highlight', () => {
    const e = new ApiError(422, 'item_retired', 'x', {}, { field: 'district_id' });
    expect(refusalSentence(e)).toEqual({ key: 'structure.err.item_retired', field: 'district_id' });
    expect(errorField(e)).toBe('district_id');
    expect(refusalSentence(new ApiError(422, 'item_retired', 'x', {}, null))).toEqual({ key: 'structure.err.item_retired', field: null });
    expect(errorField(new Error('x'))).toBeNull();
  });
});

describe('import rows with error_codes', () => {
  it('uses our sentence for a known code and the API message otherwise', () => {
    const row = { errors: ['The district is retired.', 'Bad value in column x.', 'That date is too early.'], error_codes: ['parent_retired', 'validation_failed', 'date_too_early'] };
    expect(importRowMessages(row, say)).toEqual(['[structure.err.parent_retired]', 'Bad value in column x.', 'That date is too early.']);
    expect(importRowMessages({ errors: ['Old message.'] }, say)).toEqual(['Old message.']);
    expect(errorCodeKey('church_name_taken')).toBe('structure.err.church_name_taken');
    expect(errorCodeKey('nope')).toBeNull();
  });
});

describe('post_retired on the to-fix list', () => {
  it('has a sentence', () => {
    expect(errorCodeKey('post_retired')).toBe('structure.err.post_retired');
    for (const f of ['en', 'lg']) expect(json(f).structure.err.post_retired).toBeTruthy();
  });
});

describe('registration wording by position', () => {
  it('pastors are reviewed by an officer, treasurers approved by the district pastor', () => {
    expect(registerReviewKeyForTest('district_pastor')).toBe('auth.register_sub_pastor');
    expect(registerReviewKeyForTest('associate_pastor')).toBe('auth.register_sub_pastor');
    expect(registerReviewKeyForTest('church_treasurer')).toBe('auth.register_sub_treasurer');
    expect(registerReviewKeyForTest('assistant_treasurer')).toBe('auth.register_sub_treasurer');
  });
  it.each(['en', 'lg'])('has a neutral title and both review lines in %s', (f) => {
    const a = json(f).auth;
    expect(a.register_title).toBe('Create your account');
    expect(a.register_sub_treasurer).toContain('{{approver}}');
    expect(a.register_sub_pastor).toMatch(/officer/);
    expect(JSON.stringify(a)).not.toMatch(/Register as a pastor/);
  });
});

describe('cancel a pending move', () => {
  const pending = { from_date: '2027-01-05' };
  it('is a cancel only for the current parent on the pending date', () => {
    expect(cancelsPendingMove(pending, 10, 10, '2027-01-05')).toBe(true);
    expect(cancelsPendingMove(pending, 10, 10, '2027-01-06')).toBe(false);
    expect(cancelsPendingMove(pending, 10, 11, '2027-01-05')).toBe(false);
    expect(cancelsPendingMove(pending, 10, null, '2027-01-05')).toBe(false);
    expect(cancelsPendingMove(null, 10, 10, '2027-01-05')).toBe(false);
  });
  it('has the wording', () => {
    for (const f of ['en', 'lg']) {
      expect(json(f).structure.preview_cancel_pending).toBe('Cancels the pending move to {{to}} on {{date}}.');
      expect(json(f).structure.confirm_cancel_move).toBe('Cancel the move');
    }
  });
});

function json(f: string) {
  return JSON.parse(readFileSync(resolve(__dirname, `../src/i18n/${f}.json`), 'utf8')) as {
    structure: { err: Record<string, string>; action: Record<string, string> } & Record<string, string>;
    auth: Record<string, string>;
  };
}
