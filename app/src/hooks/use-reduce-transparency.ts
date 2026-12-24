import { useEffect, useState } from 'react';
import { AccessibilityInfo, Platform } from 'react-native';

/** System "reduce transparency" (iOS only; Android has no equivalent so it is false there). */
export function useReduceTransparency(): boolean {
  const [on, setOn] = useState(false);
  useEffect(() => {
    if (Platform.OS !== 'ios') return undefined;
    let mounted = true;
    void AccessibilityInfo.isReduceTransparencyEnabled().then((v) => mounted && setOn(v));
    const sub = AccessibilityInfo.addEventListener('reduceTransparencyChanged', setOn);
    return () => {
      mounted = false;
      sub.remove();
    };
  }, []);
  return on;
}
