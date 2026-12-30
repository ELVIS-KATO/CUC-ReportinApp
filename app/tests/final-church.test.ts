/** L346: one current church for the flow of a treasurer posted to two or more. */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';

import { currentChurch, draftBody, draftChurchId, ofChurch, postedChurches, subjectChurchId } from '../src/features/treasury/live/church';
import { churchChoiceKey, userPrefix } from '../src/offline/owner';
import { wipeUser } from '../src/offline/person';
import { storage } from '../src/offline/storage';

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
