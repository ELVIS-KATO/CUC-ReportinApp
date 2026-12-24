import { describe, expect, it } from 'vitest';

import { COMBO_INITIAL, comboReduce, filterOptions, nextEnabled, normalizeText, type ComboAction, type ComboOption, type ComboState } from '../src/lib/combobox';

const OPTIONS: ComboOption[] = [
  { value: 'a', label: 'Kampala Central' },
  { value: 'b', label: 'Mukono' },
  { value: 'c', label: 'Mengo', hint: 'Kampala' },
  { value: 'd', label: 'Nakawa', disabled: true },
  { value: 'e', label: 'Mukonó East' },
];

function run(state: ComboState, ...actions: ComboAction[]): ComboState {
  return actions.reduce((s, a) => comboReduce(s, a).state, state);
}

describe('filtering', () => {
  it('returns everything for an empty query', () => expect(filterOptions(OPTIONS, '  ').length).toBe(5));
  it('matches anywhere, ignoring case and accents, prefix matches first', () => {
    expect(filterOptions(OPTIONS, 'MUKON').map((o) => o.value)).toEqual(['b', 'e']);
    expect(filterOptions(OPTIONS, 'central').map((o) => o.value)).toEqual(['a']);
    expect(filterOptions(OPTIONS, 'en').map((o) => o.value)).toEqual(['a', 'c']);
  });
  it('also searches the hint', () => expect(filterOptions(OPTIONS, 'kampala').map((o) => o.value)).toEqual(['a', 'c']));
  it('returns nothing when nothing matches', () => expect(filterOptions(OPTIONS, 'zzz')).toEqual([]));
  it('normalises accents', () => expect(normalizeText(' Mukonó ')).toBe('mukono'));
});

describe('keyboard', () => {
  it('ArrowDown opens the list on the first enabled option', () => {
    const r = comboReduce(COMBO_INITIAL, { type: 'key', key: 'ArrowDown', options: OPTIONS });
    expect(r.state).toMatchObject({ open: true, active: 0 });
    expect(r.handled).toBe(true);
  });
  it('arrows move, skip disabled options and wrap', () => {
    const open = { open: true, query: '', active: 2 };
    expect(comboReduce(open, { type: 'key', key: 'ArrowDown', options: OPTIONS }).state.active).toBe(4); // 3 is disabled
    expect(comboReduce({ ...open, active: 4 }, { type: 'key', key: 'ArrowDown', options: OPTIONS }).state.active).toBe(0);
    expect(comboReduce({ ...open, active: 0 }, { type: 'key', key: 'ArrowUp', options: OPTIONS }).state.active).toBe(4);
    expect(comboReduce({ ...open, active: 4 }, { type: 'key', key: 'ArrowUp', options: OPTIONS }).state.active).toBe(2);
  });
  it('Home and End jump to the first and last enabled option', () => {
    const open = { open: true, query: '', active: 2 };
    expect(comboReduce(open, { type: 'key', key: 'Home', options: OPTIONS }).state.active).toBe(0);
    expect(comboReduce(open, { type: 'key', key: 'End', options: OPTIONS }).state.active).toBe(4);
    expect(comboReduce(COMBO_INITIAL, { type: 'key', key: 'Home', options: OPTIONS }).handled).toBe(false);
  });
  it('Enter chooses the active option, but not a disabled one or when closed', () => {
    expect(comboReduce({ open: true, query: '', active: 1 }, { type: 'key', key: 'Enter', options: OPTIONS }).chosen?.value).toBe('b');
    expect(comboReduce({ open: true, query: '', active: 3 }, { type: 'key', key: 'Enter', options: OPTIONS }).chosen).toBeUndefined();
    expect(comboReduce(COMBO_INITIAL, { type: 'key', key: 'Enter', options: OPTIONS })).toMatchObject({ handled: false });
  });
  it('Escape closes, then clears the text', () => {
    const typed = run(COMBO_INITIAL, { type: 'type', query: 'muk', count: 2 });
    expect(typed).toMatchObject({ open: true, query: 'muk', active: 0 });
    const closed = run(typed, { type: 'key', key: 'Escape', options: OPTIONS });
    expect(closed).toMatchObject({ open: false, query: 'muk' });
    expect(run(closed, { type: 'key', key: 'Escape', options: OPTIONS }).query).toBe('');
  });
  it('typing opens the list with the first match under the cursor, and none when nothing matches', () => {
    expect(run(COMBO_INITIAL, { type: 'type', query: 'm', count: 3 })).toEqual({ open: true, query: 'm', active: 0 });
    expect(run(COMBO_INITIAL, { type: 'type', query: 'zz', count: 0 })).toEqual({ open: true, query: 'zz', active: -1 });
  });
  it('open on a selected index and reset after a pick', () => {
    expect(run(COMBO_INITIAL, { type: 'open', count: 5, selectedIndex: 2 }).active).toBe(2);
    expect(run({ open: true, query: 'x', active: 1 }, { type: 'reset' })).toEqual(COMBO_INITIAL);
  });
  it('ignores unrelated keys', () => {
    expect(comboReduce(COMBO_INITIAL, { type: 'key', key: 'a', options: OPTIONS }).handled).toBe(false);
  });
  it('nextEnabled returns -1 when all are disabled or the list is empty', () => {
    expect(nextEnabled([], -1, 1)).toBe(-1);
    expect(nextEnabled([{ value: 'x', label: 'x', disabled: true }], -1, 1)).toBe(-1);
  });
});

describe('type-ahead cursor and Tab', () => {
  it('the cursor skips a disabled first match', () => {
    const visible = filterOptions(OPTIONS, 'n');
    expect(visible[0]?.value).toBe('d');
    const s = run(COMBO_INITIAL, { type: 'type', query: 'n', count: visible.length, options: visible });
    expect(visible[s.active]?.disabled).toBeFalsy();
  });

  it('after a pick in multi mode the cursor stays on the picked option', () => {
    const s = run(COMBO_INITIAL, { type: 'type', query: '', count: OPTIONS.length, options: OPTIONS, keepValue: 'c' });
    expect(s.active).toBe(2);
    expect(s.query).toBe('');
  });

  it('Tab closes an open list and is left to the browser', () => {
    const open = run(COMBO_INITIAL, { type: 'open', count: 3 });
    const r = comboReduce(open, { type: 'key', key: 'Tab', options: OPTIONS });
    expect(r.state.open).toBe(false);
    expect(r.handled).toBe(false);
  });
});
