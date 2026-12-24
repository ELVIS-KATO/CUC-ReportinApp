/**
 * Who may open the component gallery and the treasurer sample screens (L31, L32): the IT admin (or the
 * system owner), in a development build. An exported build shows them only when it was built with
 * EXPO_PUBLIC_GALLERY=1 (for the owner's review of the sample screens). Pure, so it is unit-tested.
 */
export const GALLERY_ROLES = ['it_admin', 'system_owner'] as const;

export function galleryAllowed(input: { roles: readonly string[]; dev: boolean; flag?: string }): boolean {
  const admin = GALLERY_ROLES.some((r) => input.roles.includes(r));
  return admin && (input.dev || input.flag === '1');
}
