import { isRetired } from '../structure/model';

export type OrgDistrict = { id: number; name: string; type?: string | null; retired_on?: string | null; status?: string };
export type OrgZone = { id: number; code: string; name: string; type?: string; retired_on?: string | null; status?: string; districts: OrgDistrict[] };

/**
 * Zones and districts for pickers. `GET /directory/org` lists retired ones too (past reports keep them), so they are left out
 * unless the screen filters past periods (`includeRetired`): a retired item is never offered for a new choice (D29).
 */
export function withoutRetired(zones: OrgZone[], today: string): OrgZone[] {
  const live = (x: { retired_on?: string | null }) => !isRetired(x, today); // a later `retired_on` is only scheduled
  return zones.filter(live).map((z) => ({ ...z, districts: z.districts.filter(live) }));
}
