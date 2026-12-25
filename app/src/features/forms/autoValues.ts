/**
 * L135: the values the system fills in. `GET /submissions/{id}` sends `auto_values` ("<section>.<field>": text) for
 * the read-only `auto` fields that have a `source` (leader, district, zone, date); they are what the print shows.
 * The server's value wins when it has one (the print shows it whatever is stored, PaperData::fieldValue); a field
 * the server fills nothing for keeps its stored answer.
 */
export type AutoValues = Record<string, string>;

export function withAutoValue(value: unknown, autoValues: AutoValues | null | undefined, path: string): unknown {
  const auto = autoValues?.[path];
  return typeof auto === 'string' && auto !== '' ? auto : value;
}

/** The sources the print fills with whoever sends the report (PaperData: `pastor.name`, `submitter.name`). */
const SENDER_SOURCES = new Set(['pastor.name', 'submitter.name']);

/**
 * A draft has no sender yet, so the server sends nothing for the sender's auto field and the print waits for the send
 * (L135). On the fill screen the signed-in user's name is shown as a hint ("will print as <name> when sent") for such a
 * field. Returns that name, or null when there is nothing to hint: the field is not an auto field whose source is the
 * sender, the server already sent a value, or the user has no name.
 */
export function senderPreview(
  field: { type?: string; source?: string },
  autoValues: AutoValues | null | undefined,
  path: string,
  userName: string | null | undefined,
): string | null {
  if (field.type !== 'auto' || !field.source || !SENDER_SOURCES.has(field.source)) return null;
  const sent = autoValues?.[path];
  if (typeof sent === 'string' && sent !== '') return null;
  const name = (userName ?? '').trim();
  return name === '' ? null : name;
}
