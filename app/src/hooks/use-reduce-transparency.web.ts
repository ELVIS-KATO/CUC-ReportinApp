import { useSyncExternalStore } from 'react';

const QUERY = '(prefers-reduced-transparency: reduce)';

function subscribe(onChange: () => void) {
  const media = window.matchMedia(QUERY);
  media.addEventListener('change', onChange);
  return () => media.removeEventListener('change', onChange);
}

function snapshot(): boolean {
  return window.matchMedia(QUERY).matches;
}

/** prefers-reduced-transparency where the browser knows it; false elsewhere. */
export function useReduceTransparency(): boolean {
  return useSyncExternalStore(subscribe, snapshot, () => false);
}
