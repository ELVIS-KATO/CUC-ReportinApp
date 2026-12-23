import { describe, expect, it } from 'vitest';

import { parseReminderDays } from '../src/features/admin/reminderDays';

describe('parseReminderDays', () => {
  it('blank means none', () => expect(parseReminderDays('  ')).toEqual([]));
  it('accepts 0 to 30', () => {
    expect(parseReminderDays('0')).toEqual([0]);
    expect(parseReminderDays('7')).toEqual([7]);
    expect(parseReminderDays('30')).toEqual([30]);
  });
  it('never turns bad input into an empty list', () => {
    for (const bad of ['31', '-1', '2.5', 'abc', '1e1', '7 days']) expect(parseReminderDays(bad)).toBeNull();
  });
});
