import { expect, test, type Page } from '@playwright/test';
import path from 'node:path';

import { ADMIN, CONFIG, HISTORY, MOVE_PREVIEW, ORG, RETIRE_BLOCKED, TERM_EN, TREE, TYPES } from './p2b-mocks';

/**
 * Phase 2B screenshots with a mocked API (no backend needed). Skipped in the default e2e run.
 *   P2_SHOTS=1 E2E_BASE_URL=http://127.0.0.1:8099 npx playwright test e2e/p2b-shots.spec.ts --project=desktop
 * Serve an `expo export --platform web` build at E2E_BASE_URL. Output: P2B_SHOTS_DIR (default design/p2b).
 */
const ENABLED = !!process.env.P2_SHOTS;
const OUT = process.env.P2B_SHOTS_DIR ?? path.resolve(__dirname, '../../design/p2b');
const API = 'http://api.test/api/v1';
const VIEWS = [{ size: '1440', width: 1440, height: 1000 }, { size: '390', width: 390, height: 1500 }];
const SCHEMES = ['light', 'dark'] as const;

async function mockApi(page: Page) {
  page.on('pageerror', (e) => console.log('PAGEERROR', e.message));
  page.on('console', (m) => { if (m.type() === 'error') console.log('CONSOLE', m.text().slice(0, 300)); });
  await page.context().addInitScript((api) => {
    window.localStorage.setItem('cuc_api_base', api);
    window.localStorage.setItem('auth.token', 'test-token');
    window.localStorage.setItem('cuc_pref_theme', 'system');
  }, API);
  await page.route(`${API}/**`, async (route) => {
    const req = route.request();
    const cors = { 'access-control-allow-origin': '*', 'access-control-allow-headers': '*', 'access-control-allow-methods': '*' };
    if (req.method() === 'OPTIONS') return route.fulfill({ status: 204, headers: cors });
    const url = new URL(req.url());
    const p = url.pathname.replace('/api/v1/', '');
    const json = (body: unknown, status = 200) => route.fulfill({ status, headers: cors, contentType: 'application/json', body: JSON.stringify(body) });
    if (p === 'me') return json({ user: ADMIN });
    if (p === 'config') return json(CONFIG);
    if (p.startsWith('i18n/')) return json({ locale: p.slice(5), version: 'v-test-1', app: {}, term: p === 'i18n/en' ? TERM_EN : {} });
    if (p === 'admin/structure/tree') {
      const q = url.searchParams.get('search')?.toLowerCase();
      if (q) {
        const zones = TREE.zones.map((z) => ({ ...z, districts: z.districts.map((d) => ({ ...d, churches: (d.churches as { name: string }[]).filter((c) => c.name.toLowerCase().includes(q)) })).filter((d) => d.churches.length > 0) })).filter((z) => z.districts.length > 0);
        return json({ ...TREE, zones });
      }
      return json(TREE);
    }
    if (p === 'admin/structure/types') return json({ data: TYPES.filter((t) => t.level === (url.searchParams.get('level') ?? t.level)) });
    if (p.endsWith('/history')) return json(HISTORY);
    if (p.endsWith('/move/preview')) return json(MOVE_PREVIEW);
    if (p.endsWith('/retire/preview')) return json(RETIRE_BLOCKED);
    if (p === 'directory/org') return json(ORG);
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
        if (prep) await prep(page);
      } catch (e) {
        await page.screenshot({ path: path.join(OUT, `FAILED_${name}_${v.size}_${scheme}.png`) }).catch(() => undefined);
        throw e;
      }
      await page.waitForTimeout(800);
      await page.screenshot({ path: path.join(OUT, `${name}_${v.size}_${scheme}.png`) });
    }
  }
}

const selectKasubi = async (p: Page) => {
  const wide = (p.viewportSize()?.width ?? 0) >= 900;
  if (wide) {
    await p.getByRole('button', { name: 'Open Makerere' }).click();
    await p.getByRole('button', { name: /^Kasubi Church, Church/ }).first().click();
  } else {
    await p.getByRole('button', { name: /^Central Zone, Zone/ }).click();
    await p.getByRole('button', { name: /^Makerere, District/ }).first().click();
    await p.getByRole('button', { name: /^Kasubi Church, Church/ }).click();
  }
  await expect(p.getByRole('button', { name: 'Move', exact: true })).toBeVisible();
};

test.describe('p2b screenshots', () => {
  test.skip(!ENABLED, 'set P2_SHOTS=1 to take the phase 2B screenshots');
  test.setTimeout(900_000);

  test('structure', async ({ page }) => {
    await mockApi(page);
    await shoot(page, '/admin/structure', 'structure-tree', /Zones and the station/);
    await shoot(page, '/admin/structure', 'structure-detail', /Zones and the station/, async (p) => { await selectKasubi(p); });
    await shoot(page, '/admin/structure', 'structure-search', /Zones and the station/, async (p) => {
      await p.getByLabel('Search').first().fill('kasubi');
      await p.waitForTimeout(1200);
    });
    await shoot(page, '/admin/structure', 'structure-move-preview', /Zones and the station/, async (p) => {
      await selectKasubi(p);
      await p.getByRole('button', { name: 'Move', exact: true }).click();
      await p.getByRole('button', { name: /Choose district/i }).click();
      await p.getByRole('button', { name: 'Mengo' }).last().click();
      await p.getByRole('button', { name: 'Preview', exact: true }).click();
      await expect(p.getByText(/The move takes effect at once/)).toBeVisible();
    });
    await shoot(page, '/admin/structure', 'structure-history', /Zones and the station/, async (p) => {
      await selectKasubi(p);
      await p.getByRole('button', { name: 'History', exact: true }).click();
      await expect(p.getByText('Where it has been')).toBeVisible();
    });
    await shoot(page, '/admin/structure', 'structure-retire-blocked', /Zones and the station/, async (p) => {
      const wide = (p.viewportSize()?.width ?? 0) >= 900;
      if (wide) await p.getByRole('button', { name: /^Makerere, District/ }).first().click();
      else { await p.getByRole('button', { name: /^Central Zone, Zone/ }).click(); await p.getByRole('button', { name: 'Details of Makerere' }).click(); }
      await p.getByRole('button', { name: 'Retire', exact: true }).click();
      await p.getByRole('button', { name: 'Preview', exact: true }).click();
      await expect(p.getByText(/items under it are still listed/).first()).toBeVisible();
    });
    await shoot(page, '/admin/structure?tab=types', 'structure-types', /Church types/);
  });
});
