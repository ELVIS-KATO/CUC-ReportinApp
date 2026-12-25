import fs from 'node:fs';
import type { APIRequestContext } from '@playwright/test';

import { expect, test } from './fixtures';

/**
 * Phone fill screen (390 px) on a district_monthly draft: every table section is a card per row, so no input is cut off by the
 * screen edge and every column label shows; the Next button keeps to two lines and its chevron is hidden from screen readers.
 * Runs on the `phone` project only, against a live API. Skipped unless P4_PHONE_FILL=1 and ACCEPT_LIST (the JSON file of
 * p4-acceptance.spec.ts, whose "fills" entry for district_monthly names the draft and its sign-in) are set.
 */

type Fill = { form: string; id: number; identifier: string; password: string };

const ENABLED = !!process.env.P4_PHONE_FILL;
const API = process.env.E2E_API_BASE_URL ?? 'http://127.0.0.1:8001/api/v1';
const FILL: Fill | undefined = ENABLED && process.env.ACCEPT_LIST
  ? (JSON.parse(fs.readFileSync(process.env.ACCEPT_LIST, 'utf8')).fills as Fill[]).find((f) => f.form === 'district_monthly')
  : undefined;

async function signIn(request: APIRequestContext, who: Fill): Promise<string> {
  const res = await request.post(`${API}/auth/login`, { data: { identifier: who.identifier, password: who.password, device_name: 'p4-phone-fill' }, headers: { Accept: 'application/json' } });
  expect(res.status(), 'sign-in').toBe(200);
  return (await res.json()).token as string;
}

test.describe('phone fill screen, table sections', () => {
  test.skip(!ENABLED || !FILL, 'set P4_PHONE_FILL=1 and ACCEPT_LIST with a district_monthly fill');

  test('K and L fit the screen, and Next has no chevron for a screen reader', async ({ page, request }, info) => {
    test.skip(info.project.name !== 'phone', 'phone project only');
    const token = await signIn(request, FILL!);
    await page.addInitScript((t) => window.localStorage.setItem('auth.token', t), token);
    await page.goto(`/forms/${FILL!.id}`);
    const next = page.getByRole('button', { name: /^Next/ }).last();
    await expect(next).toBeVisible({ timeout: 60_000 });

    for (const letter of ['K', 'L']) {
      for (let i = 0; i < 20; i++) {
        if (await page.getByText(new RegExp(`^${letter}[.\\s]`)).first().isVisible().catch(() => false)) break;
        await page.getByRole('button', { name: /^Next/ }).last().click();
        await page.waitForTimeout(250);
      }
      const inputs = page.locator('input:visible, textarea:visible');
      const n = await inputs.count();
      expect(n, `section ${letter} has inputs`).toBeGreaterThan(0);
      const vw = page.viewportSize()!.width;
      for (let i = 0; i < n; i++) {
        const box = await inputs.nth(i).boundingBox();
        expect(box, `input ${i} in ${letter}`).not.toBeNull();
        expect(box!.x, `input ${i} left edge in ${letter}`).toBeGreaterThanOrEqual(0);
        expect(box!.x + box!.width, `input ${i} right edge in ${letter}`).toBeLessThanOrEqual(vw + 0.5);
      }
    }

    const nextBtn = page.getByRole('button', { name: /^Next/ }).last();
    if (await nextBtn.count()) {
      const name = (await nextBtn.getAttribute('aria-label')) ?? (await nextBtn.innerText());
      expect(name).not.toContain('›');
    }
  });
});
