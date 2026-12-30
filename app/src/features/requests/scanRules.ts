/** What the server takes as a paper scan on a request (API_CONTRACT.md "Requests"): JPEG, PNG or PDF, at most 5 MB, at most 10 a request. */
import { attachmentProblem, ATTACHMENT_TYPES, MAX_ATTACHMENT_BYTES } from '../files/rules';

export const SCAN_TYPES = ATTACHMENT_TYPES;
export const MAX_SCAN_BYTES = MAX_ATTACHMENT_BYTES;
export const MAX_SCANS = 10;

export const scanProblem = attachmentProblem;
