/** L206: what one person has stored on this device, pure (no React): unsent changes, wiping, the upgrade move. */
import { typedPaths } from '../features/forms/calculatedPaths';
import type { SectionDef } from '../features/forms/types';
import { runLeaveDevice } from '../lib/session';
import { churchChoiceKey, userKey, userPrefix } from './owner';
import { collapseQueue, type QueuedBatch } from './queue';
import { storage } from './storage';

/** Set once the items stored before L206 have been given to someone, or may no longer be. */
const ADOPTED_KEY = 'offline:namespaced';
const LEGACY_ITEM = /^offline:(sub:\d+|queue:\d+|my-forms)$/;
const QUEUE_KEY = /^offline:u(\d+):queue:(\d+)$/;

/** The reports with changes not sent yet, of one person. */
export async function queuedIds(userId: number): Promise<number[]> {
  return (await storage.keys()).flatMap((k) => {
    const m = QUEUE_KEY.exec(k);
    return m && Number(m[1]) === userId ? [Number(m[2])] : [];
  });
}

/** How many changes of one person are waiting to be sent. */
export async function unsentCount(userId: number): Promise<number> {
  let n = 0;
  for (const id of await queuedIds(userId)) {
    const queue = (await storage.get<QueuedBatch[]>(userKey(userId, `queue:${id}`))) ?? [];
    // Counted as the report's own panel counts them: what was typed.
    const cached = await storage.get<{ submission?: { definition?: { sections?: SectionDef[] } } }>(userKey(userId, `sub:${id}`));
    n += typedPaths(cached?.submission?.definition?.sections, collapseQueue(queue).paths).length;
  }
  return n;
}

/** Those whose unsent changes are waiting on this device (the sign-in note). */
export async function waitingPeople(): Promise<{ id: number; name: string }[]> {
  const ids = [...new Set((await storage.keys()).flatMap((k) => QUEUE_KEY.exec(k)?.[1] ?? []).map(Number))];
  const people: { id: number; name: string }[] = [];
  for (const id of ids) {
    const me = await storage.get<{ name?: string }>(userKey(id, 'me'));
    if (me?.name && (await unsentCount(id)) > 0) people.push({ id, name: me.name });
  }
  return people;
}

export type StoredIdentity = { id?: number; name?: string; email?: string; phone?: string };

/**
 * The stored `/me` goes. While anything of theirs is still on the device, who they are stays: the name for the
 * sign-in note, the email and phone so a refused sign-in can find their data (L207.1).
 */
export async function dropStoredMe(userId: number): Promise<void> {
  const key = userKey(userId, 'me');
  const me = await storage.get<StoredIdentity>(key);
  const kept = (await storage.keys()).some((k) => k !== key && k.startsWith(userPrefix(userId)));
  if (me && kept) await storage.set(key, { id: userId, name: me.name, email: me.email, phone: me.phone });
  else await storage.remove(key);
}

/** Signing out: the server data can be fetched again; the queue stays, with the reports it was made on. */
export async function clearServerData(userId: number): Promise<void> {
  const queued = await queuedIds(userId);
  const prefix = userPrefix(userId);
  const keep = new Set(queued.flatMap((id) => [`${prefix}queue:${id}`, `${prefix}sub:${id}`, `${prefix}refused:${id}`]));
  if (queued.length > 0) keep.add(`${prefix}me`);
  for (const key of await storage.keys()) {
    if (key.startsWith(prefix) && !keep.has(key)) await storage.remove(key);
  }
}

/** L216.4: the accounts wiped in this run. A late failed save for one of them is dropped. */
const wiped = new Set<number>();

export const wasWiped = (userId: number): boolean => wiped.has(userId);

/** The same account signed in again: it has a device once more. */
export const unwipe = (userId: number): void => {
  wiped.delete(userId);
};

/** A deactivated or rejected account: everything of theirs, the queue included. */
export async function wipeUser(userId: number): Promise<void> {
  wiped.add(userId);
  await runLeaveDevice();
  for (const key of await storage.keys()) {
    if (key.startsWith(userPrefix(userId))) await storage.remove(key);
  }
  await storage.remove(churchChoiceKey(userId));
}

/** The same normalisation as the API's sign-in (`Support/Phone`). */
function phoneKey(input: string): string | null {
  const cleaned = input.trim().replace(/[\s().-]/g, '');
  if (!/^\+?\d+$/.test(cleaned)) return null;
  if (cleaned.startsWith('+')) return cleaned;
  if (cleaned.startsWith('00')) return `+${cleaned.slice(2)}`;
  return cleaned.startsWith('0') ? `+256${cleaned.slice(1)}` : `+${cleaned}`;
}

/** The stored people a sign-in identifier (email or phone as typed) belongs to. */
export async function usersMatching(identifier: string): Promise<number[]> {
  const email = identifier.includes('@') ? identifier.trim().toLowerCase() : null;
  const phone = email ? null : phoneKey(identifier);
  const found: number[] = [];
  for (const key of await storage.keys()) {
    const m = /^offline:u(\d+):me$/.exec(key);
    if (!m) continue;
    const me = await storage.get<StoredIdentity>(key);
    const same = email ? me?.email?.toLowerCase() === email : phone !== null && phoneKey(me?.phone ?? '') === phone;
    if (same) found.push(Number(m[1]));
  }
  return found;
}

/** Upgrade: items stored before L206 move under the stored token's user, once. */
export async function adoptLegacy(userId: number): Promise<void> {
  if (await storage.get(ADOPTED_KEY)) return;
  for (const key of await storage.keys()) {
    const m = LEGACY_ITEM.exec(key);
    if (!m) continue;
    await storage.set(userKey(userId, m[1]), await storage.get(key));
    await storage.remove(key);
  }
  // The shared stored user of the first L205 build.
  await storage.remove('offline:me');
  await storage.set(ADOPTED_KEY, true);
}

/** With no stored token the old items are nobody's: they stay untouched and are never moved or sent. */
export const abandonLegacy = (): Promise<void> => storage.set(ADOPTED_KEY, true);
