import Constants from 'expo-constants';
import { Platform } from 'react-native';

import { emitPasswordChangeRequired, isPasswordChangeRequired } from './session';
import { clearToken, getToken } from './storage';

/**
 * Base URL of the Laravel API. Overridable per build in app.config.ts extra.apiBaseUrl;
 * in development it defaults to the host machine of the Metro bundler so a phone on
 * the same network reaches `php artisan serve --host 0.0.0.0`.
 */
const LEGACY_API_BASE_KEY = ['cuc', 'api_base'].join('_');

function resolveBaseUrl(): string {
  // Escape hatch (web only, dev AND production): a stale bundle once shipped a
  // baked test API port to real users. `api_base` in localStorage wins over
  // every baked-in value so recovery is a one-line console command, not a
  // rebuild — also useful if the API ever moves to another host.
  if (Platform.OS === 'web') {
    try {
      let override = window.localStorage.getItem('api_base');
      if (!override) {
        // One-time read of the pre-phase-2 key, moved to the neutral name.
        const legacy = window.localStorage.getItem(LEGACY_API_BASE_KEY);
        if (legacy) {
          override = legacy;
          window.localStorage.setItem('api_base', legacy);
          window.localStorage.removeItem(LEGACY_API_BASE_KEY);
        }
      }
      if (override) return override.replace(/\/$/, '');
    } catch {
      // localStorage can be unavailable (private mode, sandboxed iframe)
    }
  }

  const configured = (Constants.expoConfig?.extra as { apiBaseUrl?: string } | undefined)?.apiBaseUrl;
  if (configured) return configured.replace(/\/$/, '');

  // The shared-hosting deployment serves the SPA and the Laravel API from the
  // same origin (SPA at /, API under /api), so the web build needs no baked URL
  // and works on whatever domain it is uploaded to.
  if (!__DEV__ && Platform.OS === 'web' && typeof window !== 'undefined' && window.location?.origin) {
    return `${window.location.origin}/api/v1`;
  }

  if (__DEV__) {
    // On web, `hostUri` is undefined — the web manifest is inlined at build time
    // from app.config.ts and carries no dev-server host. Deriving the API host from the
    // browser's own location lets a phone on the same Wi-Fi reach the dev API.
    if (Platform.OS === 'web' && typeof window !== 'undefined' && window.location?.hostname) {
      return `http://${window.location.hostname}:8000/api/v1`;
    }
    const hostUri = Constants.expoConfig?.hostUri;
    const host = hostUri?.split(':')[0];
    if (host && host !== 'localhost' && host !== '127.0.0.1') {
      return `http://${host}:8000/api/v1`;
    }
    return Platform.OS === 'android' ? 'http://10.0.2.2:8000/api/v1' : 'http://127.0.0.1:8000/api/v1';
  }
  return 'https://api.example.invalid/api/v1';
}

export const API_BASE = resolveBaseUrl();

export class ApiError extends Error {
  constructor(
    public status: number,
    public code: string,
    message: string,
    public fields?: Record<string, string[]>,
    public details?: unknown,
  ) {
    super(message);
  }
}

type Options = {
  method?: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';
  body?: unknown;
  auth?: boolean;
};

export async function api<T = unknown>(path: string, options: Options = {}): Promise<T> {
  const headers: Record<string, string> = { Accept: 'application/json' };
  if (options.body !== undefined) headers['Content-Type'] = 'application/json';
  if (options.auth !== false) {
    const token = await getToken();
    if (token) headers.Authorization = `Bearer ${token}`;
  }

  let response: Response;
  try {
    response = await fetch(`${API_BASE}/${path.replace(/^\//, '')}`, {
      method: options.method ?? 'GET',
      headers,
      body: options.body !== undefined ? JSON.stringify(options.body) : undefined,
    });
  } catch {
    throw new ApiError(0, 'network', 'Cannot reach the server. Check your connection and try again.');
  }

  let payload: Record<string, unknown> = {};
  try {
    payload = (await response.json()) as Record<string, unknown>;
  } catch {
    // non-JSON error page (e.g. a proxy or server crash)
  }

  // Backend envelope (bootstrap/app.php): { error: { code, message, details } }.
  const err = (payload.error ?? {}) as { code?: string; message?: string; details?: unknown };

  if (response.status === 401) {
    await clearToken();
    throw new ApiError(401, String(err.code ?? 'unauthenticated'), String(err.message ?? 'Please sign in again.'));
  }
  if (response.status === 422) {
    // details is [{field, message}] — fold into {field: messages[]} for field errors.
    const fields: Record<string, string[]> = {};
    if (Array.isArray(err.details)) {
      for (const d of err.details) {
        if (d && typeof d === 'object' && ('field' in d || 'path' in d)) {
          const rec = d as { field?: string; path?: string; message: string };
          (fields[rec.field ?? rec.path ?? '_'] ??= []).push(rec.message);
        }
      }
    }
    throw new ApiError(422, String(err.code ?? 'validation'), String(err.message ?? 'Please check the highlighted fields.'), fields, err.details);
  }
  if (!response.ok) {
    // D76: a temporary password is in force; the auth provider sends the user to "Choose a new password".
    if (isPasswordChangeRequired(response.status, err.code)) emitPasswordChangeRequired();
    throw new ApiError(
      response.status,
      String(err.code ?? 'error'),
      String(err.message ?? 'Something went wrong. Please try again.'),
      undefined,
      err.details,
    );
  }
  return payload as T;
}
