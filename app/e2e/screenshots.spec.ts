import { test, expect } from '@playwright/test';
import path from 'node:path';

import { ROLES, mockApi, role } from './p3-mocks';

/**
 * Phase 3 proof screenshots (L33) with a mocked API (route interception, no database needed): the shell of every
 * role, the Staff page, the avatar menu, every gallery section and every treasurer sample screen, at 1440, 768 and
 * 390 px, light and dark. Skipped in the default e2e run. This is the only screenshot spec for phase 3.
 *
 * How to run (from app/):
 *   1. EXPO_PUBLIC_GALLERY=1 npx expo export --platform web --clear      (the gallery needs this flag in a build)
 *   2. serve dist/ as a single-page app on a free port, for example `npx serve -s dist -l 8123`
 *   3. SHOTS=1 E2E_BASE_URL=http://127.0.0.1:8123 npx playwright test e2e/screenshots.spec.ts --project=desktop
 * Output: SHOTS_DIR (default <repo>/design/p3, which is gitignored). Files are <screen>-<width>-<scheme>.png.
 */
const ENABLED = !!process.env.SHOTS;
const OUT = process.env.SHOTS_DIR ?? path.resolve(__dirname, '../../design/p3');
const SIZES = [{ size: '1440', width: 1440, height: 1000 }, { size: '768', width: 768, height: 1000 }, { size: '390', width: 390, height: 844 }];
const TALL = { '1440': 2600, '768': 3200, '390': 5200 } as const;
const SCHEMES = ['light', 'dark'] as const;
const SECTIONS = ['theme', 'glass', 'buttons', 'inputs', 'pickers', 'choosers', 'controls', 'feedback', 'tables', 'cards', 'dialogs', 'states', 'shell'];
const VIEWS = ['home', 'sabbath', 'declaration', 'givers', 'history', 'executive'];

const settle = (page: import('@playwright/test').Page) => page.waitForTimeout(900);

test.describe('p3 proof screenshots', () => {
  test.skip(!ENABLED, 'set SHOTS=1');
  for (const scheme of SCHEMES) {
    for (const who of ROLES) {
      test(`shell ${who.key} ${scheme}`, async ({ page }) => {
        await page.emulateMedia({ colorScheme: scheme });
        await mockApi(page, who);
        for (const v of SIZES) {
          await page.setViewportSize({ width: v.width, height: v.height });
          await page.goto('/dashboard');
          await settle(page);
          await page.screenshot({ path: path.join(OUT, `shell-${who.key}-${v.size}-${scheme}.png`) });
        }
      });
    }

    test(`staff page and avatar menu ${scheme}`, async ({ page }) => {
      await page.emulateMedia({ colorScheme: scheme });
      await mockApi(page, role('officer'));
      for (const v of SIZES) {
        await page.setViewportSize({ width: v.width, height: v.height });
        await page.goto('/staff');
        await settle(page);
        await page.screenshot({ path: path.join(OUT, `staff-${v.size}-${scheme}.png`) });
        await page.getByRole('button', { name: 'Account menu', exact: true }).click();
        await expect(page.getByText('Sign out')).toBeVisible();
        await page.waitForTimeout(400);
        await page.screenshot({ path: path.join(OUT, `avatar-menu-${v.size}-${scheme}.png`) });
      }
    });

    test(`gallery sections ${scheme}`, async ({ page }) => {
      await page.emulateMedia({ colorScheme: scheme });
      await mockApi(page, role('itadmin'));
      for (const v of SIZES) {
        await page.setViewportSize({ width: v.width, height: v.height });
        await page.goto('/gallery');
        await page.getByTestId('gallery-theme').waitFor();
        await settle(page);
        await page.screenshot({ path: path.join(OUT, `gallery-${v.size}-${scheme}.png`) });
        for (const s of SECTIONS) {
          await page.getByTestId(`gallery-${s}`).screenshot({ path: path.join(OUT, `gallery-${s}-${v.size}-${scheme}.png`) });
        }
      }
    });

    test(`treasurer screens ${scheme}`, async ({ page }) => {
      await page.emulateMedia({ colorScheme: scheme });
      await mockApi(page, role('itadmin'));
      for (const v of SIZES) {
        // a tall window so the whole page, bottom blocks included, is in one image (an inner scroll view has no full-page shot)
        await page.setViewportSize({ width: v.width, height: TALL[v.size as keyof typeof TALL] });
        for (const view of VIEWS) {
          await page.goto(`/gallery/treasurer?view=${view}`);
          await page.getByTestId('sample-banner').waitFor();
          await settle(page);
          await page.screenshot({ path: path.join(OUT, `treasurer-${view}-${v.size}-${scheme}.png`) });
        }
      }
    });
  }
});
