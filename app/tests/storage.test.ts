import { beforeEach, describe, expect, it, vi } from 'vitest';

const secure = new Map<string, string>();
let failSet = false;
let failDelete = false;
vi.mock('expo-secure-store', () => ({
  getItemAsync: async (k: string) => secure.get(k) ?? null,
  setItemAsync: async (k: string, v: string) => {
    if (failSet) throw new Error('set failed');
    secure.set(k, v);
  },
  deleteItemAsync: async (k: string) => {
    if (failDelete) throw new Error('delete failed');
    secure.delete(k);
  },
}));

import * as native from '../src/lib/storage';
import * as web from '../src/lib/storage.web';

const LEGACY = 'cuc.auth.token';
const mem = new Map<string, string>();

beforeEach(() => {
  secure.clear();
  mem.clear();
  failSet = false;
  failDelete = false;
  (globalThis as { window?: unknown }).window = {
    localStorage: {
      getItem: (k: string) => mem.get(k) ?? null,
      setItem: (k: string, v: string) => {
        if (failSet) throw new Error('quota');
        mem.set(k, v);
      },
      removeItem: (k: string) => {
        if (failDelete) throw new Error('blocked');
        mem.delete(k);
      },
    },
  };
});

describe.each([
  ['native', native, secure],
  ['web', web, mem],
] as const)('token storage (%s)', (_name, store, backing) => {
  it('migrates the legacy key once', async () => {
    backing.set(LEGACY, 'old');
    expect(await store.getToken()).toBe('old');
    expect(backing.get('auth.token')).toBe('old');
    expect(backing.has(LEGACY)).toBe(false);
  });

  it('still returns the legacy token when writing the new key fails', async () => {
    backing.set(LEGACY, 'old');
    failSet = true;
    expect(await store.getToken()).toBe('old');
  });

  it('still returns the legacy token when deleting the old key fails', async () => {
    backing.set(LEGACY, 'old');
    failDelete = true;
    expect(await store.getToken()).toBe('old');
  });

  it('sign-out removes both keys', async () => {
    backing.set('auth.token', 'new');
    backing.set(LEGACY, 'old');
    await store.clearToken();
    expect(backing.size).toBe(0);
    expect(await store.getToken()).toBeNull();
  });
});
