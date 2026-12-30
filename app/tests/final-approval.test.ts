/** L342.1: the Executive Treasurer's approval of the auditor's mark, as the app asks for it. */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';

import { awaitingPath, churchMarksPath, decisionRequest, MARK_TONE, markStatusKey, REASON } from '../src/features/treasury/live/markState';
import { notificationHref, pushHref } from '../src/features/notifications/href';

describe('the decision on a mark', () => {
  it('approves with or without a note', () => {
    expect(decisionRequest(12, 'approve', '  ')).toEqual({ path: 'audit/periods/12/approve', body: {} });
    expect(decisionRequest(12, 'approve', ' Seen ')).toEqual({ path: 'audit/periods/12/approve', body: { note: 'Seen' } });
    expect(decisionRequest(12, 'approve', 'x'.repeat(REASON.max + 1))).toBeNull();
  });

  it('returns only with a reason of 2 to 1,000 characters', () => {
    expect(decisionRequest(12, 'return', ' a ')).toBeNull();
    expect(decisionRequest(12, 'return', 'x'.repeat(1001))).toBeNull();
    expect(decisionRequest(12, 'return', ' no ')).toEqual({ path: 'audit/periods/12/return', body: { reason: 'no' } });
    expect(decisionRequest(12, 'return', 'x'.repeat(1000))?.body.reason).toHaveLength(1000);
  });

  it('asks for the returned marks of a church and for the queue', () => {
    expect(churchMarksPath(3)).toBe('audit/periods?church=3&status=awaiting,approved,returned');
    expect(awaitingPath(2)).toBe('audit/periods?status=awaiting&page=2');
  });

  it('names every state in words, in both languages', () => {
    for (const lang of ['en', 'lg']) {
      const text = JSON.parse(readFileSync(resolve(__dirname, `../src/i18n/${lang}.json`), 'utf8'));
      for (const status of Object.keys(MARK_TONE) as (keyof typeof MARK_TONE)[]) {
        const [a, b, c] = markStatusKey(status).split('.') as [string, string, string];
        expect(text[a][b][c]).toBeTruthy();
      }
    }
  });
});

describe('the notices of the approval', () => {
  const data = { church_id: 3, period_id: 41, audited_period_id: 12 };
  it('a waiting mark opens the workspace’s marks; a decision opens the church’s', () => {
    expect(notificationHref({ type: 'period_audit_awaiting', data })).toBe('/(app)/workspace?tab=audit_marks');
    expect(notificationHref({ type: 'period_audit_approved', data })).toBe('/(app)/audit/3?tab=audited');
    expect(notificationHref({ type: 'period_audit_returned', data })).toBe('/(app)/audit/3?tab=audited');
    expect(pushHref({ type: 'period_audit_awaiting', ...data })).toBe('/(app)/workspace?tab=audit_marks');
  });
});
