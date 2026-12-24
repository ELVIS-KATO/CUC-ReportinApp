import fs from 'node:fs';
import path from 'node:path';
import type { APIRequestContext, Page } from '@playwright/test';

import { expect, test } from './fixtures';

/**
 * Phase 4 acceptance images, second part (L119): the report "Details" view at 1440 and 390 px in light and dark, and the
 * paper viewer zoomed in at 390 px. Skipped unless P4_ACCEPT=1 and ACCEPT_LIST (same JSON file as p4-acceptance.spec.ts) are set.
 * Every report in the list's "reports" with "details": true gets details-<width>-<scheme>.png; with "zoom": true also
 * paper-390-zoomed.png (two taps on the zoom-in button, then the viewport as a phone shows it).
 * Output: ACCEPT_DIR/<form>/ (default <repo>/design/p4, gitignored).
 */

type Login = { identifier: string; password: string };
type Report = { form: string; id: number; details?: boolean; zoom?: boolean; as?: Login };
type List = { viewer: Login; reports: Report[] };

const ENABLED = !!process.env.P4_ACCEPT;
const API = process.env.E2E_API_BASE_URL ?? 'http://127.0.0.1:8001/api/v1';
const OUT = process.env.ACCEPT_DIR ?? path.resolve(__dirname, '../../design/p4');
const LIST: List = ENABLED && process.env.ACCEPT_LIST ? JSON.parse(fs.readFileSync(process.env.ACCEPT_LIST, 'utf8')) : { viewer: { identifier: '', password: '' }, reports: [] };

async function signIn(request: APIRequestContext, who: Login): Promise<string> {
  const res = await request.post(`${API}/auth/login`, { data: { ...who, device_name: 'p4-acceptance' }, headers: { Accept: 'application/json' } });
  expect(res.status(), 'sign-in').toBe(200);
  return (await res.json()).token as string;
}

async function tallShot(page: Page, width: number, file: string) {
  await page.setViewportSize({ width, height: 1000 });
  await page.waitForTimeout(600);
  const h = await page.evaluate(() => {
    const scrollers = Array.from(document.querySelectorAll('*')).filter((n) => n.scrollHeight > n.clientHeight + 4 && getComputedStyle(n).overflowY !== 'visible');
    const extra = scrollers.reduce((m, n) => Math.max(m, n.scrollHeight - n.clientHeight), 0);
    return Math.max(document.documentElement.scrollHeight, 1000 + extra);
  });
  await page.setViewportSize({ width, height: Math.min(Math.ceil(h) + 80, 20000) });
  await page.waitForTimeout(800);
  await page.screenshot({ path: file });
}

test.describe('p4 acceptance images, part 2', () => {
  test.skip(!ENABLED, 'set P4_ACCEPT=1 and ACCEPT_LIST');

  for (const r of LIST.reports.filter((x) => x.details || x.zoom)) {
    test(`details and zoom ${r.form} #${r.id}`, async ({ page, request }) => {
      const token = await signIn(request, r.as ?? LIST.viewer);
      await page.addInitScript((t) => window.localStorage.setItem('auth.token', t), token);
      const dir = path.join(OUT, r.form);
      fs.mkdirSync(dir, { recursive: true });
      if (r.details) {
        for (const scheme of ['light', 'dark'] as const) {
          await page.emulateMedia({ colorScheme: scheme });
          for (const width of [1440, 390]) {
            await page.setViewportSize({ width, height: 1000 });
            await page.goto(`/reports/${r.id}`);
            await expect(page.locator('[data-paper-page]').first()).toBeVisible({ timeout: 60_000 });
            await page.getByText('Details', { exact: true }).first().click();
            await expect(page.locator('[data-paper-page]')).toHaveCount(0, { timeout: 15_000 });
            await tallShot(page, width, path.join(dir, `details-${width}-${scheme}.png`));
          }
        }
      }
      if (r.zoom) {
        await page.emulateMedia({ colorScheme: 'light' });
        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto(`/reports/${r.id}`);
        await expect(page.locator('[data-paper-page]').first()).toBeVisible({ timeout: 60_000 });
        await page.locator('[data-paper-pages]').first().scrollIntoViewIfNeeded();
        await page.getByRole('button', { name: 'Zoom in' }).click();
        await page.getByRole('button', { name: 'Zoom in' }).click();
        await page.waitForTimeout(800);
        await page.screenshot({ path: path.join(dir, 'paper-390-zoomed.png') });
      }
    });
  }
});
