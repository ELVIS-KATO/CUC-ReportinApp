import { useSyncExternalStore } from 'react';
import { AccessibilityInfo } from 'react-native';

type Flag = {
  value: boolean;
  started: boolean;
  listeners: Set<() => void>;
};

/**
 * One module-level store per native accessibility flag: a single AccessibilityInfo
 * subscription, and later mounts start with the last known value instead of false.
 */
export function createNativeFlag(
  read: () => Promise<boolean>,
  event: 'reduceMotionChanged' | 'reduceTransparencyChanged',
  enabled: () => boolean = () => true,
) {
  const flag: Flag = { value: false, started: false, listeners: new Set() };
  const set = (v: boolean) => {
    if (flag.value === v) return;
    flag.value = v;
    flag.listeners.forEach((l) => l());
  };
  const start = () => {
    if (flag.started || !enabled()) return;
    flag.started = true;
    void read().then(set, () => undefined);
    AccessibilityInfo.addEventListener(event, set);
  };
  const subscribe = (cb: () => void) => {
    start();
    flag.listeners.add(cb);
    return () => {
      flag.listeners.delete(cb);
    };
  };
  const get = () => flag.value;
  return {
    use: () => useSyncExternalStore(subscribe, get, () => false),
    /** Current value without subscribing (starts the store on first call). */
    peek: () => {
      start();
      return flag.value;
    },
  };
}
