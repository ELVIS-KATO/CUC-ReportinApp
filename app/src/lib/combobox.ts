/**
 * Pure logic of the searchable combobox: filtering and the keyboard state machine
 * (WAI-ARIA combobox pattern with a listbox popup). No React, so it is unit-tested in node.
 */
export type ComboOption = { value: string; label: string; hint?: string; disabled?: boolean };

/** Lower-case and strip accents so "Mukono" matches "mukonó" and "NAKAWA" matches "nakawa". */
export function normalizeText(text: string): string {
  return text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
}

/** Options whose label (or hint) contains the query; labels that start with it come first. Stable otherwise. */
export function filterOptions(options: readonly ComboOption[], query: string): ComboOption[] {
  const q = normalizeText(query);
  if (q === '') return [...options];
  const starts: ComboOption[] = [];
  const contains: ComboOption[] = [];
  for (const o of options) {
    const label = normalizeText(o.label);
    if (label.startsWith(q)) starts.push(o);
    else if (label.includes(q) || (o.hint && normalizeText(o.hint).includes(q))) contains.push(o);
  }
  return [...starts, ...contains];
}

export type ComboState = {
  open: boolean;
  query: string;
  /** Index into the visible (filtered) options, or -1 for none. */
  active: number;
};

export const COMBO_INITIAL: ComboState = { open: false, query: '', active: -1 };

export type ComboAction =
  /**
   * `options` is the visible list after the query: the cursor goes to the first enabled one. `keepValue` (multi
   * select, after a pick clears the query) keeps the cursor on that option instead of jumping to the top.
   */
  | { type: 'type'; query: string; count: number; options?: readonly ComboOption[]; keepValue?: string }
  | { type: 'key'; key: string; options: readonly ComboOption[] }
  | { type: 'open'; count: number; selectedIndex?: number }
  | { type: 'close' }
  /** After a pick in single mode: closed and the search text cleared. */
  | { type: 'reset' };

export type ComboResult = {
  state: ComboState;
  /** Set when Enter chose an option. */
  chosen?: ComboOption;
  /** True when the key was handled (the caller should preventDefault). */
  handled: boolean;
};

/** Next enabled index from `from` going `dir` (+1/-1), wrapping; -1 when every option is disabled. */
export function nextEnabled(options: readonly ComboOption[], from: number, dir: 1 | -1): number {
  const n = options.length;
  if (n === 0) return -1;
  for (let i = 1; i <= n; i += 1) {
    const idx = (((from + dir * i) % n) + n) % n;
    if (!options[idx]?.disabled) return idx;
  }
  return -1;
}

function typeActive(a: { count: number; options?: readonly ComboOption[]; keepValue?: string }): number {
  if (!a.options) return a.count > 0 ? 0 : -1;
  if (a.keepValue !== undefined) {
    const at = a.options.findIndex((o) => o.value === a.keepValue);
    if (at >= 0) return at;
  }
  return nextEnabled(a.options, -1, 1);
}

/** Reduce one event. `options` for key events is the visible (already filtered) list. */
export function comboReduce(state: ComboState, action: ComboAction): ComboResult {
  switch (action.type) {
    case 'type':
      // typing opens the list and puts the first match under the cursor (type-ahead)
      return { handled: true, state: { open: true, query: action.query, active: typeActive(action) } };
    case 'open':
      return { handled: true, state: { ...state, open: true, active: action.selectedIndex ?? (action.count > 0 ? 0 : -1) } };
    case 'close':
      return { handled: true, state: { ...state, open: false, active: -1 } };
    case 'reset':
      return { handled: true, state: COMBO_INITIAL };
    case 'key': {
      const { key, options } = action;
      if (key === 'ArrowDown' || key === 'ArrowUp') {
        if (!state.open) return { handled: true, state: { ...state, open: true, active: nextEnabled(options, -1, 1) } };
        const dir = key === 'ArrowDown' ? 1 : -1;
        const from = state.active < 0 ? (dir === 1 ? -1 : 0) : state.active;
        return { handled: true, state: { ...state, active: nextEnabled(options, from, dir) } };
      }
      if (key === 'Home' || key === 'End') {
        if (!state.open) return { handled: false, state };
        const active = key === 'Home' ? nextEnabled(options, -1, 1) : nextEnabled(options, 0, -1);
        return { handled: true, state: { ...state, active } };
      }
      if (key === 'Enter') {
        const option = state.open ? options[state.active] : undefined;
        if (option && !option.disabled) return { handled: true, chosen: option, state };
        return { handled: state.open, state };
      }
      if (key === 'Tab') {
        // Focus leaves the field: close the list, let the browser move focus.
        return { handled: false, state: state.open ? { ...state, open: false, active: -1 } : state };
      }
      if (key === 'Escape') {
        if (state.open) return { handled: true, state: { ...state, open: false, active: -1 } };
        return { handled: state.query !== '', state: { ...state, query: '' } };
      }
      return { handled: false, state };
    }
  }
}
