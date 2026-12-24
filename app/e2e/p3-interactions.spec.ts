import { test, expect } from '@playwright/test';

import { mockApi, role } from './p3-mocks';

/**
 * Keyboard and pointer behaviour of the phase 3 kit on the gallery (mocked API, desktop width): the combobox opens
 * on click and closes on Tab, the date picker moves focus into the calendar and back, and the avatar menu does the
 * same. Needs a build made with EXPO_PUBLIC_GALLERY=1 (see screenshots.spec.ts); skipped otherwise.
 *   P3_UI=1 E2E_BASE_URL=http://127.0.0.1:8123 npx playwright test e2e/p3-interactions.spec.ts --project=desktop
 */
test.describe('p3 kit interactions', () => {
  test.skip(!process.env.P3_UI, 'set P3_UI=1');
  test.use({ viewport: { width: 1440, height: 1000 } });

  test('combobox: click opens the list, arrows and Enter pick, Tab closes', async ({ page }) => {
    await mockApi(page, role('itadmin'));
    await page.goto('/gallery?section=choosers');
    const single = page.getByRole('combobox', { name: 'Sample name' }).first();
    await single.waitFor();
    await single.click();
    await expect(page.getByRole('listbox')).toBeVisible();
    await expect(single).toHaveAttribute('aria-expanded', 'true');
    await page.keyboard.press('ArrowDown');
    await page.keyboard.press('Enter');
    await expect(page.getByRole('listbox')).toBeHidden();
    await expect(single).toHaveAttribute('placeholder', 'Gamma Sample'); // ArrowDown moved from the selected Beta
    await single.click();
    await expect(page.getByRole('listbox')).toBeVisible();
    await page.keyboard.press('Tab');
    await expect(page.getByRole('listbox')).toBeHidden();
  });

  test('date picker: Enter on the calendar button focuses a day, arrows move it, Escape returns focus', async ({ page }) => {
    await mockApi(page, role('itadmin'));
    await page.goto('/gallery?section=pickers');
    const button = page.getByRole('button', { name: 'Open calendar' }).first();
    await button.waitFor();
    await button.focus();
    await page.keyboard.press('Enter');
    const dialog = page.getByRole('dialog');
    await expect(dialog).toBeVisible();
    const focused = () => page.evaluate(() => document.activeElement?.getAttribute('aria-label') ?? '');
    await expect.poll(focused).toMatch(/2026/);
    const before = await focused();
    await page.keyboard.press('ArrowRight');
    await expect.poll(focused).not.toBe(before);
    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
    await expect(button).toBeFocused();
  });

  test('avatar menu: Enter opens it with focus inside, Escape closes and returns focus', async ({ page }) => {
    await mockApi(page, role('itadmin'));
    await page.goto('/dashboard');
    const avatar = page.getByRole('button', { name: 'Account menu', exact: true });
    await avatar.waitFor();
    await avatar.focus();
    await page.keyboard.press('Enter');
    await expect(page.getByRole('dialog')).toBeVisible();
    await expect.poll(() => page.evaluate(() => !!document.activeElement?.closest('[role="dialog"]'))).toBe(true);
    await page.keyboard.press('Escape');
    await expect(page.getByRole('dialog')).toBeHidden();
    await expect(avatar).toBeFocused();
  });
});
