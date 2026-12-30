/**
 * L210.1: an answer acts only on the session that asked. Each case starts a request, hands the device to another
 * person, then lets the request answer or fail.
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { postFile } from '../src/features/admin/upload';
import { clearIfNothingChanges } from '../src/features/forms/attention';
import { keepFailedSave } from '../src/features/forms/keepSave';
import { MutationObserver, QueryClient } from '@tanstack/react-query';

import { api, assertSignedIn } from '../src/lib/api';
import { askSession, readThrough } from '../src/lib/askSession';
import { loadUser, rememberSignIn, signOutSession, storedUser, type TokenStore } from '../src/lib/meSession';
import { onSessionEnded } from '../src/lib/session';
import { REQUEST_MS, TRANSFER_MS, withTimeLimit } from '../src/lib/timeLimit';
import { cacheKeys } from '../src/offline/cache';
import { getOwner, setOwner } from '../src/offline/owner';
import { unsentCount, waitingPeople } from '../src/offline/person';
import { enqueue } from '../src/offline/queue';
import { storage } from '../src/offline/storage';

const session = vi.hoisted(() => {
  (globalThis as { __DEV__?: boolean }).__DEV__ = false;
  return { token: null as string | null };
});
vi.mock('react-native', () => ({ Platform: { OS: 'ios' } }));
vi.mock('expo-constants', () => ({ default: { expoConfig: { extra: { apiBaseUrl: 'http://api.test' } } } }));
vi.mock('../src/i18n', () => ({ default: { language: 'en', t: (key: string) => key } }));
vi.mock('../src/lib/storage', () => ({
  getToken: async () => session.token,
  clearToken: async () => { session.token = null; },
}));

const getToken = async () => session.token;
const tokens: TokenStore = { getToken, clearToken: async () => { session.token = null; } };
type U = { id: number; status: string; name: string };
const A: U = { id: 7, status: 'approved', name: 'A' };
const B: U = { id: 8, status: 'approved', name: 'B' };
const batch = { paths: ['a.x'], values: { 'a.x': 1 }, base_version: 2 };

/** A request that answers when the test says. */
function held<T>() {
  let resolve!: (value: T) => void;
  let reject!: (error: unknown) => void;
  const promise = new Promise<T>((yes, no) => { resolve = yes; reject = no; });
  return { promise, resolve, reject };
}
const refused = (status: number, code?: string) => Object.assign(new Error('x'), { status, code });

async function signInAs(user: U, token: string) {
  session.token = token;
  await rememberSignIn(user);
}
/** A signs out and B signs in while A's request is still out. */
async function handOver() {
  await signOutSession(tokens);
  await signInAs(B, 'token-b');
}
const snapshot = async (userId: number) => {
  const keys = (await storage.keys()).filter((k) => k.startsWith(`offline:u${userId}:`)).sort();
  return Promise.all(keys.map(async (k) => [k, await storage.get(k)]));
};

beforeEach(async () => {
  session.token = null;
  setOwner(null);
  const mem = new Map<string, string>();
  (globalThis as { localStorage?: unknown }).localStorage = {
    getItem: (k: string) => mem.get(k) ?? null,
    setItem: (k: string, v: string) => void mem.set(k, v),
    removeItem: (k: string) => void mem.delete(k),
    key: (i: number) => [...mem.keys()][i] ?? null,
    get length() { return mem.size; },
  };
  await signInAs(A, 'token-a');
});
afterEach(() => {
  vi.unstubAllGlobals();
  vi.useRealTimers();
});

describe.each([
  ['the API client', () => api('submissions/1')],
  ['an upload', () => postFile('admin/x', 'file', new File(['x'], 'f', { type: 'image/png' }))],
])('(a) a 401 to %s', (_name, request) => {
  const answer = () => {
    const out = held<Response>();
    vi.stubGlobal('fetch', vi.fn(() => out.promise));
    vi.stubGlobal('FormData', class { append() {} });
    return out;
  };
  const unauthorised = (code: string) => new Response(JSON.stringify({ error: { code } }), { status: 401 });

  it.each(['unauthenticated', 'account_deactivated'])('%s after a change of person leaves B as they are', async (code) => {
    const out = answer();
    await enqueue(5, batch);
    const done = expect(request()).rejects.toMatchObject({ status: 401 });
    await vi.waitFor(() => expect(fetch).toHaveBeenCalled());
    await handOver();
    const before = [await snapshot(7), await snapshot(8)];
    out.resolve(unauthorised(code));
    await done;
    expect([session.token, getOwner(), await storedUser()]).toEqual(['token-b', 8, B]);
    expect([await snapshot(7), await snapshot(8)]).toEqual(before);
  });

  it('with the same session, signs out on screen and in storage (L210.4)', async () => {
    const out = answer();
    let ended = 0;
    const off = onSessionEnded(() => ended++);
    const done = expect(request()).rejects.toMatchObject({ status: 401 });
    out.resolve(unauthorised('unauthenticated'));
    await done;
    off();
    expect([session.token, getOwner(), await storedUser(), ended]).toEqual([null, null, null, 1]);
  });
});

