const TOKEN_KEY = 'auth.token';
/** Pre-phase-2 key; read once so signed-in users are not signed out, then removed. */
const LEGACY_TOKEN_KEY = 'cuc.auth.token';

export async function getToken(): Promise<string | null> {
  try {
    const current = window.localStorage.getItem(TOKEN_KEY);
    if (current) return current;
    const legacy = window.localStorage.getItem(LEGACY_TOKEN_KEY);
    if (legacy) {
      window.localStorage.setItem(TOKEN_KEY, legacy);
      window.localStorage.removeItem(LEGACY_TOKEN_KEY);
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
  window.localStorage.removeItem(TOKEN_KEY);
  window.localStorage.removeItem(LEGACY_TOKEN_KEY);
}
