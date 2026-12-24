import { describe, expect, it } from 'vitest';

import type { ComboOption } from '../src/lib/combobox';
import { allState, pruneSelection, selectAll, selectNone, selectableValues, toggleValue } from '../src/lib/select-pane';

const OPTIONS: ComboOption[] = [
  { value: '1', label: 'Makerere' },
  { value: '2', label: 'Mengo' },
  { value: '3', label: 'Kasubi' },
  { value: '4', label: 'Closed church', disabled: true },
];

describe('select pane', () => {
  it('toggles a value on and off', () => {
    expect(toggleValue(['1'], '2')).toEqual(['1', '2']);
    expect(toggleValue(['1', '2'], '1')).toEqual(['2']);
  });
  it('selects all visible, enabled rows only', () => {
    expect(selectableValues(OPTIONS, '')).toEqual(['1', '2', '3']);
    expect(selectAll([], OPTIONS, '')).toEqual(['1', '2', '3']);
  });
  it('select all follows the search and keeps earlier ticks', () => {
    expect(selectAll(['3'], OPTIONS, 'me').sort()).toEqual(['2', '3']);
  });
  it('select none clears only what the search shows', () => {
    expect(selectNone(['1', '2', '3'], OPTIONS, '')).toEqual([]);
    expect(selectNone(['1', '2', '3'], OPTIONS, 'me')).toEqual(['1', '3']);
  });
  it('reports the state of the header checkbox', () => {
    expect(allState([], OPTIONS, '')).toBe('none');
    expect(allState(['1'], OPTIONS, '')).toBe('some');
    expect(allState(['1', '2', '3'], OPTIONS, '')).toBe('all');
    expect(allState(['2'], OPTIONS, 'me')).toBe('all');
    expect(allState(['1'], OPTIONS, 'nothing')).toBe('none');
  });
  it('drops values that are no longer options', () => {
    expect(pruneSelection(['1', '9'], OPTIONS)).toEqual(['1']);
  });
});
