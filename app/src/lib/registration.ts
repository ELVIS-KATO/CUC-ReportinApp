/** Rules of the registration cascade zone -> district -> church (D25, API_CONTRACT "Phase 2B: structure", L71). Pure, tested in node. */

export type RegisterPosition = 'district_pastor' | 'associate_pastor' | 'church_treasurer' | 'assistant_treasurer';
export type ChurchStep = 'required' | 'optional' | 'none';

export const REGISTER_POSITIONS: readonly RegisterPosition[] = ['district_pastor', 'associate_pastor', 'church_treasurer', 'assistant_treasurer'];

/** Whether the church step is needed: treasurers must pick one, an associate pastor may, a district pastor never. */
export function churchStep(position: RegisterPosition): ChurchStep {
  if (position === 'church_treasurer' || position === 'assistant_treasurer') return 'required';
  if (position === 'associate_pastor') return 'optional';
  return 'none';
}

export type RegDistrict = { id: number; name: string; churches?: { id: number; name: string }[] };

/** The churches the directory lists for a district (none when the answer predates 2B). */
export function churchesOf(districts: RegDistrict[], districtId: number | null): { id: number; name: string }[] {
  return districts.find((d) => d.id === districtId)?.churches ?? [];
}

/** The chosen church only counts while it is one of the chosen district's listed churches. */
export function validChurchId(districts: RegDistrict[], districtId: number | null, churchId: number | null): number | null {
  return churchId !== null && churchesOf(districts, districtId).some((c) => c.id === churchId) ? churchId : null;
}

/** Whether the location part of the form is complete for the position. */
export function placeComplete(input: { position: RegisterPosition; districtId: number | null; churchId: number | null; districts: RegDistrict[] }): boolean {
  if (input.districtId === null) return false;
  return churchStep(input.position) !== 'required' || validChurchId(input.districts, input.districtId, input.churchId) !== null;
}

/** `church_id` for the request: sent for treasurers and (when picked) associate pastors, never for a district pastor. */
export function churchIdForRequest(input: { position: RegisterPosition; districtId: number | null; churchId: number | null; districts: RegDistrict[] }): number | undefined {
  if (churchStep(input.position) === 'none') return undefined;
  return validChurchId(input.districts, input.districtId, input.churchId) ?? undefined;
}

export const REGISTER_CHURCH_ERRORS = ['church_required', 'church_not_in_district', 'district_not_in_zone'] as const;

/** The translation key of a registration answer the screen words itself, else null (the API's own message shows). */
export function registerErrorKey(code: string): string | null {
  return (REGISTER_CHURCH_ERRORS as readonly string[]).includes(code) ? `auth.err.${code}` : null;
}

/** Who approves the account: pastors are reviewed by a conference officer, treasurers by their district pastor (L79, D37). */
export function registerReviewKey(position: RegisterPosition): 'auth.register_sub_pastor' | 'auth.register_sub_treasurer' {
  return churchStep(position) === 'required' ? 'auth.register_sub_treasurer' : 'auth.register_sub_pastor';
}
