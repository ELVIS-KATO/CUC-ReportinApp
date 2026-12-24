import { test, type Page } from '@playwright/test';
import path from 'node:path';

import { CONFIG, USER } from './p2-mocks';

/**
 * Phase 3 proof screenshots (L33) with a mocked API (route interception, no database needed): the shell of every
 * role, the Staff page, the component gallery and the treasurer sample screens, at 1440, 768 and 390 px, light and
 * dark. Skipped in the default e2e run.
 *
 * How to run (from app/):
 *   1. EXPO_PUBLIC_GALLERY=1 npx expo export --platform web --clear      (the gallery needs this flag in a build)
 *   2. serve dist/ as a single-page app on a free port, for example `npx serve -s dist -l 8123`
 *   3. SHOTS=1 E2E_BASE_URL=http://127.0.0.1:8123 npx playwright test e2e/screenshots.spec.ts --project=desktop
 * Output: SHOTS_DIR (default <repo>/design/p3, which is gitignored). Files are <screen>-<width>-<scheme>.png.
 */
const ENABLED = !!process.env.SHOTS;
const OUT = process.env.SHOTS_DIR ?? path.resolve(__dirname, '../../design/p3');
const API = 'http://api.test/api/v1';
const SIZES = [{ size: '1440', width: 1440, height: 1000 }, { size: '768', width: 768, height: 1000 }, { size: '390', width: 390, height: 844 }];
const SCHEMES = ['light', 'dark'] as const;

const OFFICER_PERMS = ['reports.view.all', 'reports.export', 'reports.return', 'reports.mark_received', 'reports.waive', 'giving.view', 'staff.view', 'structure.rename', 'forms.request', 'announcements.send', 'reminders.send', 'targets.manage', 'interventions.decide'];
const PASTOR_PERMS = ['reports.fill.district', 'reports.fill.church', 'reports.view.district', 'reports.export', 'reports.edit_submitted', 'reports.request_edit', 'reports.return', 'reports.sign_off', 'giving.view', 'treasurers.approve', 'structure.rename'];
const IT_PERMS = ['staff.view', 'structure.rename', 'structure.manage', 'users.manage', 'users.approve', 'postings.manage', 'departments.manage', 'forms.design', 'form_audiences.manage', 'announcements.send', 'reminders.send', 'delegations.manage', 'audit.view', 'edit_requests.decide', 'interventions.request', 'settings.manage', 'reporting_policies.manage', 'currencies.manage', 'backups.manage', 'data.purge'];

type Role = { key: string; name: string; roles: string[]; permissions: string[] };
const ROLES: Role[] = [
  { key: 'pastor', name: 'Paul Pastor', roles: ['district_pastor'], permissions: PASTOR_PERMS },
  { key: 'associate', name: 'Amy Associate', roles: ['associate_pastor'], permissions: PASTOR_PERMS },
  { key: 'director', name: 'Dan Director', roles: ['departmental_director'], permissions: ['reports.view.seen_by', 'reports.export', 'reports.return', 'reports.mark_received', 'reports.waive', 'forms.request', 'announcements.send', 'interventions.decide'] },
  { key: 'officer', name: 'Olive Officer', roles: ['executive_treasurer'], permissions: OFFICER_PERMS },
  { key: 'itadmin', name: 'Ivy Admin', roles: ['it_admin'], permissions: IT_PERMS },
  { key: 'owner', name: 'Sam Owner', roles: ['system_owner'], permissions: ['it_admins.manage', 'interventions.request', 'audit.view', 'conferences.manage', 'demo.manage', 'system.portal'] },
];

const STAFF = [
  { id: 1, name: 'Olive Officer', roles: ['executive_treasurer'], postings: [{ post_type: 'office', position: 'executive_treasurer', target: null }], phone: '+256 700 111222', email: 'olive@example.test' },
  { id: 2, name: 'Paul Pastor', roles: ['district_pastor'], postings: [{ post_type: 'district', position: 'district_pastor', target: 'Placeholder District' }], phone: '+256 700 333444', email: 'paul@example.test' },
  { id: 3, name: 'Dan Director', roles: ['departmental_director'], postings: [{ post_type: 'department', position: 'director', target: 'Placeholder Department' }], phone: null, email: 'dan@example.test' },
];

