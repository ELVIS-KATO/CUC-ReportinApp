import { describe, expect, it, vi } from 'vitest';

import { emitPasswordChangeRequired, homeFor, isPasswordChangeRequired, onPasswordChangeRequired } from '../src/lib/session';

describe('homeFor (D76 temporary passwords first)', () => {
  it('sends a signed-out visitor to sign in', () => {
    expect(homeFor(null)).toBe('/login');
  });

  it('sends a temporary password to "Choose a new password" before anything else', () => {
    expect(homeFor({ status: 'approved', must_change_password: true })).toBe('/change-password');
    expect(homeFor({ status: 'pending', must_change_password: true })).toBe('/change-password');
  });

  it('routes the other states as before', () => {
    expect(homeFor({ status: 'approved', must_change_password: false })).toBe('/(app)/dashboard');
    expect(homeFor({ status: 'pending', must_change_password: false })).toBe('/pending');
    expect(homeFor({ status: 'deactivated', must_change_password: false })).toBe('/login');
    expect(homeFor({ status: 'rejected', must_change_password: false })).toBe('/login');
  });
});

describe('password_change_required from any API call', () => {
  it('recognises only a 403 with that code', () => {
    expect(isPasswordChangeRequired(403, 'password_change_required')).toBe(true);
    expect(isPasswordChangeRequired(403, 'forbidden')).toBe(false);
    expect(isPasswordChangeRequired(401, 'password_change_required')).toBe(false);
    expect(isPasswordChangeRequired(403, undefined)).toBe(false);
  });

  it('tells every subscriber, and stops after unsubscribing', () => {
    const first = vi.fn();
    const second = vi.fn();
    const offFirst = onPasswordChangeRequired(first);
    const offSecond = onPasswordChangeRequired(second);

    emitPasswordChangeRequired();
    expect(first).toHaveBeenCalledTimes(1);
    expect(second).toHaveBeenCalledTimes(1);

    offFirst();
    emitPasswordChangeRequired();
    expect(first).toHaveBeenCalledTimes(1);
    expect(second).toHaveBeenCalledTimes(2);
    offSecond();
  });

  it('lets a subscriber unsubscribe while being told', () => {
    const calls: string[] = [];
    const off = onPasswordChangeRequired(() => {
      calls.push('a');
      off();
    });
    const offB = onPasswordChangeRequired(() => calls.push('b'));

    emitPasswordChangeRequired();
    emitPasswordChangeRequired();
    expect(calls).toEqual(['a', 'b', 'b']);
    offB();
  });
});
