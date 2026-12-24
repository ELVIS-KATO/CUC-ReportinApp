import { test, expect } from '@playwright/test';
import path from 'node:path';

import { mockApi, role } from './p3-mocks';
import { mockPaper } from './p4-mocks';

/**
 * Phase 4 paper view (L110, mocked API: route interception, no database). Run on demand:
 *   npx expo export --platform web --clear && npx serve -s dist -l 8123
 *   P4_PAPER=1 E2E_BASE_URL=http://127.0.0.1:8123 npx playwright test e2e/p4-paper.spec.ts --project=desktop
 * With SHOTS=1 it also writes screenshots to SHOTS_DIR (default <repo>/design/p4/paper, gitignored), 1440 and 390 px, light and dark.
 */
test.describe('p4 paper view', () => {
  test.skip(!process.env.P4_PAPER, 'set P4_PAPER=1');
  const OUT = process.env.SHOTS_DIR ?? path.resolve(__dirname, '../../design/p4/paper');
  const TOKEN = 'q8Zt3kLm0aB7xYc2Vd9eWf4gHi5jKl6M';

  test('a sent report opens as the paper by default, over two pages, with one tap to the details', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 1000 });
    await mockApi(page, role('officer'));
    await mockPaper(page);
    await page.goto('/reports/812');
    const sheets = page.locator('[data-paper-page]');
    await expect(sheets.first()).toBeVisible();
    expect(await sheets.count()).toBeGreaterThanOrEqual(2);
    const box = await sheets.first().boundingBox();
    expect(Math.round(box!.width)).toBe(794); // A4 at 96 dpi, 100% on a wide screen
    expect(Math.round(box!.height)).toBe(1123);
    await expect(page.getByText("MONTHLY DISTRICT LEADER'S REPORT").first()).toBeVisible();
    await expect(page.getByText('Reporting Indicator').nth(1)).toBeVisible(); // the header repeats on the second page
    await expect(page.getByText(/reference CUC\/DM\/2026\/00042, version 2/).first()).toBeVisible();
    expect(await page.getByText(/\blate\b/i).count()).toBe(0); // D53
    await page.getByRole('radio', { name: 'Details' }).click();
    await expect(page.locator('[data-paper-page]')).toHaveCount(0);
    await page.getByRole('radio', { name: 'Paper' }).click();
    await expect(page.locator('[data-paper-page]').first()).toBeVisible();
  });

  test('zoom buttons: fit, 100%, plus and minus change the scale', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await mockApi(page, role('officer'));
    await mockPaper(page);
    await page.goto('/reports/812');
    const sheet = page.locator('[data-paper-page]').first();
    await expect(sheet).toBeVisible();
    const fitWidth = (await sheet.boundingBox())!.width;
    expect(fitWidth).toBeLessThan(390); // scaled to fit the phone
    await page.getByRole('button', { name: 'Zoom in' }).click();
    const bigger = (await sheet.boundingBox())!.width;
    expect(bigger).toBeGreaterThan(fitWidth);
    await page.getByRole('button', { name: '100%', exact: true }).click();
    expect(Math.round((await sheet.boundingBox())!.width)).toBe(794);
    await page.getByRole('button', { name: 'Fit' }).click();
    expect(Math.abs((await sheet.boundingBox())!.width - fitWidth)).toBeLessThan(1);
  });

  test('landscape forms on a phone held upright show the rotate hint', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await mockApi(page, role('officer'));
    await mockPaper(page, { orientation: 'landscape' });
    await page.goto('/reports/812');
    await expect(page.getByText(/Turn your phone sideways/)).toBeVisible();
    const box = await page.locator('[data-paper-page]').first().boundingBox();
    expect(Math.round(box!.width / box!.height * 100)).toBe(141); // 1123 : 794
  });

  test('print: only the paper prints, one sheet per printed page, A4 in the form orientation', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 1000 });
    await mockApi(page, role('officer'));
    await mockPaper(page);
    await page.goto('/reports/812');
    await expect(page.locator('[data-paper-page]').first()).toBeVisible();
    await page.evaluate(() => window.dispatchEvent(new Event('beforeprint')));
    await expect(page.locator('[data-paper-portal] [data-paper-page]').first()).toBeAttached();
    await page.emulateMedia({ media: 'print' });
    await expect(page.locator('#root')).toBeHidden();
    const sheets = page.locator('[data-paper-portal] [data-paper-page]');
    expect(await sheets.count()).toBeGreaterThanOrEqual(2);
    const box = await sheets.first().boundingBox();
    expect(Math.round(box!.width)).toBe(794);
    expect(Math.round(box!.height)).toBe(1123);
    const pageRule = await page.evaluate(() => [...document.querySelectorAll('style')].map((s) => s.textContent).join('').match(/@page\s*\{[^}]*\}/)?.[0]);
    expect(pageRule).toContain('A4 portrait');
    await page.evaluate(() => window.dispatchEvent(new Event('afterprint')));
    await page.emulateMedia({ media: 'screen' });
    await expect(page.locator('[data-paper-portal]')).toHaveCount(0);
  });

  test('verify page: verified copy, version notice when a newer version exists, paper below', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 1000 });
    await mockApi(page, role('officer'));
    await mockPaper(page, { notLatest: true });
    await page.goto(`/v/${TOKEN}`);
    await expect(page.getByText('Verified copy')).toBeVisible();
    await expect(page.getByText('CUC/DM/2026/00042').first()).toBeVisible();
    await expect(page.getByText('This print is version 1; the latest is version 2.')).toBeVisible();
    await expect(page.locator('[data-paper-page]').first()).toBeVisible();
  });

  test('verify page: not available to you, with no details', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 1000 });
    await mockApi(page, role('treasurer'));
    await mockPaper(page, { notAvailable: true });
    await page.goto(`/v/${TOKEN}`);
    await expect(page.getByText('This report is not available to you.')).toBeVisible();
    await expect(page.locator('[data-paper-page]')).toHaveCount(0);
    await page.goto('/v/not-a-real-code');
    await expect(page.getByText('This report is not available to you.')).toBeVisible();
  });

  test('screenshots', async ({ page }) => {
    test.skip(!process.env.SHOTS, 'set SHOTS=1');
    for (const scheme of ['light', 'dark'] as const) {
      await page.emulateMedia({ colorScheme: scheme });
      await mockApi(page, role('officer'));
      await mockPaper(page, { notLatest: true });
      for (const v of [{ n: '1440', w: 1440, h: 1000 }, { n: '390', w: 390, h: 844 }]) {
        await page.setViewportSize({ width: v.w, height: v.h });
        await page.goto('/reports/812');
        await page.locator('[data-paper-page]').first().waitFor();
        await page.waitForTimeout(600);
        await page.screenshot({ path: path.join(OUT, `report-paper-${v.n}-${scheme}.png`) });
        await page.goto(`/v/${TOKEN}`);
        await page.locator('[data-paper-page]').first().waitFor();
        await page.waitForTimeout(600);
        await page.screenshot({ path: path.join(OUT, `verify-${v.n}-${scheme}.png`) });
      }
    }
  });
});