async function mockApi(page: Page, role: Role) {
  page.on('pageerror', (e) => console.log('PAGEERROR', role.key, e.message));
  page.on('console', (m) => { if (m.type() === 'error' && !/api\.test|Failed to load resource/.test(m.text())) console.log('CONSOLE', role.key, m.text().slice(0, 300)); });
  await page.context().addInitScript((api) => {
    window.localStorage.setItem('api_base', api);
    window.localStorage.setItem('auth.token', 'test-token');
    window.localStorage.setItem('cuc_pref_theme', 'system');
  }, API);
  const user = { ...USER, name: role.name, email: `${role.key}@example.test`, roles: role.roles, permissions: role.permissions };
  await page.route(`${API}/**`, async (route) => {
    const req = route.request();
    const cors = { 'access-control-allow-origin': '*', 'access-control-allow-headers': '*', 'access-control-allow-methods': '*' };
    if (req.method() === 'OPTIONS') return route.fulfill({ status: 204, headers: cors });
    const p = new URL(req.url()).pathname.replace('/api/v1/', '');
    const json = (body: unknown) => route.fulfill({ status: 200, headers: cors, contentType: 'application/json', body: JSON.stringify(body) });
    if (p === 'me') return json({ user });
    if (p === 'config') return json(CONFIG);
    if (p === 'staff') return json({ data: STAFF });
    if (p.startsWith('i18n/')) return json({ locale: p.slice(5), version: 'v-test-1', app: {}, term: {} });
    return json({ data: [], unread: 0 });
  });
}

const settle = (page: Page) => page.waitForTimeout(900);

test.describe('p3 proof screenshots', () => {
  test.skip(!ENABLED, 'set SHOTS=1');
  for (const scheme of SCHEMES) {
    for (const role of ROLES) {
      test(`shell ${role.key} ${scheme}`, async ({ page }) => {
        await page.emulateMedia({ colorScheme: scheme });
        await mockApi(page, role);
        for (const v of SIZES) {
          await page.setViewportSize({ width: v.width, height: v.height });
          await page.goto('/dashboard');
          await settle(page);
          await page.screenshot({ path: path.join(OUT, `shell-${role.key}-${v.size}-${scheme}.png`) });
        }
      });
    }

    test(`staff page and avatar menu ${scheme}`, async ({ page }) => {
      await page.emulateMedia({ colorScheme: scheme });
      await mockApi(page, ROLES[3]);
      for (const v of SIZES) {
        await page.setViewportSize({ width: v.width, height: v.height });
        await page.goto('/staff');
        await settle(page);
        await page.screenshot({ path: path.join(OUT, `staff-${v.size}-${scheme}.png`) });
        await page.getByRole('button', { name: /profile|account|menu/i }).first().click().catch(() => undefined);
        await page.waitForTimeout(400);
        await page.screenshot({ path: path.join(OUT, `avatar-menu-${v.size}-${scheme}.png`) });
      }
    });

    test(`gallery and treasurer ${scheme}`, async ({ page }) => {
      await page.emulateMedia({ colorScheme: scheme });
      await mockApi(page, ROLES[4]);
      for (const v of SIZES) {
        await page.setViewportSize({ width: v.width, height: v.height });
        await page.goto('/gallery');
        await page.getByTestId('gallery-theme').waitFor();
        await settle(page);
        await page.screenshot({ path: path.join(OUT, `gallery-${v.size}-${scheme}.png`), fullPage: true });
        for (const view of ['home', 'sabbath', 'declaration', 'givers', 'history', 'executive']) {
          await page.goto(`/gallery/treasurer?view=${view}`);
          await page.getByTestId('sample-banner').waitFor();
          await settle(page);
          await page.screenshot({ path: path.join(OUT, `treasurer-${view}-${v.size}-${scheme}.png`) });
        }
      }
    });
  }
});
