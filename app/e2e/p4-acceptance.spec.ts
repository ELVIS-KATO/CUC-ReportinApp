import fs from 'node:fs';
import path from 'node:path';
import type { APIRequestContext, Page } from '@playwright/test';

import { expect, test } from './fixtures';

/**
 * Phase 4 acceptance images (L119) against a real API and database (never production). Skipped unless P4_ACCEPT=1.
 * For every listed sent report it saves, under ACCEPT_DIR/<form>/ (default <repo>/design/p4, gitignored):
 *   pdf.pdf and book.xlsx (GET /submissions/{id}/pdf and /xlsx), paper-1440-light.png and paper-390-light.png
 *   (the whole paper view, with the app chrome), sheet-1440-p<n>.png (each sheet as shown at 1440 px, for tools/side_by_side.py) and,
 *   for the reports marked dark, paper-1440-dark.png and paper-390-dark.png.
 * For every listed draft it saves fill screens: ACCEPT_DIR/fill/<form>-<width>-<scheme>[-<step>].png.
 *
 * How to run (from app/), with an API on E2E_API_BASE_URL and a web export of the app served as a single-page app:
 *   E2E_API_BASE_URL=http://127.0.0.1:8011/api/v1 npx expo export --platform web --clear --output-dir <dir>
 *   (serve <dir> with an SPA fallback on a free port, for example 8124)
 *   P4_ACCEPT=1 ACCEPT_LIST=<list.json> E2E_BASE_URL=http://127.0.0.1:8124 E2E_API_BASE_URL=http://127.0.0.1:8011/api/v1 \
 *     npx playwright test e2e/p4-acceptance.spec.ts --project=desktop
 * ACCEPT_LIST is a JSON file:
 *   { "viewer": {"identifier": "...", "password": "..."},
 *     "reports": [{"form": "land_q", "id": 12, "dark": false, "as": {"identifier": "...", "password": "..."}, "path": "/forms/12/preview", "open": "^Open the full preview"}],
 *     "fills": [{"form": "district_monthly", "id": 40, "identifier": "...", "password": "...", "steps": 2}] }
 * Passwords stay in that file (outside the repo); nothing here logs them or the tokens.
 */

type Login = { identifier: string; password: string };
type Report = { form: string; id: number; dark?: boolean; as?: Login; path?: string; open?: string };
type Fill = Login & { form: string; id: number; steps?: number };
type List = { viewer: Login; reports: Report[]; fills?: Fill[] };

const ENABLED = !!process.env.P4_ACCEPT;
const API = process.env.E2E_API_BASE_URL ?? 'http://127.0.0.1:8001/api/v1';
const OUT = process.env.ACCEPT_DIR ?? path.resolve(__dirname, '../../design/p4');
const LIST: List = ENABLED && process.env.ACCEPT_LIST ? JSON.parse(fs.readFileSync(process.env.ACCEPT_LIST, 'utf8')) : { viewer: { identifier: '', password: '' }, reports: [], fills: [] };
const MAX_HEIGHT = 30000;

async function signIn(request: APIRequestContext, who: Login): Promise<string> {
  const res = await request.post(`${API}/auth/login`, { data: { ...who, device_name: 'p4-acceptance' }, headers: { Accept: 'application/json' } });
  expect(res.status(), 'sign-in').toBe(200);
  return (await res.json()).token as string;
}

async function useToken(page: Page, token: string) {
  await page.addInitScript((t) => window.localStorage.setItem('auth.token', t), token);
}

async function save(request: APIRequestContext, token: string, url: string, file: string) {
  const res = await request.get(`${API}/${url}`, { headers: { Authorization: `Bearer ${token}` } });
  expect(res.status(), url).toBe(200);
  fs.mkdirSync(path.dirname(file), { recursive: true });
  fs.writeFileSync(file, await res.body());
}

/** Grows the viewport until the whole paper (or the whole fill screen) is on screen, then shoots it. */
async function shootTall(page: Page, width: number, file: string, selector: string) {
  await page.setViewportSize({ width, height: 1000 });
  await page.waitForTimeout(600);
  const bottom = await page.evaluate((sel) => {
    const el = document.querySelector(sel);
    const r = el?.getBoundingClientRect();
    const scrollers = Array.from(document.querySelectorAll('*')).filter((n) => n.scrollHeight > n.clientHeight + 4 && getComputedStyle(n).overflowY !== 'visible');
    const extra = scrollers.reduce((m, n) => Math.max(m, n.scrollHeight - n.clientHeight), 0);
    // The paper viewport is at most 80vh tall and scrolls inside: the window must be tall enough for all sheets.
    const sheets = r ? r.top + window.scrollY + 150 + r.height / 0.8 : 0;
    return Math.max(r ? r.bottom + window.scrollY : 0, document.documentElement.scrollHeight, 1000 + extra, sheets);
  }, selector);
  await page.setViewportSize({ width, height: Math.min(Math.ceil(bottom) + 120, MAX_HEIGHT) });
  await page.waitForTimeout(900);
  await page.screenshot({ path: file });
}

