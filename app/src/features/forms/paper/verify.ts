/**
 * What the verify page (/v/<token>, D13) shows. Pure, so Vitest can check each state.
 * 404 `not_available` is the same answer for an unknown token and for a report the viewer may not see:
 * the page then says only "not available to you", with no details.
 */
import type { VerifyResponse } from './types';

export type VerifyState =
  | { kind: 'loading' }
  | { kind: 'not_available' }
  | { kind: 'offline' }
  | { kind: 'error'; message: string }
  | { kind: 'verified'; latest: true }
  | { kind: 'verified'; latest: false; version: number; latestVersion: number };

export function verifyState(input: { data?: VerifyResponse | null; error?: unknown; isLoading?: boolean }): VerifyState {
  const { data, error } = input;
  if (data) {
    const v = data.verify;
    return v.is_latest ? { kind: 'verified', latest: true } : { kind: 'verified', latest: false, version: v.revision, latestVersion: v.latest_revision };
  }
  if (error) {
    // An ApiError (lib/api.ts) carries status and code; read by shape so this stays free of React Native imports.
    const e = error as { status?: number; code?: string; message?: string };
    if (e.status === 404 || e.code === 'not_available') return { kind: 'not_available' };
    if (e.status === 0) return { kind: 'offline' };
    return { kind: 'error', message: e.message ?? String(error) };
  }
  return { kind: 'loading' };
}

/** A token as printed: 32 letters and digits. Anything else is "not available" without asking the server. */
export function isPlausibleToken(token: string | undefined | null): token is string {
  return typeof token === 'string' && /^[A-Za-z0-9]{32}$/.test(token);
}
