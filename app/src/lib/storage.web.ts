const TOKEN_KEY = 'auth.token';
/** Pre-phase-2 key; read once so signed-in users are not signed out, then removed. */
const LEGACY_TOKEN_KEY = 'cuc.auth.token';

export async function getToken(): Promise<string | null> {
  try {
    const current = window.localStorage.getItem(TOKEN_KEY);
    if (current) return current;
    const legacy = window.localStorage.getItem(LEGACY_TOKEN_KEY);
    if (legacy) {
      // Migration is best effort: if it fails the user is still signed in with the legacy token.
      try {
        window.localStorage.setItem(TOKEN_KEY, legacy);
        window.localStorage.removeItem(LEGACY_TOKEN_KEY);
      } catch {
        // retried on the next start
      }
    }
    return legacy;
  } catch {
    return null;
  }
}

export async function setToken(token: string): Promise<void> {
  window.localStorage.setItem(TOKEN_KEY, token);
  window.localStorage.removeItem(LEGACY_TOKEN_KEY);
}

export async function clearToken(): Promise<void> {
  try {
    window.localStorage.removeItem(TOKEN_KEY);
  } finally {
    window.localStorage.removeItem(LEGACY_TOKEN_KEY);
  }
}
