/**
 * Where to go after signing in (the verify page /v/<token> asks for sign-in first, D13).
 * Only a few internal paths are accepted, so a crafted link cannot send the user elsewhere.
 */
const ALLOWED = /^\/(?:v|verify|reports)\/[A-Za-z0-9_-]{1,64}$/;

export function isSafeReturnTo(path: string | null | undefined): path is string {
  return typeof path === 'string' && ALLOWED.test(path);
}

let pending: string | null = null;

export function rememberReturnTo(path: string | null | undefined): void {
  if (isSafeReturnTo(path)) pending = path;
}

/** The remembered path, once; null when none. */
export function takeReturnTo(): string | null {
  const path = pending;
  pending = null;
  return path;
}
