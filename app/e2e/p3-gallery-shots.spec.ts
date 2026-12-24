import { test, type Page } from '@playwright/test';
import path from 'node:path';

import { CONFIG, USER } from './p2-mocks';

/**
 * Phase 3 stage 4 screenshots with a mocked API (no backend needed): the component gallery and the treasurer
 * sample screens. Skipped in the default e2e run.
 *   P3_SHOTS=1 E2E_BASE_URL=http://127.0.0.1:8123 npx playwright test e2e/p3-gallery-shots.spec.ts --project=desktop
 * Serve an `EXPO_PUBLIC_GALLERY=1 expo export --platform web` build at E2E_BASE_URL (the gallery is for the IT admin
 * in development builds, or in a build made with that flag). Output: P3_SHOTS_DIR (default design/p3).
 */
const ENABLED = !!process.env.P3_SHOTS;
const OUT = process.env.P3_SHOTS_DIR ?? path.resolve(__dirname, '../../design/p3');
const API = 'http://api.test/api/v1';
const SECTIONS = ['theme', 'glass', 'buttons', 'inputs', 'pickers', 'choosers', 'controls', 'feedback', 'tables', 'cards', 'dialogs', 'states', 'shell'];
const VIEWS = ['home', 'sabbath', 'declaration', 'givers', 'history', 'executive'];
const SIZES = [{ size: '1440', width: 1440, height: 1100 }, { size: '390', width: 390, height: 1800 }];
const SCHEMES = ['light', 'dark'] as const;

async function mockApi(page: Page) {
  page.on('pageerror', (e) => console.log('PAGEERROR', e.message));
  page.on('console', (m) => { if (m.type() === 'error') console.log('CONSOLE', m.text().slice(0, 300)); });
  await page.context().addInitScript((api) => {
    window.localStorage.setItem('api_base', api);
    window.localStorage.setItem('auth.token', 'test-token');
    window.localStorage.setItem('cuc_pref_theme', 'system');
  }, API);
  await page.route(`${API}/**`, async (route) => {
    const req = route.request();
    const cors = { 'access-control-allow-origin': '*', 'access-control-allow-headers': '*', 'access-control-allow-methods': '*' };
    if (req.method() === 'OPTIONS') return route.fulfill({ status: 204, headers: cors });
    const p = new URL(req.url()).pathname.replace('/api/v1/', '');
    const json = (body: unknown) => route.fulfill({ status: 200, headers: cors, contentType: 'application/json', body: JSON.stringify(body) });
    if (p === 'me') return json({ user: USER });
    if (p === 'config') return json(CONFIG);
    if (p.startsWith('i18n/')) return json({ locale: p.slice(5), version: 'v-test-1', app: {}, term: {} });
    return json({ data: [], unread: 0 });
  });
}

test.describe('p3 gallery and treasurer screenshots', () => {
  test.skip(!ENABLED, 'set P3_SHOTS=1');
  for (const scheme of SCHEMES) {
    for (const v of SIZES) {
      test(`gallery ${scheme} ${v.size}`, async ({ page }) => {
        await page.setViewportSize({ width: v.width, height: v.height });
        await page.emulateMedia({ colorScheme: scheme });
        await mockApi(page);
        await page.goto('/gallery');
        await page.getByTestId('gallery-theme').waitFor();
        for (const s of SECTIONS) {
          await page.getByTestId(`gallery-${s}`).screenshot({ path: path.join(OUT, `gallery-${s}-${v.size}-${scheme}.png`) });
        }
      });
      test(`treasurer ${scheme} ${v.size}`, async ({ page }) => {
        await page.setViewportSize({ width: v.width, height: v.height });
        await page.emulateMedia({ colorScheme: scheme });
        await mockApi(page);
        for (const view of VIEWS) {
          await page.goto(`/gallery/treasurer?view=${view}`);
          await page.getByTestId('sample-banner').waitFor();
          await page.waitForTimeout(600);
          await page.screenshot({ path: path.join(OUT, `treasurer-${view}-${v.size}-${scheme}.png`), fullPage: false });
        }
      });
    }
  }
});
