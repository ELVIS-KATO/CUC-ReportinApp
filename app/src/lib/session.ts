/**
 * Session rules shared by the auth provider, the API client and the entry screens. Kept free of
 * React and Expo imports so Vitest can run them in node.
 */

/** The fields of the signed-in user that decide where the app opens. */
export type SessionUser = {
  status: 'pending' | 'approved' | 'rejected' | 'deactivated';
  must_change_password: boolean;
};

/**
 * Where a user belongs. A temporary password set by the IT admin (D76) comes first: until it is
 * replaced, the only screen is "Choose a new password".
 */
export function homeFor(user: SessionUser | null): '/login' | '/change-password' | '/pending' | '/(app)/dashboard' {
  if (!user) return '/login';
  if (user.must_change_password) return '/change-password';
  if (user.status === 'pending') return '/pending';
  if (user.status !== 'approved') return '/login';
  return '/(app)/dashboard';
}

/** The API refuses everything but /me, the password change and sign-out while a temporary password is in force. */
export function isPasswordChangeRequired(status: number, code: string | undefined): boolean {
  return status === 403 && code === 'password_change_required';
}

type Listener = () => void;
const listeners = new Set<Listener>();

/** Subscribe to "the server says the password must be changed"; returns the unsubscribe. */
export function onPasswordChangeRequired(listener: Listener): () => void {
  listeners.add(listener);
  return () => {
    listeners.delete(listener);
  };
}

/** Called by the API client when any request answers 403 password_change_required. */
export function emitPasswordChangeRequired(): void {
  for (const listener of [...listeners]) listener();
}
