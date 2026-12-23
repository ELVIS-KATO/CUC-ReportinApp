import type { TFunction } from 'i18next';

/** D79: every new or changed password is 8 to 12 characters with at least one letter and one number. */
export const PASSWORD_MIN = 8;
export const PASSWORD_MAX = 12;

export type PasswordProblem = 'length' | 'letter' | 'number';

/** Returns what is wrong with a new password (empty array = fine). */
export function passwordProblems(pw: string): PasswordProblem[] {
  const out: PasswordProblem[] = [];
  // Count characters (code points) as the server does, not UTF-16 units.
  const len = Array.from(pw).length;
  if (len < PASSWORD_MIN || len > PASSWORD_MAX) out.push('length');
  // Same classes as the server's PasswordRule: plain A-Z/a-z and 0-9.
  if (!/[A-Za-z]/.test(pw)) out.push('letter');
  if (!/[0-9]/.test(pw)) out.push('number');
  return out;
}

export const isValidPassword = (pw: string): boolean => passwordProblems(pw).length === 0;

type Translate = TFunction;

/** The rule as one sentence for a hint under a password box. */
export const passwordRuleText = (t: Translate): string => t('auth.password_rule', { min: PASSWORD_MIN, max: PASSWORD_MAX });

/** Inline error for a password the user has typed that breaks the rule; undefined while empty or fine. */
export function passwordErrorText(pw: string, t: Translate): string | undefined {
  return pw !== '' && !isValidPassword(pw) ? passwordRuleText(t) : undefined;
}
