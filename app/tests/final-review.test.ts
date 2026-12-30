/** L348: the app review's fixes: the church a new draft is for, the audit queue, and who may fill a report. */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';

import { mayFillReport } from '../src/features/forms/fillRights';
import { askedChurch, continueHref } from '../src/features/treasury/live/church';
import { stepBack } from '../src/features/treasury/live/markState';

const source = (file: string) => readFileSync(resolve(__dirname, '../src', file), 'utf8');
const two = [{ id: 3, name: 'A' }, { id: 4, name: 'B' }];

describe('continue opens the week of its own church', () => {
  const item = { submission_id: null, form: { key: 'church_weekly' }, period: { id: 71 }, subject: { type: 'church', id: 4 } };

  it('carries the church to the new draft', () => {
    expect(continueHref(item)).toBe('/(app)/forms/new?form=church_weekly&period=71&church=4');
    expect(continueHref({ ...item, subject: { type: 'district', id: 2 } })).toBe('/(app)/forms/new?form=church_weekly&period=71');
    expect(continueHref({ ...item, submission_id: 9 })).toBe('/(app)/forms/9');
    expect(source('app/(app)/_layout.tsx')).toContain('router.push(continueHref(urgent) as never)');
  });

  it('takes the church asked for only when it is theirs', () => {
    expect(askedChurch('4', two, 3)).toBe(4);
    expect(askedChurch('9', two, 3)).toBe(3);
    expect(askedChurch(undefined, two, 3)).toBe(3);
    expect(source('app/(app)/forms/[id]/index.tsx')).toContain('askedChurch(params.church, churches, currentOne?.id)');
  });
});

describe('the audit queue', () => {
  it('steps back from a later page left empty', () => {
    expect(stepBack(2, 0)).toBe(1);
    expect(stepBack(1, 0)).toBe(1);
    expect(stepBack(2, 3)).toBe(2);
  });

  it('keeps the error with the queue, closes the dialog on success, and reads the lists again', () => {
    const marks = source('features/treasury/live/AuditMarks.tsx');
    expect(marks).toContain('showChurch shared={decide}');
    expect(marks).toContain('onSuccess: () => setAsking(null)');
    expect(marks).not.toContain('onSettled');
    expect(source('features/treasury/live/api.ts')).toContain("['submissions'], ['submissions-grouped'], ['treasury', 'weekly']");
  });
});

describe('who may fill a returned report', () => {
  const church = (id: number) => ({ post_type: 'church', church: { id, name: `Church ${id}` } });
  const treasurer = { roles: ['church_treasurer'], postings: [], all_postings: [church(3)] };
  const pastor = { roles: ['district_pastor'], postings: [{ district: { id: 7 } }], all_postings: [] };
  const officer = { roles: ['executive_treasurer'], postings: [], all_postings: [] };
  const weekly = { subject: { type: 'church', id: 3 }, district_id: 7, zone_id: 1, definition: { filler: 'treasury' as const } };
  const district = { subject: { type: 'district', id: 7 }, district_id: 7, zone_id: 1 };

  it('goes by the server’s word when it is sent', () => {
    expect(mayFillReport(officer, { ...weekly, can: { fill: true } })).toBe(true);
    expect(mayFillReport(treasurer, { ...weekly, can: { fill: false } })).toBe(false);
  });

  it('otherwise goes by the person’s own subjects', () => {
    expect(mayFillReport(treasurer, weekly)).toBe(true);
    expect(mayFillReport({ ...treasurer, all_postings: [church(4)] }, weekly)).toBe(false);
    expect(mayFillReport(pastor, weekly)).toBe(false);
    expect(mayFillReport(officer, weekly)).toBe(false);
    expect(mayFillReport(pastor, district)).toBe(true);
    expect(mayFillReport(officer, district)).toBe(false);
    expect(mayFillReport({ roles: ['system_owner'], reading_conference: { name: 'CUC' }, postings: [{ district: { id: 7 } }] }, district)).toBe(false);
    const zone = { subject: { type: 'zone', id: 1 }, district_id: null, zone_id: 1 };
    expect(mayFillReport({ roles: ['zone_leader'], zone_leaderships: [{ zone: { id: 1 } }] }, zone)).toBe(true);
    expect(mayFillReport({ roles: ['zone_leader'], zone_leaderships: [{ zone: { id: 1 }, type: 'station' }] }, zone)).toBe(false);
  });

  it('gates the fill screen, and My Forms for a system owner', () => {
    expect(source('app/(app)/forms/[id]/index.tsx')).toContain('(unsent && !readsOnly)');
    expect(source('app/(app)/forms/index.tsx')).toContain('if (reader) return <NoAccess />;');
  });
});
