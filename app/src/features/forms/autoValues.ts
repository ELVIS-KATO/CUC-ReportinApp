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
