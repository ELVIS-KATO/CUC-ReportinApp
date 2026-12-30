/**
 * D101 (L342.3): a system owner reads the home conference's reports as an officer does, read-only. `GET /me`
 * names that conference in `reading_conference` (null for everyone else), so the app goes by that answer and
 * never by the role's name.
 */
type Named = { name: string } | null | undefined;
type Reader = { conference?: Named; reading_conference?: Named } | null | undefined;

export const isReader = (user: Reader): boolean => !!user?.reading_conference;

/** The conference a screen names: the account's own, or the one it reads. */
export const conferenceName = (user: Reader): string | undefined => user?.conference?.name ?? user?.reading_conference?.name;
