import { expect, test, type Page } from '@playwright/test';
import path from 'node:path';

import { APP_OVERRIDES, CONFIG, FORM_LABELS, SETTINGS, TERMS, USER } from './p2-mocks';
import { API, mockBuilder } from './p5-mocks';

/**
 * Phase 5 builder screenshots and interaction checks with a mocked API (no backend). Skipped in the default e2e run.
 *   P5_SHOTS=1 E2E_BASE_URL=http://127.0.0.1:8099 npx playwright test e2e/p5-shots.spec.ts --project=desktop
 * Serve an `expo export --platform web` build at E2E_BASE_URL. Output: P5_SHOTS_DIR (default design/p5).
 */
const ENABLED = !!process.env.P5_SHOTS;
const OUT = process.env.P5_SHOTS_DIR ?? path.resolve(__dirname, '../../design/p5');
const SCHEMES = ['light', 'dark'] as const;

async function mockApi(page: Page) {
  page.on('pageerror', (e) => console.log('PAGEERROR', e.message));
  page.on('console', (m) => { if (m.type() === 'error') console.log('CONSOLE', m.text().slice(0, 300)); });
  await page.context().addInitScript(([api]) => {
    window.localStorage.setItem('api_base', api);
    window.localStorage.setItem('auth.token', 'test-token');
    window.localStorage.setItem('cuc_pref_theme', 'system');
  }, [API] as const);
  await page.route(`${API}/**`, async (route) => {
    const req = route.request();
    const cors = { 'access-control-allow-origin': '*', 'access-control-allow-headers': '*', 'access-control-allow-methods': '*' };
    if (req.method() === 'OPTIONS') return route.fulfill({ status: 204, headers: cors });
    const url = new URL(req.url());
    const p = url.pathname.replace('/api/v1/', '');
    const json = (body: unknown) => route.fulfill({ status: 200, headers: cors, contentType: 'application/json', body: JSON.stringify(body) });
    if (p === 'me') return json({ user: { ...USER, permissions: [...USER.permissions, 'form_audiences.manage'] } });
    if (p === 'config') return json(CONFIG);
    if (p.startsWith('i18n/')) return json({ locale: p.slice(5), version: 'v-test-1', app: {}, term: {} });
    if (p === 'admin/settings') return json(SETTINGS);
    if (p === 'admin/translations') return json({ data: url.searchParams.get('namespace') === 'term' ? TERMS : url.searchParams.get('namespace') === 'form' ? FORM_LABELS : APP_OVERRIDES, meta: { locales: ['en', 'lg'] } });
    if (req.method() === 'GET') return json({ data: [], meta: { last_page: 1, total: 0 }, count: 0 });
    return json({});
  });
  await mockBuilder(page);
}

async function open(page: Page, scheme: 'light' | 'dark', width: number, height: number, route = '/admin/forms/youth_q') {
  await page.setViewportSize({ width, height });
  await page.emulateMedia({ colorScheme: scheme });
  await page.goto(route, { waitUntil: 'load' });
  try {
    await expect(page.getByText('Youth Ministries quarterly report').first()).toBeVisible({ timeout: 240_000 });
  } catch (e) {
    await page.screenshot({ path: path.join(OUT, `FAILED_open_${width}_${scheme}.png`) }).catch(() => undefined);
    throw e;
  }
  await page.waitForTimeout(600);
}

const shot = (page: Page, name: string, size: string, scheme: string) => page.screenshot({ path: path.join(OUT, `${name}_${size}_${scheme}.png`) });

test.describe('p5 builder', () => {
  test.skip(!ENABLED, 'set P5_SHOTS=1 to run the phase 5 builder checks');
  test.setTimeout(600_000);

  for (const scheme of SCHEMES) {
    test(`build, preview and settings at 1440 (${scheme})`, async ({ page }) => {
      await mockApi(page);
      await open(page, scheme, 1440, 1000);
      await shot(page, 'builder-build', '1440', scheme);
      // select a field: the property panel shows its properties
      await page.getByRole('button', { name: 'Youth members at end of quarter' }).first().click();
      await expect(page.getByText('Smallest value')).toBeVisible();
      await shot(page, 'builder-properties', '1440', scheme);
      await page.getByRole('radio', { name: 'Preview' }).click();
      await expect(page.getByText('Sample answers only', { exact: false })).toBeVisible();
      await page.waitForTimeout(1500);
      await shot(page, 'builder-preview', '1440', scheme);
      await page.getByRole('radio', { name: 'Settings' }).click();
      await expect(page.getByText('Sent to').first()).toBeVisible();
      await page.waitForTimeout(800);
      await page.screenshot({ path: path.join(OUT, `builder-settings_1440_${scheme}.png`), fullPage: true });
    });

    test(`read-only at 390 (${scheme})`, async ({ page }) => {
      await mockApi(page);
      await open(page, scheme, 390, 1400);
      await expect(page.getByText('Open on a computer to edit', { exact: false })).toBeVisible();
      await expect(page.getByRole('button', { name: 'Save draft' })).toHaveCount(0);
      await expect(page.getByRole('button', { name: 'Move up' })).toHaveCount(0);
      await shot(page, 'builder-build', '390', scheme);
      await page.getByRole('radio', { name: 'Preview' }).click();
      await page.waitForTimeout(1200);
      await shot(page, 'builder-preview', '390', scheme);
    });
  }

  test('click path adds, keyboard buttons move, drag moves (WCAG 2.5.7)', async ({ page }) => {
    await mockApi(page);
    await open(page, 'light', 1440, 1000);
    const fields = () => page.locator('[aria-label^="Drag "]').allTextContents().then(() => page.locator('[aria-label^="Drag "]').count());
    const before = await fields();
    // click-to-add from the palette after the selection
    await page.getByRole('button', { name: /^Short text/ }).first().click();
    expect(await fields()).toBe(before + 2); // once in the outline and once on the canvas
    // move up with the buttons (the new field is selected)
    const labelOrder = async () => (await page.locator('[aria-label^="Drag "]').evaluateAll((els) => els.map((e) => e.getAttribute('aria-label')))).filter(Boolean);
    const order1 = await labelOrder();
    await page.getByRole('button', { name: 'Move up' }).first().click();
    const order2 = await labelOrder();
    expect(order2).not.toEqual(order1);
    // drag the first canvas handle below the third item with the mouse
    const handles = page.locator('[aria-label^="Drag "]');
    const total = await handles.count();
    const first = handles.nth(Math.floor(total / 2) + 1); // a canvas field handle
    const target = handles.nth(Math.floor(total / 2) + 4);
    const a = await first.boundingBox();
    const b = await target.boundingBox();
    if (!a || !b) throw new Error('no handle boxes');
    const beforeDrag = await labelOrder();
    await page.mouse.move(a.x + a.width / 2, a.y + a.height / 2);
    await page.mouse.down();
    await page.mouse.move(a.x + a.width / 2, a.y + a.height / 2 + 20, { steps: 4 });
    await page.mouse.move(b.x + b.width / 2 + 80, b.y + b.height + 6, { steps: 12 });
    await page.screenshot({ path: path.join(OUT, 'builder-dragging_1440_light.png') });
    await page.mouse.up();
    await page.waitForTimeout(400);
    expect(await labelOrder()).not.toEqual(beforeDrag);
  });
});