describe('(b) a late /me', () => {
  it.each([
    ['answers', (out: ReturnType<typeof held<U>>) => out.resolve(A)],
    ['says the account is closed', (out: ReturnType<typeof held<U>>) => out.resolve({ ...A, status: 'deactivated' })],
    ['refuses the token', (out: ReturnType<typeof held<U>>) => out.reject(refused(401, 'account_deactivated'))],
    ['fails', (out: ReturnType<typeof held<U>>) => out.reject(refused(0))],
  ])('that %s changes nothing for B', async (_name, finish) => {
    const out = held<U>();
    const asked = loadUser<U>({ ...tokens, fetchMe: () => out.promise });
    await handOver();
    const before = [await snapshot(7), await snapshot(8)];
    finish(out);
    expect(await asked).toBeNull();
    expect([session.token, getOwner(), await storedUser()]).toEqual(['token-b', 8, B]);
    expect([await snapshot(7), await snapshot(8)]).toEqual(before);
  });

  it.each([['no user', undefined], ['a page that is not the API', {} as U]])('a 200 with %s is no connection', async (_name, body) => {
    expect(await loadUser<U>({ ...tokens, fetchMe: async () => body as U })).toEqual({ user: A, stale: true, serverDown: false });
    expect(session.token).toBe('token-a');
  });
});

describe('(c) cache and queue writes', () => {
  it.each([
    ['my forms', cacheKeys.myForms],
    ['a report', () => cacheKeys.submission(5)],
  ])('%s answered after a change of person is kept nowhere', async (_name, key) => {
    const out = held<unknown>();
    const read = readThrough(getToken, key, () => out.promise);
    await handOver();
    const before = [await snapshot(7), await snapshot(8)];
    out.resolve({ data: 'of A' });
    await read;
    expect([await snapshot(7), await snapshot(8)]).toEqual(before);
  });

  it('a lost connection after a change of person never reads the new person’s copy', async () => {
    const out = held<unknown>();
    const read = expect(readThrough(getToken, cacheKeys.myForms, () => out.promise)).rejects.toMatchObject({ status: 0 });
    await handOver();
    await storage.set(cacheKeys.myForms()!, { data: 'of B' });
    out.reject(refused(0));
    await read;
  });

  it.each([0, 503, 401, 422])('a save of A that fails with %i after the change lands in A’s queue', async (status) => {
    const asked = await askSession(getToken);
    await handOver();
    const before = await snapshot(8);
    const kept = await keepFailedSave(asked, 5, batch, refused(status));
    expect(kept.mine).toBe(false);
    expect(await snapshot(8)).toEqual(before);
    expect(await storage.get('offline:u7:queue:5')).toMatchObject([batch]);
    expect(await storage.get('offline:u7:refused:5')).toBe(status === 422 ? true : null);
  });

  it('nothing comes back for a wiped account', async () => {
    const asked = await askSession(getToken);
    await handOver();
    await keepFailedSave(asked, 5, batch, refused(401, 'account_deactivated'));
    expect(await storage.get('offline:u7:queue:5')).toBeNull();
  });

  it.each([0, 500, 503])('L210.3: a %i while filling queues the change', async (status) => {
    const kept = await keepFailedSave(await askSession(getToken), 5, batch, refused(status));
    expect([kept.mine, kept.queue?.length]).toEqual([true, 1]);
  });

  it('a queue clear made for A leaves B’s', async () => {
    await enqueue(5, batch);
    const asked = await askSession(getToken);
    await handOver();
    await enqueue(5, batch);
    const before = await snapshot(8);
    const definition = { sections: [{ key: 'a', fields: [{ key: 'x', label: 'X' }] }] } as never;
    await clearIfNothingChanges(5, { code: 'no_changes' }, { definition, answers: { a: { x: 1 } } }, asked.owner);
    expect(await snapshot(8)).toEqual(before);
    expect(await storage.get('offline:u7:queue:5')).toBeNull();
  });

  it('signing out after someone else signed in leaves their session', async () => {
    await signInAs(B, 'token-b');
    expect(await signOutSession(tokens, 7, 'token-a')).toBe(false);
    expect([session.token, getOwner(), await storedUser()]).toEqual(['token-b', 8, B]);
  });
});

