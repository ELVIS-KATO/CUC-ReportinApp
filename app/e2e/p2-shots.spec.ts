import { expect, test, type Page } from '@playwright/test';
import path from 'node:path';

import { APP_OVERRIDES, CONFIG, FORM_DEF, FORM_LABELS, FORMS, SETTINGS, TERMS, USER } from './p2-mocks';

/**
 * Phase 2A screenshots with a mocked API (no backend needed). Skipped in the default e2e run.
 *   P2_SHOTS=1 E2E_BASE_URL=http://127.0.0.1:8099 npx playwright test e2e/p2-shots.spec.ts --project=desktop
 * Serve an `expo export --platform web` build at E2E_BASE_URL. Output: P2_SHOTS_DIR (default design/p2).
 */
const ENABLED = !!process.env.P2_SHOTS;
const OUT = process.env.P2_SHOTS_DIR ?? path.resolve(__dirname, '../../design/p2');
const API = 'http://api.test/api/v1';

const VIEWS = [
  { size: '1440', width: 1440, height: 1000 },
  { size: '390', width: 390, height: 1600 },
];
const SCHEMES = ['light', 'dark'] as const;

async function mockApi(page: Page, signedIn = true) {
  page.on('pageerror', (e) => console.log('PAGEERROR', e.message));
  page.on('console', (m) => { if (m.type() === 'error') console.log('CONSOLE', m.text().slice(0, 300)); });
  await page.context().addInitScript(([api, signed]) => {
    window.localStorage.setItem('api_base', api);
    if (signed) window.localStorage.setItem('auth.token', 'test-token');
    window.localStorage.setItem('cuc_pref_theme', 'system');
  }, [API, signedIn] as const);
  await page.route(`${API}/**`, async (route) => {
    const req = route.request();
    const cors = { 'access-control-allow-origin': '*', 'access-control-allow-headers': '*', 'access-control-allow-methods': '*' };
    if (req.method() === 'OPTIONS') return route.fulfill({ status: 204, headers: cors });
    const url = new URL(req.url());
    const p = url.pathname.replace('/api/v1/', '');
    const json = (body: unknown) => route.fulfill({ status: 200, headers: cors, contentType: 'application/json', body: JSON.stringify(body) });
    if (p === 'me') return signedIn ? json({ user: USER }) : route.fulfill({ status: 401, headers: cors, contentType: 'application/json', body: JSON.stringify({ code: 'unauthenticated', message: 'Sign in' }) });
    if (p === 'config') return json(CONFIG);
    if (p.startsWith('i18n/')) return json({ locale: p.slice(5), version: 'v-test-1', app: {}, term: {} });
    if (p === 'admin/settings') return json(SETTINGS);
    if (p === 'design/forms') return json({ data: FORMS });
    if (p.startsWith('design/forms/')) return json({ ...FORMS[0], published: { version: 3, published_at: null, definition: FORM_DEF }, draft: null, applies_to: null });
    if (p === 'admin/translations') {
      const ns = url.searchParams.get('namespace');
      const data = ns === 'term' ? TERMS : ns === 'form' ? FORM_LABELS : APP_OVERRIDES;
      return json({ data, meta: { namespace: ns, form_key: url.searchParams.get('form_key'), locales: ['en', 'lg'] } });
    }
    if (p === 'admin/overview') return json({ attention: {}, users: {}, teams: {}, reference: {}, forms: {}, system: {} });
    if (req.method() === 'GET') return json({ data: [], meta: { last_page: 1, total: 0 }, count: 0 });
    return json({});
  });
}

async function shoot(page: Page, route: string, name: string, ready: string | RegExp, prep?: (p: Page) => Promise<void>) {
  for (const scheme of SCHEMES) {
    for (const v of VIEWS) {
      await page.setViewportSize({ width: v.width, height: v.height });
      await page.emulateMedia({ colorScheme: scheme });
      await page.goto(route, { waitUntil: 'load' });
      try {
        await expect(page.getByText(ready).first()).toBeVisible({ timeout: 90_000 });
      } catch (e) {
        await page.screenshot({ path: path.join(OUT, `FAILED_${name}_${v.size}_${scheme}.png`) }).catch(() => undefined);
        throw e;
      }
      if (prep) await prep(page);
      await page.waitForTimeout(800);
      await page.screenshot({ path: path.join(OUT, `${name}_${v.size}_${scheme}.png`) });
    }
  }
}

test.describe('p2 screenshots', () => {
  test.skip(!ENABLED, 'set P2_SHOTS=1 to take the phase 2A screenshots');
  test.setTimeout(900_000);

  test('settings sections', async ({ page }) => {
    await mockApi(page);
    for (const s of ['organisation', 'calendar', 'money', 'languages', 'dashboard', 'exports', 'session', 'backups', 'reminders']) {
      await shoot(page, `/admin/settings?section=${s}`, `settings-${s}`, /Settings/);
    }
  });

  test('login', async ({ page }) => {
    await mockApi(page, false);
    await shoot(page, '/login', 'login', /Sign in/i);
  });

  test('translations and terminology', async ({ page }) => {
    await mockApi(page);
    await shoot(page, '/admin/translations', 'translations-app', /Translations/, async (p) => {
      await p.getByLabel('Search keys and text').fill('save');
    });
    await shoot(page, '/admin/translations', 'translations-app-missing', /Translations/, async (p) => {
      await p.getByRole('switch').first().click();
    });
    await shoot(page, '/admin/translations', 'translations-form', /Translations/, async (p) => {
      await p.getByRole('button', { name: 'Form', exact: true }).click();
      await p.getByRole('button', { name: /Choose a form/ }).click();
      await p.getByRole('button', { name: /Secretary statistics/ }).click();
      await p.waitForTimeout(500);
    });
    await shoot(page, '/admin/terminology', 'terminology', /Terminology/);
  });
});