test.describe('p4 acceptance images', () => {
  test.skip(!ENABLED, 'set P4_ACCEPT=1 and ACCEPT_LIST');

  for (const r of LIST.reports) {
    test(`paper ${r.form} #${r.id}`, async ({ page, request }) => {
      const token = await signIn(request, r.as ?? LIST.viewer);
      const dir = path.join(OUT, r.form);
      await save(request, token, `submissions/${r.id}/pdf`, path.join(dir, 'pdf.pdf'));
      await save(request, token, `submissions/${r.id}/xlsx`, path.join(dir, 'book.xlsx'));
      await useToken(page, token);
      for (const scheme of r.dark ? (['light', 'dark'] as const) : (['light'] as const)) {
        await page.emulateMedia({ colorScheme: scheme });
        for (const width of [1440, 390]) {
          await page.setViewportSize({ width, height: 1000 });
          await page.goto(r.path ?? `/reports/${r.id}`);
          // A draft's paper is behind "Open the full preview" on /forms/{id}/preview: `open` names that button.
          if (r.open) await page.getByRole('button', { name: new RegExp(r.open) }).click({ timeout: 60_000 });
          const sheet = page.locator('[data-paper-page]').first();
          await expect(sheet).toBeVisible({ timeout: 60_000 });
          expect(await page.locator('[data-paper-pages]').getByText(/\blate\b/i).count(), 'D53: no late mark on the paper').toBe(0);
          await shootTall(page, width, path.join(dir, `paper-${width}-${scheme}.png`), '[data-paper-pages]');
          if (width === 1440 && scheme === 'light') {
            // Each sheet on its own (sheet-1440-p<n>.png) as a 1440 px screen shows it (Fit: 100% for portrait, a
            // landscape sheet is scaled a little to the width), for tools/side_by_side.py.
            await page.setViewportSize({ width, height: 1700 });
            const all = page.locator('[data-paper-page]');
            for (let i = 0; i < (await all.count()); i++) {
              await all.nth(i).scrollIntoViewIfNeeded();
              await page.waitForTimeout(150);
              await all.nth(i).screenshot({ path: path.join(dir, `sheet-1440-p${i + 1}.png`) });
            }
          }
        }
      }
    });
  }

  for (const f of LIST.fills ?? []) {
    test(`fill ${f.form} #${f.id}`, async ({ page, request }) => {
      const token = await signIn(request, f);
      await useToken(page, token);
      const dir = path.join(OUT, 'fill');
      fs.mkdirSync(dir, { recursive: true });
      for (const scheme of ['light', 'dark'] as const) {
        await page.emulateMedia({ colorScheme: scheme });
        for (const width of [1440, 390]) {
          await page.setViewportSize({ width, height: width === 390 ? 844 : 1000 });
          await page.goto(`/forms/${f.id}`);
          await expect(page.getByRole('button', { name: /^Next|^Send|^Submit|^Preview/ }).first()).toBeVisible({ timeout: 60_000 });
          await page.waitForTimeout(1200);
          // The phone shows one section at a time with Back / Next fixed at the bottom (L115): shoot the screen as a
          // phone sees it, then step on. Wide screens show the whole form: shoot it at full height.
          if (width === 390) {
            await page.screenshot({ path: path.join(dir, `${f.form}-${width}-${scheme}.png`) });
            for (let step = 1; step <= (f.steps ?? 0); step++) {
              await page.getByRole('button', { name: /^Next/ }).last().click();
              await page.waitForTimeout(900);
              await page.screenshot({ path: path.join(dir, `${f.form}-${width}-${scheme}-${step + 1}.png`) });
            }
          } else {
            await page.screenshot({ path: path.join(dir, `${f.form}-${width}-${scheme}.png`) });
            await shootTall(page, width, path.join(dir, `${f.form}-${width}-${scheme}-full.png`), 'main');
          }
        }
      }
    });
  }
});
