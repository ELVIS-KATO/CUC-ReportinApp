/** L346: one current church for the flow of a treasurer posted to two or more. */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it, vi } from 'vitest';

import { filterParams } from '../src/features/reports/api';
import { cardChurch, currentChurch, draftBody, draftChurchId, ofChurch, postedChurches, subjectChurchId } from '../src/features/treasury/live/church';
import { churchChoiceKey, userPrefix } from '../src/offline/owner';
import { wipeUser } from '../src/offline/person';
import { storage } from '../src/offline/storage';

vi.mock('../src/lib/api', () => ({ api: vi.fn() }));

const posting = (id: number) => ({ post_type: 'church', church: { id, name: `Church ${id}` } });
const two = postedChurches({ all_postings: [posting(3), posting(4), posting(4), { post_type: 'unit', church: null }] });
const one = postedChurches({ all_postings: [posting(3)] });
const source = (file: string) => readFileSync(resolve(__dirname, '../src', file), 'utf8');

describe('the current church', () => {
  it('is the remembered one, and the first posting when that is no longer theirs', () => {
    expect(two.map((c) => c.id)).toEqual([3, 4]);
    expect(currentChurch(4, two)?.id).toBe(4);
    expect(currentChurch(9, two)?.id).toBe(3);
    expect(currentChurch(null, two)?.id).toBe(3);
    expect(currentChurch(4, [])).toBeUndefined();
  });

  it('goes with a two-church treasurer’s draft, and with a one-church treasurer’s it does not', () => {
    expect(draftBody(draftChurchId(two, 4))).toEqual({ church_id: 4 });
    expect(draftBody(draftChurchId(one, 3))).toEqual({});
    expect(source('features/forms/api.ts')).toContain("method: 'POST', body: draftBody(churchId)");
    expect(source('features/treasury/live/OpenWeek.tsx')).toContain('churchId: draftChurchId(churches, church?.id)');
  });

  it('narrows lists to its own reports, keeping other subjects', () => {
    const items = [
      { id: 1, subject: { type: 'church', id: 3 } },
      { id: 2, subject: { type: 'church', church: { id: 4 } } },
      { id: 3, subject: { type: 'district', id: 7 } },
    ];
    expect(ofChurch(items, two, 4).map((i) => i.id)).toEqual([2, 3]);
    expect(ofChurch(items, one, 3).map((i) => i.id)).toEqual([1, 2, 3]);
    expect(subjectChurchId(items[2]!.subject)).toBeUndefined();
  });

  it('is named on a church report’s card only when there are two to tell apart', () => {
    const subject = { type: 'church', id: 4, name: 'Church 4' };
    expect(cardChurch(two, subject)).toBe('Church 4');
    expect(cardChurch(one, subject)).toBeUndefined();
    expect(cardChurch(two, { type: 'district', id: 7 })).toBeUndefined();
    expect(cardChurch(two, { type: 'church', id: 4 })).toBeUndefined();
    expect(source('features/dashboards/Reminders.tsx')).toContain('cardChurch(churches, item.subject)');
    expect(source('app/(app)/forms/index.tsx')).toContain('cardChurch(useCurrentChurch().churches, item.subject)');
  });

  it('is asked for by History, so the pages and the total are the church’s own', () => {
    expect(filterParams({ form: 'church_weekly', church: 4 }).toString()).toBe('form=church_weekly&church=4');
    expect(source('features/treasury/live/HistoryScreen.tsx')).toContain('useSubmissions({ form, church: church?.id }');
  });

  it('is remembered for each person, through sign-out, and goes when their data is wiped', async () => {
    const kept = new Map<string, string>();
    const local = {
      getItem: (k: string) => kept.get(k) ?? null,
      setItem: (k: string, v: string) => void kept.set(k, v),
      removeItem: (k: string) => void kept.delete(k),
      key: (i: number) => [...kept.keys()][i] ?? null,
      get length() { return kept.size; },
    };
    Object.defineProperty(globalThis, 'localStorage', { value: local, configurable: true });
    await storage.set(churchChoiceKey(5), 4);
    expect(churchChoiceKey(5).startsWith(userPrefix(5))).toBe(false);
    expect(await storage.get<number>(churchChoiceKey(5))).toBe(4);
    expect(await storage.get<number>(churchChoiceKey(6))).toBeNull();
    await wipeUser(5);
    expect(await storage.get<number>(churchChoiceKey(5))).toBeNull();
    delete (globalThis as { localStorage?: unknown }).localStorage;
  });
});
