/**
 * The treasurer's current church (L346), pure: one choice for the whole flow when they are posted to two or more.
 * A one-church treasurer has no choice to make and sends no `church_id` (P55).
 */
export type PostedChurch = { id: number; name: string };
type Posted = { roles?: readonly string[]; all_postings?: { post_type: string; church?: PostedChurch | null }[] } | null | undefined;
type Subject = { type?: string; id?: number; name?: string; church?: { id: number } | null } | null | undefined;

/** The churches the person is posted to, each once, in the order of their postings. */
export function postedChurches(user: Posted): PostedChurch[] {
  const all = (user?.all_postings ?? []).flatMap((p) => (p.post_type === 'church' && p.church ? [p.church] : []));
  return all.filter((c, i) => all.findIndex((o) => o.id === c.id) === i);
}

/** The remembered church while it is still theirs, else the first posting. */
export function currentChurch(remembered: number | null | undefined, posted: readonly PostedChurch[]): PostedChurch | undefined {
  return posted.find((c) => c.id === remembered) ?? posted[0];
}

export const subjectChurchId = (subject: Subject): number | undefined =>
  subject?.type === 'church' ? (subject.church?.id ?? subject.id) : undefined;

/** The church a report's card names: only when there are two or more to tell apart. */
export const cardChurch = (posted: readonly PostedChurch[], subject: Subject): string | undefined =>
  posted.length > 1 && subject?.type === 'church' ? subject.name : undefined;

/** Of a list, what belongs to the current church. With one church nothing is left out. */
export function ofChurch<T extends { subject?: Subject }>(items: readonly T[], posted: readonly PostedChurch[], church: number | undefined): T[] {
  return items.filter((i) => posted.length < 2 || i.subject?.type !== 'church' || subjectChurchId(i.subject) === church);
}

/** The `church_id` a draft of this church is created with: only when there is a choice between churches. */
export const draftChurchId = (posted: readonly PostedChurch[], church: number | undefined): number | undefined =>
  posted.length > 1 ? church : undefined;

export const draftBody = (churchId: number | undefined): { church_id?: number } => (churchId ? { church_id: churchId } : {});

/**
 * The church the marks page shows: one asked for that is not among theirs (an officer or pastor reading it), else
 * their current church; with no posting, the one asked for.
 */
export function marksChurch(asked: string | undefined, posted: readonly PostedChurch[], current: number | undefined): number | undefined {
  const id = Number(asked) || undefined;
  if (id !== undefined && !posted.some((c) => c.id === id)) return id;
  return current;
}
