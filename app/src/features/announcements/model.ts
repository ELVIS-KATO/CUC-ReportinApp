/** Announcements (L200), pure: the audiences, the compose rules, the attachment rules and what a Sent row may do. */

export const AUDIENCES = ['everyone', 'departmentals', 'pastors', 'officers'] as const;
export type Audience = (typeof AUDIENCES)[number];

export type AnnouncementAttachment = { name: string | null; mime: string | null; size: number | null };

export type InboxAnnouncement = {
  id: number;
  title: string;
  body: string;
  author: string | null;
  audience_kind?: string;
  published_at: string;
  edited_at?: string | null;
  read: boolean;
  /** L212.4: on `GET /announcements/{id}`; absent on an older server. */
  state?: 'draft' | 'published' | 'hidden';
  has_attachment?: boolean;
  attachment?: AnnouncementAttachment | null;
};

export type SentAnnouncement = {
  id: number;
  title: string;
  body: string;
  audience_kind: Audience | 'legacy';
  status: 'draft' | 'published' | 'hidden';
  published_at: string | null;
  edited_at: string | null;
  hidden_at: string | null;
  created_at: string;
  author: { id: number; name: string } | null;
  attachment: AnnouncementAttachment | null;
  reads_count: number;
  can: { edit: boolean; publish: boolean; hide: boolean; unhide: boolean; delete: boolean };
};

/**
 * Whether opening one announcement records it as read: only a published one. Without `state` (an older server): a
 * draft never does, and neither does one the inbox leaves out although it belongs in the pages loaded (hidden).
 */
export function mayMarkRead(target: InboxAnnouncement, rows: Pick<InboxAnnouncement, 'id' | 'published_at'>[], more: boolean): boolean {
  if (target.read) return false;
  if (target.state) return target.state === 'published';
  if (!target.published_at) return false;
  if (rows.some((r) => r.id === target.id)) return true;
  const oldest = rows.at(-1)?.published_at;
  return more && !!oldest && target.published_at < oldest;
}

export const audienceKey = (kind: string): string => `announcements.audience_${(AUDIENCES as readonly string[]).includes(kind) ? kind : 'legacy'}`;

export type SentAction = 'edit' | 'publish' | 'hide' | 'unhide' | 'delete';

/** The buttons of a row, in order, from the server's `can` alone. */
export function sentActions(row: Pick<SentAnnouncement, 'can'>): SentAction[] {
  return (['publish', 'edit', 'hide', 'unhide', 'delete'] as const).filter((a) => row.can[a]);
}

// ---- compose ------------------------------------------------------------------------------------------------

export const TITLE_MAX = 200;
export const BODY_MAX = 5000;
export { ATTACHMENT_TYPES, attachmentProblem, MAX_ATTACHMENT_BYTES } from '../files/rules';

export type ComposeState = { title: string; body: string; audience: Audience | null };

/** Nothing is preselected, so no one broadcasts to everyone by accident. */
export const EMPTY_COMPOSE: ComposeState = { title: '', body: '', audience: null };

export function composeReady(c: ComposeState): boolean {
  return c.title.trim() !== '' && c.body.trim() !== '' && c.audience !== null;
}

/** An edit starts from the row; a legacy audience is left unchosen (the server keeps it unless a new one is sent). */
export function composeFrom(row: SentAnnouncement): ComposeState {
  return { title: row.title, body: row.body, audience: row.audience_kind === 'legacy' ? null : row.audience_kind };
}

/** A published row keeps its audience (`audience_locked`); a legacy one may be edited without choosing one. */
export function editReady(c: ComposeState, row: Pick<SentAnnouncement, 'audience_kind' | 'published_at'>): boolean {
  return c.title.trim() !== '' && c.body.trim() !== '' && (c.audience !== null || row.audience_kind === 'legacy');
}

/** The fields of a new announcement (`publish` false saves a draft). */
export function createFields(c: ComposeState, publish: boolean): { title: string; body: string; audience_kind: Audience; publish: boolean } {
  return { title: c.title.trim(), body: c.body.trim(), audience_kind: c.audience as Audience, publish };
}

/** The fields of an edit: a published announcement never sends its audience. */
export function updateFields(c: ComposeState, row: Pick<SentAnnouncement, 'published_at'>, removeAttachment: boolean): Record<string, string | boolean> {
  return {
    title: c.title.trim(),
    body: c.body.trim(),
    ...(!row.published_at && c.audience ? { audience_kind: c.audience } : {}),
    ...(removeAttachment ? { remove_attachment: true } : {}),
  };
}

/** Multipart form values are strings; Laravel reads booleans as 1 or 0. */
export function multipartFields(fields: Record<string, string | boolean>): Record<string, string> {
  return Object.fromEntries(Object.entries(fields).map(([k, v]) => [k, typeof v === 'boolean' ? (v ? '1' : '0') : v]));
}
