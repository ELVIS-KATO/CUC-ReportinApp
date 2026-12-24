/**
 * Pure toast queue: what is on screen, what waits, and how long each stays. The provider
 * (ui/ToastProvider) owns timers and screen-reader announcements; this module has no clock.
 */
export type ToastKind = 'info' | 'success' | 'error';

export type ToastInput = { message: string; kind?: ToastKind; duration?: number; actionLabel?: string; onAction?: () => void; key?: string };
export type ToastItem = { id: number; message: string; kind: ToastKind; duration: number; actionLabel?: string; onAction?: () => void; key?: string };

export type ToastState = { visible: ToastItem[]; waiting: ToastItem[]; nextId: number };

export const TOAST_INITIAL: ToastState = { visible: [], waiting: [], nextId: 1 };
/** Most toasts on screen at once; the rest wait their turn. */
export const MAX_VISIBLE = 3;
/** Never more waiting than this: the oldest waiting toast is dropped. */
export const MAX_WAITING = 10;

/** Errors stay longer: people need time to read them. A toast with an action never times out (0 = until dismissed). */
export function defaultDuration(kind: ToastKind): number {
  return kind === 'error' ? 8000 : kind === 'success' ? 4000 : 5000;
}

export type ToastAction = { type: 'push'; input: ToastInput } | { type: 'dismiss'; id: number } | { type: 'clear' };

export function toastReduce(state: ToastState, action: ToastAction): ToastState {
  switch (action.type) {
    case 'push': {
      const { input } = action;
      // the same keyed or same-text toast already showing or waiting is not stacked twice
      const same = (t: ToastItem) => (input.key !== undefined ? t.key === input.key : t.message === input.message && t.kind === (input.kind ?? 'info'));
      if ([...state.visible, ...state.waiting].some(same)) return state;
      const kind = input.kind ?? 'info';
      const item: ToastItem = {
        id: state.nextId,
        message: input.message,
        kind,
        duration: input.duration ?? (input.actionLabel ? 0 : defaultDuration(kind)),
        actionLabel: input.actionLabel,
        onAction: input.onAction,
        key: input.key,
      };
      if (state.visible.length < MAX_VISIBLE) return { ...state, visible: [...state.visible, item], nextId: state.nextId + 1 };
      const waiting = [...state.waiting, item].slice(-MAX_WAITING);
      return { ...state, waiting, nextId: state.nextId + 1 };
    }
    case 'dismiss': {
      const visible = state.visible.filter((t) => t.id !== action.id);
      const waiting = state.waiting.filter((t) => t.id !== action.id);
      const promoted = waiting.slice(0, Math.max(0, MAX_VISIBLE - visible.length));
      return { ...state, visible: [...visible, ...promoted], waiting: waiting.slice(promoted.length) };
    }
    case 'clear':
      return { ...state, visible: [], waiting: [] };
  }
}

/** Screen readers hear errors assertively, everything else politely. */
export function announceMode(kind: ToastKind): 'polite' | 'assertive' {
  return kind === 'error' ? 'assertive' : 'polite';
}
