/** What the server takes as a paper scan on a request (API_CONTRACT.md "Requests"): JPEG, PNG or PDF, at most 5 MB, at most 10 a request. */
export const SCAN_TYPES = 'image/jpeg,image/png,application/pdf';
export const MAX_SCAN_BYTES = 5 * 1024 * 1024;
export const MAX_SCANS = 10;

export function scanProblem(file: { type: string; size: number }): 'type' | 'size' | null {
  if (!['image/jpeg', 'image/png', 'application/pdf'].includes(file.type)) return 'type';
  if (file.size > MAX_SCAN_BYTES) return 'size';
  return null;
}
