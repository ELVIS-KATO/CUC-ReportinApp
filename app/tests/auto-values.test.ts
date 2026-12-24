/** L135: the fill screen shows the server's values for read-only auto fields. */
import { describe, expect, it } from 'vitest';

import { withAutoValue } from '../src/features/forms/autoValues';

describe('auto_values (L135)', () => {
  const auto = { 'a.leader': 'Pr. Jane Doe', 'a.zone': 'North' };
  it('fills an empty field from the server value', () => {
    expect(withAutoValue(undefined, auto, 'a.leader')).toBe('Pr. Jane Doe');
    expect(withAutoValue(null, auto, 'a.zone')).toBe('North');
    expect(withAutoValue('', auto, 'a.zone')).toBe('North');
  });
  it('a stored answer wins, and an unknown path stays empty (the field then shows a dash)', () => {
    expect(withAutoValue('Typed', auto, 'a.leader')).toBe('Typed');
    expect(withAutoValue(0, auto, 'a.leader')).toBe(0);
    expect(withAutoValue(undefined, auto, 'a.other')).toBeUndefined();
    expect(withAutoValue(undefined, undefined, 'a.leader')).toBeUndefined();
  });
});
