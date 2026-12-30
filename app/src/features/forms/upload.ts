import { API_BASE, ApiError, assertSameSession, refusedError, tokenRefused, transfer } from '../../lib/api';
import { appHeaders } from '../../lib/appHeaders';
import { filePart } from '../../lib/filePart';
import { getToken } from '../../lib/storage';
import { getOwner } from '../../offline/owner';
import { pickFile, type PickedFile } from '../files/pick';

export type { PickedFile } from '../files/pick';

/**
 * Picks a file (a photo, or a PDF, on a phone; the file dialog on web) and uploads it as a multipart
 * attachment. Uploads are online-only: callers gate with isOnline().
 */
export async function pickAndUploadAttachment(submissionId: number, fieldKey: string): Promise<{ id: number }> {
  return uploadAttachment(submissionId, fieldKey, await pickAttachmentFile());
}

/** The file to send. Throws `cancelled` when nothing was chosen. */
export async function pickAttachmentFile(): Promise<PickedFile> {
  const file = await pickFile({ sources: ['camera', 'library', 'pdf'], maxWidth: 1600, quality: 0.7 });
  if (!file) throw new ApiError(0, 'cancelled', 'No file chosen');
  return file;
}

/** Sends a picked file. `extra` are more multipart fields (a deposit slip's banking date and amount). */
export async function uploadAttachment(
  submissionId: number,
  fieldKey: string,
  file: PickedFile,
  extra: Record<string, string> = {},
): Promise<{ id: number }> {
  const sender = getOwner();
  const token = await getToken();
  const body = new FormData();
  body.append('field_key', fieldKey);
  for (const [name, value] of Object.entries(extra)) body.append(name, value);
  body.append('file', await filePart(file));

  const { res, json } = await transfer(async (signal) => {
    const res = await fetch(`${API_BASE}/submissions/${submissionId}/attachments`, {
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
  return json.attachment;
}
