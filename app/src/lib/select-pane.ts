import { filterOptions, type ComboOption } from './combobox';

/** Pure selection logic of the select pane: a searchable list with checkboxes. */

export function toggleValue(selected: readonly string[], value: string): string[] {
  return selected.includes(value) ? selected.filter((v) => v !== value) : [...selected, value];
}

/** Values that can be ticked in the current view (the search result, minus disabled rows). */
export function selectableValues(options: readonly ComboOption[], query: string): string[] {
  return filterOptions(options, query).filter((o) => !o.disabled).map((o) => o.value);
}

/** "Select all" adds what the search shows and keeps anything already ticked (also outside the search). */
export function selectAll(selected: readonly string[], options: readonly ComboOption[], query: string): string[] {
  const set = new Set(selected);
  for (const v of selectableValues(options, query)) set.add(v);
  return [...set];
}

/** "Select none" clears what the search shows; ticks outside the search stay (so a filtered clear is not destructive). */
export function selectNone(selected: readonly string[], options: readonly ComboOption[], query: string): string[] {
  const shown = new Set(selectableValues(options, query));
  return selected.filter((v) => !shown.has(v));
}

export type AllState = 'none' | 'some' | 'all';

/** The state of the header checkbox for the rows currently shown. */
export function allState(selected: readonly string[], options: readonly ComboOption[], query: string): AllState {
  const shown = selectableValues(options, query);
  if (shown.length === 0) return 'none';
  const count = shown.filter((v) => selected.includes(v)).length;
  return count === 0 ? 'none' : count === shown.length ? 'all' : 'some';
}

/** Drop values that are no longer options (an option removed by the server). */
export function pruneSelection(selected: readonly string[], options: readonly ComboOption[]): string[] {
  const known = new Set(options.map((o) => o.value));
  return selected.filter((v) => known.has(v));
}
