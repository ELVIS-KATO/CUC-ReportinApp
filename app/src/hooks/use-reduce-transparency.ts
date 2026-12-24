import { AccessibilityInfo, Platform } from 'react-native';

import { createNativeFlag } from './a11y-flag-store';

const store = createNativeFlag(
  () => AccessibilityInfo.isReduceTransparencyEnabled(),
  'reduceTransparencyChanged',
  () => Platform.OS === 'ios',
);

/** System "reduce transparency" (iOS only; Android has no equivalent so it is false there). */
export function useReduceTransparency(): boolean {
  return store.use();
}
