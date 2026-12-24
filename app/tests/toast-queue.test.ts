import { describe, expect, it } from 'vitest';

import { MAX_VISIBLE, MAX_WAITING, TOAST_INITIAL, announceMode, defaultDuration, toastReduce, type ToastAction, type ToastState } from '../src/lib/toast-queue';

const push = (s: ToastState, message: string, extra: Partial<Extract<ToastAction, { type: 'push' }>['input']> = {}) =>
  toastReduce(s, { type: 'push', input: { message, ...extra } });

describe('toast queue', () => {
  it('shows a toast with the default kind and duration', () => {
    const s = push(TOAST_INITIAL, 'Saved');
    expect(s.visible).toHaveLength(1);
    expect(s.visible[0]).toMatchObject({ id: 1, message: 'Saved', kind: 'info', duration: defaultDuration('info') });
  });
  it('keeps errors on screen longer than successes', () => {
    expect(defaultDuration('error')).toBeGreaterThan(defaultDuration('success'));
    expect(push(TOAST_INITIAL, 'No', { kind: 'error' }).visible[0]?.duration).toBe(defaultDuration('error'));
    expect(push(TOAST_INITIAL, 'Stay', { duration: 0 }).visible[0]?.duration).toBe(0);
  });
  it('queues past the visible limit and promotes in order when one is dismissed', () => {
    let s = TOAST_INITIAL;
    for (let i = 1; i <= MAX_VISIBLE + 2; i++) s = push(s, `m${i}`);
    expect(s.visible.map((t) => t.message)).toEqual(['m1', 'm2', 'm3']);
    expect(s.waiting.map((t) => t.message)).toEqual(['m4', 'm5']);
    s = toastReduce(s, { type: 'dismiss', id: 2 });
    expect(s.visible.map((t) => t.message)).toEqual(['m1', 'm3', 'm4']);
    expect(s.waiting.map((t) => t.message)).toEqual(['m5']);
  });
  it('does not stack the same message twice', () => {
    const s = push(push(TOAST_INITIAL, 'Saved'), 'Saved');
    expect(s.visible).toHaveLength(1);
    expect(push(s, 'Saved', { kind: 'error' }).visible).toHaveLength(2);
  });
  it('de-duplicates by key', () => {
    const s = push(push(TOAST_INITIAL, 'Saving 1', { key: 'save' }), 'Saving 2', { key: 'save' });
    expect(s.visible).toHaveLength(1);
  });
  it('caps the waiting list and drops the oldest waiting toast', () => {
    let s = TOAST_INITIAL;
    for (let i = 0; i < MAX_VISIBLE + MAX_WAITING + 3; i++) s = push(s, `m${i}`);
    expect(s.waiting).toHaveLength(MAX_WAITING);
    expect(s.waiting[0]?.message).toBe(`m${MAX_VISIBLE + 3}`);
  });
  it('dismisses a waiting toast without promoting anything', () => {
    let s = TOAST_INITIAL;
    for (let i = 1; i <= 4; i++) s = push(s, `m${i}`);
    s = toastReduce(s, { type: 'dismiss', id: 4 });
    expect(s.waiting).toHaveLength(0);
    expect(s.visible).toHaveLength(3);
  });
  it('a toast with an action stays until dismissed', () => {
    expect(push(TOAST_INITIAL, 'Saved', { actionLabel: 'Open' }).visible[0]?.duration).toBe(0);
    expect(push(TOAST_INITIAL, 'Saved', { actionLabel: 'Open', duration: 3000 }).visible[0]?.duration).toBe(3000);
  });
  it('clears everything but keeps counting ids', () => {
    const s = toastReduce(push(push(TOAST_INITIAL, 'a'), 'b'), { type: 'clear' });
    expect(s.visible).toEqual([]);
    expect(push(s, 'c').visible[0]?.id).toBe(3);
  });
  it('announces errors assertively and the rest politely', () => {
    expect(announceMode('error')).toBe('assertive');
    expect(announceMode('success')).toBe('polite');
    expect(announceMode('info')).toBe('polite');
  });
});
