import { expect, test, type Page } from '@playwright/test';
import path from 'node:path';

import { CONFIG, USER } from './p2-mocks';
import { API, DETAIL, UNITS } from './p5-mocks';
import {
  AUDIT, DETAIL_IN_REVIEW, HOME_CARDS, IMPACT, REQUEST_DECLINED, REQUEST_NEW, REQUEST_OPEN, REVIEW, REVIEWS, SUMMARIES,
} from './p5-owner-mocks';

/**
 * Phase 5 screens F5 to F10 with a mocked API (no backend): the IT admin's list, tabs and publish dialog, the owner's
 * requests and review, the audit detail. Skipped in the default e2e run.
 *   P5_SHOTS=1 E2E_BASE_URL=http://127.0.0.1:8099 npx playwright test e2e/p5-owner-shots.spec.ts --project=desktop
 * Serve an `expo export --platform web` build at E2E_BASE_URL. Output: P5_SHOTS_DIR (default design/p5).
 */
const ENABLED = !!process.env.P5_SHOTS;
const OUT = process.env.P5_SHOTS_DIR ?? path.resolve(__dirname, '../../design/p5');
const SCHEMES = ['light', 'dark'] as const;
const SIZES = [{ w: 1440, h: 1000 }, { w: 390, h: 1500 }] as const;

const ADMIN = { ...USER, permissions: [...USER.permissions, 'form_audiences.manage'] };
const DIRECTOR = {
  ...USER, id: 5, name: 'Dir. Mukasa', roles: ['departmental_director'],
  permissions: ['forms.request', 'reports.view.seen_by', 'reports.export', 'announcements.send'],
  all_postings: [{ post_type: 'unit', position: 'director', unit: { id: 1, key: 'youth_ministries', name: 'Youth Ministries', kind: 'department' } }],
};

type Who = 'admin' | 'director';
type Builder = 'draft' | 'review';

async function mockApi(page: Page, who: Who, builder: Builder = 'draft') {
  page.on('pageerror', (e) => console.log('PAGEERROR', e.message));
  await page.context().addInitScript(([api]) => {
    window.localStorage.setItem('api_base', api);
    window.localStorage.setItem('auth.token', 'test-token');
    window.localStorage.setItem('cuc_pref_theme', 'system');
  }, [API] as const);
  const detail = builder === 'review' ? DETAIL_IN_REVIEW : { ...DETAIL, home_stats: DETAIL_IN_REVIEW.home_stats, versions: DETAIL_IN_REVIEW.versions, approvals: DETAIL_IN_REVIEW.approvals };
  await page.route(`${API}/**`, async (route) => {
    const req = route.request();
    const cors = { 'access-control-allow-origin': '*', 'access-control-allow-headers': '*', 'access-control-allow-methods': '*' };
    if (req.method() === 'OPTIONS') return route.fulfill({ status: 204, headers: cors });
    const p = new URL(req.url()).pathname.replace('/api/v1/', '');
    const json = (body: unknown) => route.fulfill({ status: 200, headers: cors, contentType: 'application/json', body: JSON.stringify(body) });
    if (p === 'me') return json({ user: who === 'admin' ? ADMIN : DIRECTOR });
    if (p === 'config') return json(CONFIG);
    if (p.startsWith('i18n/')) return json({ locale: p.slice(5), version: 'v-test-1', app: {}, term: {} });
    if (p === 'design/forms') return json({ data: SUMMARIES });
    if (p === 'design/templates') return json({ data: [] });
    if (p === 'design/requests') return json({ data: [{ ...REQUEST_OPEN, status: 'open', kind: 'new', form: null, title: 'Health clinic monthly return', details: 'Paper form attached.', files: REQUEST_NEW.files.slice(0, 1), unit: { key: 'health_ministries', name: 'Health Ministries', kind: 'department' } }, { ...REQUEST_OPEN, id: 10, kind: 'settings', title: 'Let the Treasurer see the figures' }] });
    if (p === 'design/forms/youth_q') return json(detail);
    if (p === 'design/forms/youth_q/impact') return json(IMPACT);
    if (p === 'design/forms/youth_q/home-preview') return json({ cards: HOME_CARDS });
    if (p === 'design/forms/youth_q/paper-preview') return json({ paper: null });
    if (p === 'admin/departments') return json({ data: UNITS });
    if (p === 'admin/forms/youth_q/audiences') return json({ ...DETAIL.audiences, staged: null });
    if (p === 'admin/audit-logs') return json({ data: AUDIT, meta: { last_page: 1 } });
    if (p === 'form-requests') return json({ data: [REQUEST_NEW, REQUEST_OPEN, REQUEST_DECLINED] });
    if (p === 'form-reviews') return json({ data: REVIEWS });
    if (p === 'form-reviews/21') return json(REVIEW);
    if (p === 'forms') return json({ data: [{ key: 'youth_q', name: 'Youth Ministries quarterly report', cycle: 'quarterly', subject_level: 'district', department: 'Youth Ministries', owned: true }] });
    if (req.method() === 'GET') return json({ data: [], meta: { last_page: 1, total: 0 }, count: 0 });
    return json({});
  });
}

