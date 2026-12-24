import { test as base } from '@playwright/test';

/**
 * E2E base fixture: points the app at the test API via the `api_base`
 * localStorage override (see src/lib/api.ts) instead of relying on a baked
 * E2E_API_BASE_URL in the served bundle. An init script runs before any app
 * JS on every navigation, so even a stale Metro bundle is redirected.
 * The env var stays as a fallback for older bundles without the override.
 */

const API = process.env.E2E_API_BASE_URL ?? 'http://127.0.0.1:8001/api/v1';

export const test = base.extend({
  context: async ({ context }, use) => {
    await context.addInitScript((apiBase) => {
      try {
        window.localStorage.setItem('api_base', apiBase);
      } catch {
        // ignore — api.ts falls back to baked config
      }
    }, API);
    await use(context);
  },
});

export { expect } from '@playwright/test';
