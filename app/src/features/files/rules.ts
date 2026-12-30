/** What the server takes as an attachment (API_CONTRACT.md "Attachments", "Requests", the announcements): JPEG, PNG or PDF, at most 5 MB. */
export const ATTACHMENT_TYPES = 'application/pdf,image/jpeg,image/png';
export const MAX_ATTACHMENT_BYTES = 5 * 1024 * 1024;

export function attachmentProblem(file: { type: string; size: number }): 'type' | 'size' | null {
  if (!ATTACHMENT_TYPES.split(',').includes(file.type)) return 'type';
  return file.size > MAX_ATTACHMENT_BYTES ? 'size' : null;
}