async function open(page: Page, scheme: 'light' | 'dark', w: number, h: number, route: string, ready: string | RegExp) {
  await page.setViewportSize({ width: w, height: h });
  await page.emulateMedia({ colorScheme: scheme });
  await page.goto(route, { waitUntil: 'load' });
  try {
    await expect(page.getByText(ready).first()).toBeVisible({ timeout: 240_000 });
  } catch (e) {
    await page.screenshot({ path: path.join(OUT, `FAILED_${route.replace(/\W+/g, '_')}_${w}_${scheme}.png`) }).catch(() => undefined);
    throw e;
  }
  await page.waitForTimeout(700);
}

const shot = (page: Page, name: string, w: number, scheme: string, fullPage = true) =>
  page.screenshot({ path: path.join(OUT, `${name}_${w}_${scheme}.png`), fullPage });

test.describe('p5 owner and admin screens', () => {
  test.skip(!ENABLED, 'set P5_SHOTS=1 to run the phase 5 screenshots');
  test.setTimeout(900_000);

  for (const scheme of SCHEMES) {
    for (const { w, h } of SIZES) {
      test(`admin list, requests inbox, audit detail at ${w} (${scheme})`, async ({ page }) => {
        await mockApi(page, 'admin');
        await open(page, scheme, w, h, '/admin/forms', 'Health clinic monthly return');
        await expect(page.getByText('In review').first()).toBeVisible();
        await shot(page, 'p5-admin-forms', w, scheme);
        await page.goto('/admin/system', { waitUntil: 'load' });
        await page.getByRole('button', { name: /form\.review\.approve/ }).first().click();
        await expect(page.getByText('Before and after')).toBeVisible();
        await page.waitForTimeout(500);
        await shot(page, 'p5-audit-detail', w, scheme, false);
      });

      test(`requests and review at ${w} (${scheme})`, async ({ page }) => {
        await mockApi(page, 'director');
        await open(page, scheme, w, h, '/requests/forms', 'Your requests');
        await expect(page.getByText('For your approval').first()).toBeVisible();
        await shot(page, 'p5-requests', w, scheme);
        await page.goto('/requests/forms/new', { waitUntil: 'load' });
        await expect(page.getByText('What do you need').first()).toBeVisible({ timeout: 120_000 });
        await page.waitForTimeout(500);
        await shot(page, 'p5-request-new', w, scheme);
        await page.goto('/reviews/forms/21', { waitUntil: 'load' });
        await expect(page.getByText('What changes').first()).toBeVisible({ timeout: 120_000 });
        await page.waitForTimeout(700);
        await shot(page, 'p5-review', w, scheme);
        await page.getByRole('radio', { name: 'Preview' }).click();
        await page.waitForTimeout(1500);
        await shot(page, 'p5-review-preview', w, scheme, false);
      });
    }

    test(`builder tabs and publish dialog at 1440 (${scheme})`, async ({ page }) => {
      await mockApi(page, 'admin', 'draft');
      await open(page, scheme, 1440, 1000, '/admin/forms/youth_q', 'Youth Ministries quarterly report');
      await page.getByRole('radio', { name: 'Translations' }).click();
      await expect(page.getByText('Every label of this draft', { exact: false })).toBeVisible();
      await page.waitForTimeout(500);
      await shot(page, 'p5-translations', 1440, scheme, false);
      await page.getByRole('radio', { name: 'Home' }).click();
      await expect(page.getByText('Home statistics').first()).toBeVisible();
      await page.getByRole('button', { name: 'Preview cards' }).click();
      await expect(page.getByText('How it looks on Home')).toBeVisible();
      await page.mouse.move(800, 500);
      await page.mouse.wheel(0, 1400);
      await page.waitForTimeout(900);
      await shot(page, 'p5-home-tab', 1440, scheme, false);
      await page.getByRole('radio', { name: 'History' }).click();
      await expect(page.getByText('Owner approvals')).toBeVisible();
      await shot(page, 'p5-history', 1440, scheme);
    });

    test(`publish dialog at 1440 and history at 390 (${scheme})`, async ({ page }) => {
      await mockApi(page, 'admin', 'review');
      await open(page, scheme, 1440, 1000, '/admin/forms/youth_q', 'Youth Ministries quarterly report');
      await expect(page.getByText('In review').first()).toBeVisible();
      await page.getByRole('button', { name: 'Publish' }).first().click();
      await expect(page.getByText('What happens')).toBeVisible();
      await expect(page.getByText('open drafts move to the new version', { exact: false })).toBeVisible();
      await page.waitForTimeout(500);
      await shot(page, 'p5-publish-dialog', 1440, scheme, false);
      await open(page, scheme, 390, 1500, '/admin/forms/youth_q', 'Youth Ministries quarterly report');
      await page.getByRole('radio', { name: 'History' }).click();
      await expect(page.getByText('Owner approvals')).toBeVisible();
      await shot(page, 'p5-history', 390, scheme);
    });
  }
});
