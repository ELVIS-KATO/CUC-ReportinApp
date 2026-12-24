import { createContext, useCallback, useContext, useEffect, useMemo, useReducer, useRef, type ReactNode } from 'react';
import { AccessibilityInfo, Platform, StyleSheet, View, useWindowDimensions } from 'react-native';

import { Breakpoint } from '../constants/theme';
import { TOAST_INITIAL, announceMode, toastReduce, type ToastInput } from '../lib/toast-queue';
import { Toast } from './Toast';

type ToastApi = {
  show: (input: ToastInput) => void;
  success: (message: string, options?: Omit<ToastInput, 'message' | 'kind'>) => void;
  error: (message: string, options?: Omit<ToastInput, 'message' | 'kind'>) => void;
  info: (message: string, options?: Omit<ToastInput, 'message' | 'kind'>) => void;
  dismiss: (id: number) => void;
  clear: () => void;
};

const ToastContext = createContext<ToastApi | null>(null);

/**
 * The toast queue (L30): at most three on screen, the rest wait; each leaves after its duration (errors
 * stay longer) or when dismissed. Screen readers hear errors through an assertive live region and the rest through a polite one (web and
 * Android) or `announceForAccessibility` (iOS). Mounted once in app/_layout.tsx.
 */
export function ToastProvider({ children }: { children: ReactNode }) {
  const [state, dispatch] = useReducer(toastReduce, TOAST_INITIAL);
  const { width } = useWindowDimensions();
  const timers = useRef(new Map<number, ReturnType<typeof setTimeout>>());
  const announced = useRef(new Set<number>());

  const dismiss = useCallback((id: number) => dispatch({ type: 'dismiss', id }), []);

  useEffect(() => {
    const live = new Set(state.visible.map((i) => i.id));
    for (const item of state.visible) {
      if (!timers.current.has(item.id) && item.duration > 0) {
        timers.current.set(item.id, setTimeout(() => dispatch({ type: 'dismiss', id: item.id }), item.duration));
      }
      if (!announced.current.has(item.id)) {
        announced.current.add(item.id);
        if (Platform.OS === 'ios') AccessibilityInfo.announceForAccessibility(item.message);
      }
    }
    for (const [id, timer] of timers.current) {
      if (!live.has(id)) {
        clearTimeout(timer);
        timers.current.delete(id);
      }
    }
    for (const id of announced.current) if (!live.has(id)) announced.current.delete(id);
  }, [state.visible]);

  useEffect(() => {
    const pending = timers.current;
    return () => pending.forEach((timer) => clearTimeout(timer));
  }, []);

  const api = useMemo<ToastApi>(() => {
    const show = (input: ToastInput) => dispatch({ type: 'push', input });
    return {
      show,
      success: (message, options) => show({ ...options, message, kind: 'success' }),
      error: (message, options) => show({ ...options, message, kind: 'error' }),
      info: (message, options) => show({ ...options, message, kind: 'info' }),
      dismiss,
      clear: () => dispatch({ type: 'clear' }),
    };
  }, [dismiss]);

  // phones keep clear of the tab bar
  const bottom = width < Breakpoint.tablet ? 96 : 24;

  return (
    <ToastContext.Provider value={api}>
      {children}
      <View pointerEvents="box-none" style={[styles.anchor, { bottom }]}>
        {(['assertive', 'polite'] as const).map((mode) => (
          <View key={mode} pointerEvents="box-none" style={styles.region} accessibilityLiveRegion={mode} role={mode === 'assertive' ? 'alert' : 'status'}>
            {state.visible.filter((item) => announceMode(item.kind) === mode).map((item) => (
              <Toast
                key={item.id}
                message={item.message}
                kind={item.kind}
                actionLabel={item.actionLabel}
                onAction={item.actionLabel && item.onAction ? () => { item.onAction?.(); dismiss(item.id); } : undefined}
                onDismiss={() => dismiss(item.id)}
              />
            ))}
          </View>
        ))}
      </View>
    </ToastContext.Provider>
  );
}

export function useToast(): ToastApi {
  const ctx = useContext(ToastContext);
  if (!ctx) throw new Error('useToast must be used inside ToastProvider');
  return ctx;
}

const styles = StyleSheet.create({
  region: { alignItems: 'center', gap: 8, alignSelf: 'stretch' },
  anchor: { position: 'absolute', left: 12, right: 12, alignItems: 'center', gap: 8, zIndex: 1000 },
});
