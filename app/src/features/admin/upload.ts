import { Platform } from 'react-native';

import { API_BASE, assertSameSession, refusedError, tokenRefused, transfer } from '../../lib/api';
import { appHeaders } from '../../lib/appHeaders';
import { filePart, type FileToSend } from '../../lib/filePart';
import { getToken } from '../../lib/storage';
import { getOwner } from '../../offline/owner';

/** Multipart POST for admin uploads (logo, church CSV import). */
export async function postFile<T>(path: string, field: string, file: FileToSend, extra: Record<string, string> = {}): Promise<T> {
  const sender = getOwner();
  const token = await getToken();
  const body = new FormData();
  body.append(field, await filePart(file));
  for (const [k, v] of Object.entries(extra)) body.append(k, v);

  const { res, json } = await transfer(async (signal) => {
    const res = await fetch(`${API_BASE}/${path}`, {
      method: 'POST',
      headers: { Accept: 'application/json', ...appHeaders(), ...(token ? { Authorization: `Bearer ${token}` } : {}) },
      body,
      signal,
    });
    return { res, json: await res.json().catch(() => ({})) };
  });
  if (res.status === 401 && token) await tokenRefused(token, json?.error?.code, sender);
  if (!res.ok) {
    throw refusedError(res.status, json?.error, res.headers, 'upload_failed', `Upload failed (${res.status})`);
  }
  await assertSameSession(token, sender);
  return json as T;
}

/** Web-only file picker; native callers should pass an asset URI instead. */
export function pickFileWeb(accept: string): Promise<File | null> {
  if (Platform.OS !== 'web') return Promise.resolve(null);
  return new Promise((resolve) => {
    const input = document.createElement('input');
    input.type = 'file';
    input.accept = accept;
    input.onchange = () => resolve(input.files?.[0] ?? null);
    input.oncancel = () => resolve(null);
    input.click();
  });
}
