import * as SecureStore from 'expo-secure-store';

const TOKEN_KEY = 'auth.token';
/** Pre-phase-2 key; read once so signed-in users are not signed out, then removed. */
const LEGACY_TOKEN_KEY = 'cuc.auth.token';

export async function getToken(): Promise<string | null> {
  try {
    const current = await SecureStore.getItemAsync(TOKEN_KEY);
    if (current) return current;
    const legacy = await SecureStore.getItemAsync(LEGACY_TOKEN_KEY);
    if (legacy) {
      // Migration is best effort: if it fails the user is still signed in with the legacy token.
      try {
        await SecureStore.setItemAsync(TOKEN_KEY, legacy);
        await SecureStore.deleteItemAsync(LEGACY_TOKEN_KEY);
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
  await SecureStore.setItemAsync(TOKEN_KEY, token);
  await SecureStore.deleteItemAsync(LEGACY_TOKEN_KEY).catch(() => undefined);
}

export async function clearToken(): Promise<void> {
  // Both keys are always attempted, so one failing delete never leaves the other behind.
  const results = await Promise.allSettled([SecureStore.deleteItemAsync(TOKEN_KEY), SecureStore.deleteItemAsync(LEGACY_TOKEN_KEY)]);
  const failed = results.find((r) => r.status === 'rejected');
  if (failed && failed.status === 'rejected') throw failed.reason;
}
