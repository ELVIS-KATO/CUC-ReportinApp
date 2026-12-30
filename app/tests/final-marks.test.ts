/** L345: the treasurer's read-only marks page, and the Executive Treasurer's Home card. */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';

import { marksChurch, postedChurches } from '../src/features/treasury/live/church';
import { AWAITING_COUNT_PATH, churchMarksPath, marksRedirect } from '../src/features/treasury/live/markState';
import { maySeeGiverNames } from '../src/features/treasury/live/model';

const church = (id: number) => ({ post_type: 'church', church: { id, name: `Church ${id}` } });
const treasurer = { roles: ['church_treasurer'], all_postings: [church(3), church(4), { post_type: 'unit', church: null }] };
const auditor = { roles: ['church_auditor'], all_postings: [] };
const source = (file: string) => readFileSync(resolve(__dirname, '../src', file), 'utf8');

describe('the marks page', () => {
  it('shows the current church, or one asked for that is not theirs', () => {
    const posted = postedChurches(treasurer);
    expect(posted.map((c) => c.id)).toEqual([3, 4]);
    expect(marksChurch(undefined, posted, 4)).toBe(4);
    // A notice for one of their own makes it current (the screen sets it); one for another church is shown as asked.
    expect(marksChurch('3', posted, 4)).toBe(4);
    expect(marksChurch('9', posted, 4)).toBe(9);
    expect(marksChurch('9', [], undefined)).toBe(9);
    expect(marksChurch(undefined, [], undefined)).toBeUndefined();
    expect(churchMarksPath(3)).toContain('returned');
  });

  it('takes the notice of everyone but the church’s auditor', () => {
    const to = '/(app)/treasury/audit-marks?church=3';
    expect(marksRedirect(treasurer, 3, false, true)).toBe(to);
    // A treasurer who audits other churches still reads their own church's marks here.
    expect(marksRedirect(treasurer, 3, true, true)).toBe(to);
    expect(marksRedirect(treasurer, 9, true, true)).toBeNull();
    expect(marksRedirect(auditor, 3, true, true)).toBeNull();
    expect(marksRedirect({ roles: ['it_admin'] }, 3, false, false)).toBeNull();
  });

  it('is closed to the IT admin and the system owners, and offers no decision', () => {
    expect(maySeeGiverNames(['system_owner'], () => true)).toBe(false);
    expect(maySeeGiverNames(['it_admin'], () => true)).toBe(false);
    expect(maySeeGiverNames(['church_treasurer'], () => true)).toBe(true);
    expect(source('features/treasury/live/AuditMarksScreen.tsx')).toContain('<MarkPanel key={m.id} mark={m} readOnly />');
    expect(source('features/treasury/live/AuditMarks.tsx')).toContain('!readOnly && (mark.can.approve || mark.can.return)');
  });
});

describe('the Home card', () => {
  const card = source('features/treasury/live/AuditMarksCard.tsx');

  it('asks for the count alone, only with the approval permission, and hides at none', () => {
    expect(AWAITING_COUNT_PATH).toBe('audit/periods?status=awaiting&per_page=1');
    expect(card).toContain("useAwaitingCount(can('audit.periods.approve'))");
    expect(card).toContain('if (count === 0) return null;');
    expect(card).toContain("'/(app)/workspace?tab=audit_marks'");
    expect(source('features/dashboards/OfficerHome.tsx')).toContain('<AuditMarksCard />');
  });

  it('counts in words', () => {
    const audit = JSON.parse(source('i18n/en.json')).p11.audit;
    expect(audit.card_one).toBe('{{count}} audit mark awaiting your approval');
    expect(audit.card_other).toBe('{{count}} audit marks awaiting your approval');
  });
});