describe('L212.1: an answer for a session that is gone writes nothing', () => {
  const ok = () => new Response(JSON.stringify({ submission: { id: 5 } }), { status: 200 });

  it.each([
    ['submit', 'submissions/5/submit'],
    ['return', 'submissions/5/return'],
    ['received', 'submissions/5/received'],
    ['sign-off', 'submissions/5/sign-off'],
    ['a waiver', 'waivers'],
    ['an announcement', 'admin/announcements'],
    ['an admin action', 'admin/users/3/deactivate'],
  ])('%s: the mutation’s success handler never runs', async (_name, path) => {
    const out = held<Response>();
    vi.stubGlobal('fetch', vi.fn(() => out.promise));
    const qc = new QueryClient();
    const wrote = vi.fn((data: unknown) => qc.setQueryData(['submission', 5], data));
    const run = new MutationObserver(qc, { mutationFn: () => api(path, { method: 'POST', body: {} }), onSuccess: wrote }).mutate();
    const done = expect(run).rejects.toMatchObject({ code: 'session_changed' });
    await vi.waitFor(() => expect(fetch).toHaveBeenCalled());
    await handOver();
    out.resolve(ok());
    await done;
    expect([wrote.mock.calls.length, qc.getQueryData(['submission', 5])]).toEqual([0, undefined]);
    qc.clear();
  });

  it('with the same session the answer is used', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => ok()));
    expect(await api('submissions/5/submit', { method: 'POST' })).toEqual({ submission: { id: 5 } });
  });
  it('a save keeps its answer, so the queue of who made it can be cleared', async () => {
    const out = held<Response>();
    vi.stubGlobal('fetch', vi.fn(() => out.promise));
    const run = api('submissions/5', { method: 'PUT', body: {}, anySession: true });
    await vi.waitFor(() => expect(fetch).toHaveBeenCalled());
    await handOver();
    out.resolve(ok());
    expect(await run).toEqual({ submission: { id: 5 } });
  });
});

describe('L212.2: a late failed save keeps its owner’s name', () => {
  it('restores the record sign-out removed, so the sign-in note and the sign-out question name them', async () => {
    await storage.set('offline:u7:me', { id: 7, name: 'A', email: 'a@example.test', phone: '+256700000007' });
    const asked = await askSession(getToken);
    await handOver();
    expect(await storage.get('offline:u7:me')).toBeNull();
    await keepFailedSave(asked, 5, batch, refused(0));
    expect(await storage.get('offline:u7:me')).toEqual({ id: 7, name: 'A', email: 'a@example.test', phone: '+256700000007' });
    expect(await waitingPeople()).toEqual([{ id: 7, name: 'A' }]);
    expect(await unsentCount(7)).toBe(1);
  });
});

describe('L212.3: a sign-in answer that is not one', () => {
  it.each([
    ['a portal page', '<html>Log in to Wi-Fi</html>'],
    ['no token', '{"user":{"id":7}}'],
    ['no user', '{"token":"t"}'],
  ])('%s counts as no connection', async (_name, body) => {
    vi.stubGlobal('fetch', vi.fn(async () => new Response(body, { status: 200 })));
    const data = await api('auth/login', { method: 'POST', auth: false, body: {} });
    expect(() => assertSignedIn(data)).toThrow(expect.objectContaining({ status: 0, code: 'network' }));
  });
  it('a real one passes', () => {
    expect(() => assertSignedIn({ token: 't', user: { id: 7 } })).not.toThrow();
  });
});

describe('time limits', () => {
  it('30 s for a request, 120 s for a transfer', () => {
    expect([REQUEST_MS, TRANSFER_MS]).toEqual([30_000, 120_000]);
  });
  it('a request that hangs is aborted and counts as no connection', async () => {
    vi.useFakeTimers();
    let signal: AbortSignal | undefined;
    vi.stubGlobal('fetch', vi.fn((_url: string, init: RequestInit) => { signal = init.signal!; return new Promise<Response>(() => {}); }));
    const done = expect(api('me')).rejects.toMatchObject({ status: 0, code: 'network' });
    await vi.advanceTimersByTimeAsync(REQUEST_MS);
    await done;
    expect(signal?.aborted).toBe(true);
  });
  it('a body that stalls is inside the limit', async () => {
    vi.useFakeTimers();
    const done = expect(withTimeLimit(10, () => new Promise(() => {}))).rejects.toThrow('timeout');
    await vi.advanceTimersByTimeAsync(10);
    await done;
  });
});
