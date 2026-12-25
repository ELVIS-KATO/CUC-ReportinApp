import fs from 'node:fs';

import { expect, test } from './fixtures';
import { pdfRowsPerPage } from './pdf-rows';

/**
 * L129: the paper view breaks where the PDF breaks. For every sent report in ACCEPT_LIST (the file of p4-acceptance.spec.ts) this
 * downloads the report's PDF, reads the table rows of each of its pages (e2e/pdf-rows.ts), opens the paper view at 1440 px and
 * expects the same number of sheets and the same number of table rows on every sheet. The counts come from the PDF the test
 * downloads, none is written in here (district_monthly is 16/26/27/9 today, church_monthly 6/15/17/3, land_q 10/16/15,
 * youth_q 17, church_tithe_q 5/8/8/8/8/4). Skipped unless P4_ACCEPT=1 and ACCEPT_LIST are set; ROW_FORMS (comma list of form keys)
 * narrows the run. Needs the API at E2E_API_BASE_URL and a served web export, as p4-acceptance.spec.ts.
 */

type Login = { identifier: string; password: string };
type Report = { form: string; id: number; as?: Login; path?: string };
type List = { viewer: Login; reports: Report[] };

const ENABLED = !!process.env.P4_ACCEPT && !!process.env.ACCEPT_LIST;
const API = process.env.E2E_API_BASE_URL ?? 'http://127.0.0.1:8001/api/v1';
const LIST: List = ENABLED ? JSON.parse(fs.readFileSync(process.env.ACCEPT_LIST as string, 'utf8')) : { viewer: { identifier: '', password: '' }, reports: [] };
const ONLY = process.env.ROW_FORMS?.split(',').map((f) => f.trim()).filter(Boolean);

test.describe('p4 paper rows per page equal the PDF', () => {
  test.skip(!ENABLED, 'set P4_ACCEPT=1 and ACCEPT_LIST');

  // Sent reports only: a draft has no PDF.
  for (const r of LIST.reports.filter((x) => !x.path && (!ONLY || ONLY.includes(x.form)))) {
    test(`${r.form} #${r.id}`, async ({ page, request }) => {
      const login = await request.post(`${API}/auth/login`, { data: { ...(r.as ?? LIST.viewer), device_name: 'p4-rows' }, headers: { Accept: 'application/json' } });
      expect(login.status(), 'sign-in').toBe(200);
      const token = (await login.json()).token as string;
      const res = await request.get(`${API}/submissions/${r.id}/pdf`, { headers: { Authorization: `Bearer ${token}` } });
      expect(res.status(), 'pdf').toBe(200);
      const pdf = pdfRowsPerPage(await res.body());
      expect(pdf.length, 'the PDF has pages').toBeGreaterThan(0);

      await page.addInitScript((t) => window.localStorage.setItem('auth.token', t), token);
      await page.setViewportSize({ width: 1440, height: 1000 });
      await page.goto(`/reports/${r.id}`);
      await expect(page.locator('[data-paper-page]').first()).toBeVisible({ timeout: 60_000 });
      const sheets = await page.locator('[data-paper-page]').evaluateAll((els) => els.map((s) => ({ rows: s.querySelectorAll('[data-paper-row]').length, headers: s.querySelectorAll('[data-paper-header-row]').length })));
      const app = sheets.map((s) => s.rows);

      expect(app.length, 'sheets of the app against pages of the PDF').toBe(pdf.length);
      expect(app, 'table rows per page, app against PDF').toEqual(pdf.map((p) => p.rows));
      // Rule 1 (8.3a): the header repeats on every page a table runs onto, and is printed once with repeat_header false. Presence, not count:
      // a grouped header is one row here and one or two rules in the PDF.
      expect(sheets.map((s) => s.headers > 0), 'a header on the page, app against PDF').toEqual(pdf.map((p) => p.headers > 0));
    });
  }
});
