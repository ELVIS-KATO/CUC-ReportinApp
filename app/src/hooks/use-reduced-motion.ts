import { AccessibilityInfo } from 'react-native';

import { createNativeFlag } from './a11y-flag-store';

const store = createNativeFlag(() => AccessibilityInfo.isReduceMotionEnabled(), 'reduceMotionChanged');

/** System "reduce motion" flag, all decorative animation must stop when set (spec 7.6). */
export function useReducedMotion(): boolean {
  return store.use();
}
