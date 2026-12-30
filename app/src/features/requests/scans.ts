/**
 * Paper scans on a request (D4, L148): a camera or file picker, then the upload. A director on a phone
 * photographs the paper form or chooses its PDF; on a computer a file is chosen. Photos are compressed on the phone; a PDF
 * goes as it is. Online only, like every attachment.
 */
import { ApiError } from '../../lib/api';
import { postFile } from '../admin/upload';
import type { RequestFile } from '../builder/api';
import { pickFile } from '../files/pick';

export { MAX_SCANS, scanProblem } from './scanRules';

/** Picks a scan and uploads it to the request. Throws `cancelled` when nothing was chosen. */
export async function pickAndUploadScan(requestId: number): Promise<RequestFile> {
  // A page of paper is read at 2000 px; the 5 MB limit is kept with room to spare.
  const file = await pickFile({ sources: ['camera', 'library', 'pdf'], maxWidth: 2000, quality: 0.75 });
  if (!file) throw new ApiError(0, 'cancelled', 'No file chosen');
  return (await postFile<{ file: RequestFile }>(`form-requests/${requestId}/files`, 'file', file)).file;
}
