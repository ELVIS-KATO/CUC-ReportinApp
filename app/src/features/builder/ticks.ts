/**
 * "Sent to" and "Seen by" ticks (D27, L147): pure mapping between the API rows and the lists the tick
 * panes edit. A row is {unit_key, audience, section_key}: unit_key a department or office, audience `unit`
 * (or `zone_leaders` for viewers), section_key null for the whole form.
 */
import type { AudienceRow } from './api';

export const ZONE_LEADERS = '@zone_leaders';

export type Ticks = { form: string[]; sections: Record<string, string[]> };

const valueOf = (r: AudienceRow): string | null => (r.audience === 'zone_leaders' ? ZONE_LEADERS : r.unit_key);

export function rowsToTicks(rows: readonly AudienceRow[]): Ticks {
  const ticks: Ticks = { form: [], sections: {} };
  for (const r of rows) {
    const v = valueOf(r);
    if (!v) continue;
    if (r.section_key) (ticks.sections[r.section_key] ??= []).push(v);
    else ticks.form.push(v);
  }
  return ticks;
}

export function ticksToRows(ticks: Ticks): AudienceRow[] {
  const row = (v: string, section: string | null): AudienceRow =>
    v === ZONE_LEADERS ? { unit_key: null, audience: 'zone_leaders', section_key: section } : { unit_key: v, audience: 'unit', section_key: section };
  return [
    ...[...new Set(ticks.form)].map((v) => row(v, null)),
    ...Object.entries(ticks.sections).flatMap(([s, list]) => [...new Set(list)].map((v) => row(v, s))),
  ];
}

/** Add what is locked back to a list: the owner and the recipients cannot be unticked (the server adds them too). */
export function withLocked(selected: readonly string[], locked: readonly string[]): string[] {
  return [...new Set([...locked, ...selected])];
}

/** Units the "Seen by" list holds ticked and locked: the owner, and everyone the form is sent to. */
export function lockedViewers(ownerKey: string | null | undefined, recipients: Ticks): string[] {
  const all = [...recipients.form, ...Object.values(recipients.sections).flat()];
  return [...new Set([...(ownerKey ? [ownerKey] : []), ...all])];
}

/** Drop section lists that hold nothing, so an emptied section follows the form again. */
export function compact(ticks: Ticks): Ticks {
  return { form: ticks.form, sections: Object.fromEntries(Object.entries(ticks.sections).filter(([, l]) => l.length > 0)) };
}
