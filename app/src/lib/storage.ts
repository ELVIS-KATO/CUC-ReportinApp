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
      await SecureStore.setItemAsync(TOKEN_KEY, legacy);
      await SecureStore.deleteItemAsync(LEGACY_TOKEN_KEY);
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
  await SecureStore.deleteItemAsync(TOKEN_KEY);
  await SecureStore.deleteItemAsync(LEGACY_TOKEN_KEY).catch(() => undefined);
}
