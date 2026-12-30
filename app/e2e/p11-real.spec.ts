import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { expect as baseExpect, test, type APIRequestContext, type Browser, type BrowserContext, type Page } from '@playwright/test';

import { apiToken } from './second-step';

/**
 * Phase 11 against a real API and a scratch database (no mocks). Skipped unless P11_E2E=1.
 *   P11_E2E=1 E2E_BASE_URL=http://127.0.0.1:8102 E2E_API_BASE_URL=http://127.0.0.1:8021/api/v1 \
 *     npx playwright test e2e/p11-real.spec.ts --project=desktop --workers=1
 * The scratch database (cuc_v3_p11shots) holds the church register, the proposed weekly form, api/provision-e2e.php,
 * tools/e2e-enrol-second-step.php and one live church, Bunga Central, with weeks 31 October to 19 December 2026.
 * The tests change it (a slip, confirmations, a new week, a giver merge, a finding), so each step looks first and
 * does only what is not yet done. Output: design/p11/real-*.png and real-*.pdf (gitignored).
 * THIS SPEC MARKS A PERIOD AND CANCELS AN ASSIGNMENT: test 12 marks November 2026 audited (test 5 then no longer sees
 * the mark refused) and test 11 makes and cancels an assignment. Rebuild the database from its seed before a full run.
 */
const ENABLED = !!process.env.P11_E2E;
const API = process.env.E2E_API_BASE_URL ?? 'http://127.0.0.1:8021/api/v1';
const BASE = process.env.E2E_BASE_URL ?? 'http://127.0.0.1:8102';
const OUT = process.env.P11_REAL_DIR ?? path.resolve(__dirname, '../../design/p11');
const SLOW = 120_000;
const expect = baseExpect.configure({ timeout: SLOW });

// The test accounts of api/provision-e2e.php on the scratch database.
const TREASURER = { id: 'p11.treasurer@example.test', pw: 'R5b-Smoke1' };
const TREASURER_2 = { id: 'p11.treasurer2@example.test', pw: 'R5b-Smoke1' };
const PASTOR = { id: 'test.pastor@example.test', pw: 'Pastor-Test1' };
const ET = { id: 'p11.et@example.test', pw: 'R5b-Smoke1' };
const AUDITOR = { id: 'p11.auditor@example.test', pw: 'R5b-Smoke1' };
type Who = typeof TREASURER;

const CHURCH = 176;
const DISTRICT = 'Bunga Central';
const NEW_GIVER = 'Nakato Sara';

const tokenFor = (request: APIRequestContext, who: Who) => apiToken(request, API, who.id, who.pw, 'p11-real', SLOW);

async function call(request: APIRequestContext, who: Who, method: 'GET' | 'POST' | 'PUT', url: string, data?: unknown) {
  const res = await request.fetch(`${API}/${url}`, {
    method, data: data as object | undefined, timeout: SLOW,
    headers: { Accept: 'application/json', Authorization: `Bearer ${await tokenFor(request, who)}` },
  });
  const buffer = await res.body();
  let body: any = null;
  try { body = JSON.parse(buffer.toString('utf8')); } catch { /* a file */ }
  return { status: res.status(), body, buffer, type: res.headers()['content-type'] ?? '' };
}

function fact(key: string, value: unknown) {
  console.log(`FACT ${key} ${JSON.stringify(value)}`);
}

type Session = { page: Page; context: BrowserContext; errors: string[] };

async function open(browser: Browser, request: APIRequestContext, who: Who, route: string, width = 1440): Promise<Session> {
  const token = await tokenFor(request, who);
  const context = await browser.newContext({ baseURL: BASE, viewport: { width, height: 1300 }, colorScheme: 'light', acceptDownloads: true });
  await context.addInitScript(([api, t]) => {
    window.localStorage.setItem('api_base', api!);
    if (!window.sessionStorage.getItem('seeded')) { window.localStorage.setItem('auth.token', t!); window.sessionStorage.setItem('seeded', '1'); }
  }, [API, token] as const);
  const page = await context.newPage();
  const errors: string[] = [];
  page.on('pageerror', (e) => errors.push(`pageerror: ${e.message}`));
  page.on('requestfailed', (r) => { if (r.url().startsWith(API)) fact('request failed', `${r.method()} ${r.url()} ${r.failure()?.errorText}`); });
  page.on('response', (r) => { if (r.url().startsWith(API) && r.status() >= 400) fact('refused', `${r.status()} ${r.request().method()} ${r.url()}`); });
  page.on('response', (r) => { if (r.url().startsWith(API) && r.status() >= 500) errors.push(`${r.status()} ${r.url()}`); });
  await page.goto(route, { waitUntil: 'domcontentloaded' });
  return { page, context, errors };
}

async function done({ context, errors }: Session) {
  expect(errors).toEqual([]);
  await context.close();
}

/** The open page at 1440 and 390, light and dark; the window is put back. */
async function shots(page: Page, name: string) {
  const before = page.viewportSize()!;
  for (const width of [1440, 390]) {
    for (const scheme of ['light', 'dark'] as const) {
      await page.setViewportSize({ width, height: width === 1440 ? 1300 : 1600 });
      await page.emulateMedia({ colorScheme: scheme });
      await page.waitForTimeout(900);
      expect.soft(await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth), `${name} ${width} scrolls sideways`).toBeLessThanOrEqual(0);
      await page.screenshot({ path: path.join(OUT, `real-${name}-${width}-${scheme}.png`) });
    }
  }
  await page.setViewportSize(before);
  await page.emulateMedia({ colorScheme: 'light' });
}

const button = (page: Page, name: string | RegExp) => page.getByRole('button', { name, exact: typeof name === 'string' });
/** The scratch server answers one request at a time: a load that timed out on the screen is tried again. */
async function shown(page: Page, text: string | RegExp) {
  const found = page.getByText(text).filter({ visible: true }).first();
  const again = button(page, 'Try again').first();
  await expect.poll(async () => {
    if (await again.isVisible()) await again.click().catch(() => undefined);
    return found.isVisible();
  }, { timeout: SLOW * 2, intervals: [2000] }).toBe(true);
}

async function choose(page: Page, label: string, option: string) {
  await page.getByLabel(label, { exact: true }).last().click();
  await page.getByLabel(label, { exact: true }).last().fill(option);
  await page.getByRole('option').filter({ hasText: option, visible: true }).first().click();
}

async function download(page: Page, name: string, file: string) {
  const [got] = await Promise.all([page.waitForEvent('download', { timeout: SLOW }), button(page, name).click()]);
  await got.saveAs(path.join(OUT, file));
  return fs.readFileSync(path.join(OUT, file));
}

const pdfText = (file: string) => execFileSync('pdftotext', ['-layout', path.join(OUT, file), '-'], { encoding: 'utf8' });

const weekly = async (request: APIRequestContext, ends: string) => {
  const res = await call(request, TREASURER, 'GET', 'submissions?per_page=100');
  return res.body.data.find((s: any) => s.form_key === 'church_weekly' && s.period.ends_on === ends) as { id: number; status: string } | undefined;
};
const report = async (request: APIRequestContext, id: number) => (await call(request, TREASURER, 'GET', `submissions/${id}`)).body.submission;

/**
 * L316.3.4: October to December of the analysis hold what the confirmed weekly reports of those months add up to,
 * and the shots are taken with those columns in view.
 */
async function analysisMatchesTheWeeks(request: APIRequestContext, page: Page) {
  const year = 2026;
  const doc = (await call(request, PASTOR, 'GET', `treasury/analysis?district=1&year=${year}`)).body;
  const table = doc.document.tables.find((t: any) => t.caption === DISTRICT);
  const weeks = (await call(request, ET, 'GET', `treasury/weekly?church=${CHURCH}&from=${year}-10-01&to=${year}-12-31&per_page=100`)).body.data as { sabbath: string; status: string; total: string | null }[];
  const number = (v: unknown) => Number(String(v ?? '').replace(/,/g, '') || 0);
  for (const [month, label] of [[10, 'Oct'], [11, 'Nov'], [12, 'Dec']] as const) {
    const column = table.head.indexOf(label);
    expect(column, `${label} column`).toBeGreaterThan(0);
    const confirmed = weeks.filter((w) => w.status === 'final' && Number(w.sabbath.slice(5, 7)) === month);
    const expected = confirmed.reduce((sum, w) => sum + number(w.total), 0);
    const foot = (Array.isArray(table.foot[0]) ? table.foot[0] : table.foot)[column];
    fact(`analysis ${label}`, { foot, weekly: expected, weeks: confirmed.length });
    expect(number(foot)).toBeCloseTo(expected, 2);
  }
  const before = page.viewportSize()!;
  for (const width of [1440, 390]) {
    for (const scheme of ['light', 'dark'] as const) {
      await page.setViewportSize({ width, height: width === 1440 ? 1500 : 1600 });
      await page.emulateMedia({ colorScheme: scheme });
      await page.waitForTimeout(900);
      await page.getByTestId('paper-doc').getByText('Dec', { exact: true }).first().scrollIntoViewIfNeeded();
      await page.screenshot({ path: path.join(OUT, `real-analysis-${width}-${scheme}.png`) });
    }
  }
  await page.setViewportSize(before);
  await page.emulateMedia({ colorScheme: 'light' });
}

test.describe.configure({ mode: 'serial' });

test.describe('phase 11 real API', () => {
  test.skip(!ENABLED, 'P11_E2E=1 turns on the real-API run');
  test.setTimeout(900_000);
  test.use({ actionTimeout: 90_000 });
  test.beforeAll(() => fs.mkdirSync(OUT, { recursive: true }));

  test('1. a week without its slip is not confirmed; with it the pastor confirms', async ({ browser, request }) => {
    const id = (await weekly(request, '2026-12-19'))!.id;
    let sub = await report(request, id);
    if (sub.sign_off.deposit_slip_missing) {
      const refused = await call(request, PASTOR, 'POST', `submissions/${id}/sign-off`, {});
      expect([refused.status, refused.body.error.code]).toEqual([409, 'deposit_slip_required']);
      fact('sign-off without slip', refused.body.error);
      let s = await open(browser, request, PASTOR, `/reports/${id}`);
      await button(s.page, 'Confirm').click();
      await button(s.page, 'Yes, confirm').click();
      await shown(s.page, 'The deposit slip must be added before this report can be confirmed.');
      await shots(s.page, 'slip-required');
      await done(s);

      s = await open(browser, request, TREASURER, '/treasury/history');
      await s.page.getByText('Sabbath 19 Dec 2026').click();
      await expect(s.page).toHaveURL(new RegExp(`/reports/${id}$`));
      await button(s.page, 'Add deposit slip').first().click();
      await s.page.getByLabel('Banking date', { exact: true }).fill('2026-12-22');
      await s.page.getByLabel('Amount banked', { exact: true }).fill('456300'); // TOTAL BANKINGS is typed now (D97, P58), so the slip's amount is given here
      const [chooser] = await Promise.all([s.page.waitForEvent('filechooser'), button(s.page, 'Take a photo or choose a file').click()]);
      await chooser.setFiles(path.resolve(__dirname, '../assets/brand/sda-logo.png'));
      await shown(s.page, /Photo · /i);
      await expect(s.page.getByTestId('slip-missing')).toHaveCount(0);
      await shots(s.page, 'slip-attached');
      await done(s);
      sub = await report(request, id);
    }
    expect(sub.sign_off.deposit_slip_missing).toBe(false);
    if (!sub.sign_off.finalised_at) {
      const s = await open(browser, request, PASTOR, `/reports/${id}`);
      await button(s.page, 'Confirm').click();
      await button(s.page, 'Yes, confirm').click();
      await shown(s.page, 'Confirmed. Your confirmation is recorded on the report.');
      await done(s);
    }
    expect((await report(request, id)).sign_off.finalised_at).toBeTruthy();

    // L316.1.1: a confirmed week asks for no second confirmation, by the server's own word.
    const seen = (await call(request, PASTOR, 'GET', `submissions/${id}`)).body.submission;
    fact('can after confirming', seen.can);
    expect(seen.can.sign_off).toBe(false);
    const after = await open(browser, request, PASTOR, `/reports/${id}`);
    await expect(button(after.page, 'Send back')).toBeVisible();
    await expect(button(after.page, 'Confirm')).toHaveCount(0);
    await shots(after.page, 'confirmed');
    await done(after);
  });

  test('2. the treasurer fills and sends this week; a second send is refused', async ({ browser, request }) => {
    let row = await weekly(request, '2026-12-26');
    if (!row || row.status === 'draft') {
      const s = await open(browser, request, TREASURER, '/dashboard');
      await shown(s.page, 'Sabbath 26 Dec 2026');
      await shots(s.page, 'treasurer-home');
      await button(s.page, 'Open this Sabbath').click();
      await expect(s.page).toHaveURL(/\/forms\/\d+/);
      const id = Number(/forms\/(\d+)/.exec(s.page.url())![1]);
      if (!((await report(request, id)).answers?.cash_book ?? []).length) {
        await button(s.page, 'Add row').first().click();
        await s.page.getByRole('button', { name: /^Name: / }).first().click();
        await s.page.getByLabel('Search by name', { exact: true }).fill('Mukasa');
        await s.page.getByRole('button', { name: /Mukasa Peter/ }).last().click();
        await s.page.getByLabel('Receipt Number', { exact: true }).first().fill('149');
        await s.page.getByLabel('Tithe', { exact: true }).first().fill('120000');
        await shown(s.page, /^Saved/);
      }
      await shots(s.page, 'this-sabbath');
      await s.page.goto(`/forms/${id}/preview`);
      await button(s.page, /Send|Submit/).first().waitFor();
      for (const box of await s.page.getByRole('checkbox').all()) if (!(await box.isChecked())) await box.click();
      await shots(s.page, 'preview-send');
      await button(s.page, /^(Send|Submit)( report)?$/).click();
      await expect.poll(async () => (await report(request, id)).status, { timeout: SLOW }).toBe('submitted');
      await done(s);
      row = { id, status: 'submitted' };
    }
    const again = await call(request, TREASURER, 'POST', `submissions/${row.id}/submit`, { acknowledged_warnings: [] });
    fact('second send', { status: again.status, error: again.body?.error });
    expect([again.status, again.body.error.code]).toEqual([409, 'already_sent']);

    // L316.1.4: the current week and 4 before it at most.
    const mine = (await call(request, TREASURER, 'GET', 'my/forms')).body.data.filter((i: any) => i.form.key === 'church_weekly');
    fact('my forms weeks', mine.map((i: any) => `${i.period.ends_on} ${i.display_status}`));
    expect(mine.length).toBeGreaterThan(0);
    expect(mine.length).toBeLessThanOrEqual(5);
  });

  test('3. the givers: a similar name is pointed out, a merge is proposed and confirmed', async ({ browser, request }) => {
    const givers = async () => (await call(request, TREASURER, 'GET', `churches/${CHURCH}/givers?per_page=200&include_merged=1`)).body.data as { id: number; name: string; merged_into: unknown }[];
    let s = await open(browser, request, TREASURER, '/treasury/givers');
    await shown(s.page, 'Ssemwogerere John');
    if (!(await givers()).some((g) => g.name === NEW_GIVER)) {
      await button(s.page, 'New giver').click();
      await s.page.getByLabel('Name', { exact: true }).last().fill(NEW_GIVER);
      await button(s.page, 'Female').click().catch(() => s.page.getByText('Female', { exact: true }).last().click());
      await s.page.getByRole('checkbox', { name: /giver has been told/ }).click();
      await button(s.page, 'Add giver').click();
      await shown(s.page, 'Is this person already on the list?');
      await shots(s.page, 'similar-name');
      await button(s.page, 'No, add as new').click();
      await expect.poll(async () => (await givers()).some((g) => g.name === NEW_GIVER)).toBe(true);
    }
    const mine = (await givers()).find((g) => g.name === NEW_GIVER)!;
    const merges = async () => (await call(request, PASTOR, 'GET', 'giver-merges')).body.data as { status: string; merge: { id: number } }[];
    if (!mine.merged_into && !(await merges()).some((m) => m.merge.id === mine.id && m.status === 'pending')) {
      await button(s.page, 'Propose a merge').click();
      await choose(s.page, 'Keep this name', 'Nakato Sarah');
      await choose(s.page, 'Duplicate to merge into it', NEW_GIVER);
      await button(s.page, 'Send to the pastor').click();
      await shown(s.page, 'Waiting for the pastor');
    }
    await shots(s.page, 'givers');
    await done(s);
    if (!(await givers()).find((g) => g.id === mine.id)!.merged_into) {
      s = await open(browser, request, PASTOR, '/treasurer-approvals');
      const card = s.page.getByTestId(/^merge-/).filter({ visible: true }).first();
      await shown(s.page, NEW_GIVER);
      await shots(s.page, 'merge-pending');
      await card.getByRole('button').first().click();
      await expect.poll(async () => !!(await givers()).find((g) => g.id === mine.id)!.merged_into).toBe(true);
      await shots(s.page, 'pastor-merge');
      await done(s);
    }
  });

  test('4. the Executive Treasurer: the workspace, the statement files and the Official Use record', async ({ browser, request }) => {
    const s = await open(browser, request, ET, '/workspace');
    await shown(s.page, DISTRICT);
    await shots(s.page, 'workspace-weekly');
    for (const [tab, text] of [['ledger', 'Tithe'], ['trust_local', 'Total'], ['remittances', 'CR-2026-1101'], ['exceptions', DISTRICT], ['trends', 'Tithe']] as const) {
      await s.page.goto(`/workspace?tab=${tab}`);
      await shown(s.page, text);
      await shots(s.page, `workspace-${tab.replace('_', '-')}`);
    }
    await s.page.goto('/workspace?tab=ledger');
    await button(s.page, 'By church').or(s.page.getByText('By church', { exact: true })).first().click();
    await shown(s.page, DISTRICT);

    await s.page.goto('/workspace?tab=reconciliation');
    await choose(s.page, 'District', DISTRICT);
    await choose(s.page, 'Church', DISTRICT);
    await shown(s.page, 'Cash book');
    await shots(s.page, 'workspace-reconciliation');

    await s.page.goto('/workspace?tab=statements');
    await choose(s.page, 'District', DISTRICT);
    await choose(s.page, 'Church', DISTRICT);
    await choose(s.page, 'Period', 'November 2026');
    await expect(s.page.getByTestId('paper-doc')).toBeVisible();
    await shots(s.page, 'workspace-statements');
    expect((await download(s.page, 'PDF', 'real-statement.pdf')).subarray(0, 4).toString()).toBe('%PDF');
    expect((await download(s.page, 'Excel', 'real-statement.xlsx')).subarray(0, 2).toString()).toBe('PK');

    const id = (await weekly(request, '2026-11-14'))!.id;
    await s.page.goto(`/reports/${id}`);
    await shown(s.page, 'Official use (conference office)');
    if (!(await report(request, id)).sign_off.conference_receipt) {
      await button(s.page, 'Record receipt').click();
      await s.page.getByLabel('Received by', { exact: true }).fill('Cashier CUC');
      await s.page.getByLabel('Date', { exact: true }).fill('2026-11-18');
      await s.page.getByLabel('Receipt number', { exact: true }).fill('CR-2026-1115');
      await button(s.page, /^Save$/).click();
    }
    await shown(s.page, /CR-2026-1115/);
    await shots(s.page, 'official-use');
    await done(s);
  });

  test('5. the auditor: the church, its open finding, the refused mark, and a finding settled', async ({ browser, request }) => {
    let s = await open(browser, request, AUDITOR, '/dashboard');
    await shown(s.page, DISTRICT);
    await shots(s.page, 'auditor-home');
    await s.page.goto(`/audit/${CHURCH}`);
    await shown(s.page, 'Weekly reports');
    await shown(s.page, /Sabbath|2026/);
    await shots(s.page, 'auditor-weekly');
    await s.page.goto(`/audit/${CHURCH}?tab=exceptions`);
    await shown(s.page, /slip|banked|Not sent/i);
    await shots(s.page, 'auditor-exceptions');
    await s.page.goto(`/audit/${CHURCH}?tab=findings`);
    await shown(s.page, 'Open');
    await shots(s.page, 'auditor-findings');

    await s.page.goto(`/audit/${CHURCH}?tab=audited`);
    await choose(s.page, 'Period', 'November 2026');
    await button(s.page, /^Mark/).first().click();
    const [refused] = await Promise.all([
      s.page.waitForResponse((r) => r.url().includes('/audit/periods') && r.request().method() === 'POST'),
      button(s.page, /^(Yes|Mark)/).last().click(),
    ]);
    fact('mark November', { status: refused.status(), body: await refused.json() });
    expect(refused.status()).toBe(409);
    await s.page.waitForTimeout(500);
    await shots(s.page, 'auditor-mark-refused');
    fact('mark November shown', await s.page.locator('body').innerText().then((t) => t.split('\n').filter((l) => /finding/i.test(l))));

    // A second finding, on 5 December, goes all the way: raised, accepted by the treasurer, confirmed by the pastor.
    const id = (await weekly(request, '2026-12-05'))!.id;
    const findings = async () => (await call(request, AUDITOR, 'GET', `submissions/${id}/findings`)).body.data as { id: number; status: string; note: string }[];
    if ((await findings()).length === 0) {
      await s.page.goto(`/reports/${id}`);
      await button(s.page, 'Raise a finding').click();
      await s.page.getByLabel('Note', { exact: true }).fill('The cash in hand was counted 500 short.');
      await choose(s.page, 'Part of the report', 'Statement of Local Church Funds (Church Offering, Building Funds etc)');
      await choose(s.page, 'Figure to correct', 'Cash in Hand');
      await s.page.getByLabel('Cash in Hand', { exact: true }).last().fill('500');
      await shots(s.page, 'finding-raise');
      const [raised] = await Promise.all([
        s.page.waitForResponse((r) => r.url().endsWith(`/submissions/${id}/findings`) && r.request().method() === 'POST'),
        button(s.page, 'Raise a finding').last().click(),
      ]);
      fact('raise finding', { status: raised.status(), body: (await raised.text()).slice(0, 400) });
      expect(raised.status()).toBe(201);
    }
    await done(s);
    if ((await findings())[0]!.status === 'open') {
      s = await open(browser, request, TREASURER, `/reports/${id}`);
      await button(s.page, 'Accept').click();
      const note = s.page.getByLabel(/Note|Reason/).last();
      await note.fill('Counted again, agreed.');
      await button(s.page, /^(Accept|Confirm|Send|Save)$/).last().click();
      await expect.poll(async () => (await findings())[0]!.status).toBe('accepted');
      await done(s);
    }
    if ((await findings())[0]!.status === 'accepted') {
      s = await open(browser, request, PASTOR, `/reports/${id}`);
      // The report itself is already confirmed, so the one Confirm on the page is the finding's.
      await expect(button(s.page, 'Confirm')).toHaveCount(1);
      await button(s.page, 'Confirm').click();
      const dialog = s.page.getByRole('dialog');
      await dialog.getByRole('textbox').fill('Seen and agreed.');
      await dialog.getByRole('button', { name: 'Confirm', exact: true }).click();
      await expect.poll(async () => (await findings())[0]!.status).toBe('closed');
      await shown(s.page, /Correction applied/);
      await shots(s.page, 'finding-settled');
      await done(s);
    }
  });

  test('6. the roll-up figures are locked in the district pastor report', async ({ browser, request }) => {
    const draft = await call(request, PASTOR, 'POST', 'forms/church_tithe_q/periods/68/draft', {});
    const sub = draft.body.submission;
    fact('tithe_q rollups', Object.entries(sub.rollups ?? {}));
    for (const [period, form] of [[63, 'church_monthly'], [64, 'church_monthly']] as const) {
      const other = await call(request, PASTOR, 'POST', `forms/${form}/periods/${period}/draft`, {});
      fact(`${form} ${period}`, { status: other.status, version: other.body.submission?.form_version, rollups: Object.keys(other.body.submission?.rollups ?? {}) });
    }
    const s = await open(browser, request, PASTOR, `/forms/${sub.id}`);
    await shown(s.page, /From the treasurer's weekly reports: 4 of 4 Sabbaths confirmed/);
    await shots(s.page, 'rollup-locked');
    await done(s);
  });

  test('7. the paper, the PDFs, the register and the analysis', async ({ browser, request }) => {
    const id = (await weekly(request, '2026-12-05'))!.id;
    let s = await open(browser, request, ET, `/reports/${id}`);
    const paper = s.page.locator('[data-paper-pages]').first();
    await expect(paper.getByText('LOCAL CHURCH TREASURY CASH DECLARATION FORM').first()).toBeAttached();
    await expect(paper.getByText('Combined Offerings - 50%').first()).toBeAttached();
    for (const [width, scheme] of [[1440, 'light'], [1440, 'dark'], [390, 'light'], [390, 'dark']] as const) {
      await s.page.setViewportSize({ width, height: width === 1440 ? 3800 : 1600 });
      await s.page.emulateMedia({ colorScheme: scheme });
      await s.page.waitForTimeout(1200);
      await paper.screenshot({ path: path.join(OUT, `real-weekly-paper-${width}-${scheme}.png`) });
    }
    await s.page.setViewportSize({ width: 1440, height: 1300 });
    await s.page.emulateMedia({ colorScheme: 'light' });
    expect((await download(s.page, 'PDF', 'real-weekly.pdf')).subarray(0, 4).toString()).toBe('%PDF');
    expect((await download(s.page, 'Declaration (PDF)', 'real-declaration.pdf')).subarray(0, 4).toString()).toBe('%PDF');
    fact('weekly pdf', pdfText('real-weekly.pdf'));
    fact('declaration pdf', pdfText('real-declaration.pdf'));
    expect(pdfText('real-declaration.pdf')).toContain('LOCAL CHURCH TREASURY CASH DECLARATION FORM');
    expect(pdfText('real-declaration.pdf')).not.toContain("Church Treasurer's Cash Book");
    // L316.1.2 and .3: calculated money grouped, no slip block, the paper's Note 2 kept (L317.1).
    for (const file of ['real-weekly.pdf', 'real-declaration.pdf']) {
      const text = pdfText(file);
      expect(text, file).not.toContain('Deposit slips:');
      expect(text, file).toContain('The pastor confirms after the deposit slip is attached.');
    }
    expect(pdfText('real-weekly.pdf')).toContain('423,150');
    expect(pdfText('real-weekly.pdf')).not.toContain('423150');
    expect(pdfText('real-declaration.pdf')).toContain('456,300');
    expect(pdfText('real-declaration.pdf')).not.toContain('456300');
    await expect(paper.getByText('423,150').first()).toBeAttached();
    await done(s);

    // The filled declaration of 5 December, alone (L316.2.3).
    s = await open(browser, request, TREASURER, `/reports/${id}?part=declaration`);
    await shown(s.page, 'LOCAL CHURCH TREASURY CASH DECLARATION FORM');
    await expect(s.page.getByText('Show the whole report')).toBeVisible();
    await shots(s.page, 'declaration');
    await done(s);

    s = await open(browser, request, PASTOR, `/treasury/register?church=${CHURCH}&period=63`);
    await shown(s.page, /Total Members Involved in Tithes and Offerings/);
    await shots(s.page, 'register');
    await s.page.goto('/treasury/analysis');
    await shown(s.page, /District/);
    const districtBox = s.page.getByLabel('District', { exact: true });
    if (await districtBox.count() && !(await s.page.getByTestId('paper-doc').count())) await choose(s.page, 'District', DISTRICT);
    await shown(s.page, 'CUC Sabbath Collections District Analysis');
    await analysisMatchesTheWeeks(request, s.page);
    await done(s);
  });

  test('8. once this week is sent, This Sabbath stays on it and opens the report', async ({ browser, request }) => {
    const id = (await weekly(request, '2026-12-26'))!.id;
    const s = await open(browser, request, TREASURER, '/dashboard');
    await shown(s.page, 'Sabbath 26 Dec 2026');
    await shots(s.page, 'treasurer-home-sent');
    await s.page.goto('/treasury/sabbath');
    await expect(s.page).toHaveURL(new RegExp(`/reports/${id}$`));
    await done(s);
  });

  // L318 to L320, each runnable alone (they are numbered 9 to 12).

  /**
   * The treasurer's draft of a week, with 1,001 of combined offerings. Period 71 is the current week (2 January 2027,
   * still on version 1); version 2 governs from the next one, period 72 (9 January 2027).
   */
  const oddWeek = async (request: APIRequestContext, period: 71 | 72) => {
    const made = await call(request, TREASURER, 'POST', `forms/church_weekly/periods/${period}/draft`, {});
    const sub = made.body.submission;
    if (!sub.answers?.cash_book?.['0']) {
      const giver = (await call(request, TREASURER, 'GET', `churches/${CHURCH}/givers?per_page=200`)).body.data.find((g: any) => g.name === 'Mukasa Peter');
      const saved = await call(request, TREASURER, 'PUT', `submissions/${sub.id}`, {
        answers: { cash_book: { '0': { giver: { giver_id: giver.id, name: giver.name, gender: giver.gender }, receipt_no: 150 + period, fund_sabbath_school: 1001 } } },
        changed_paths: ['cash_book'], base_version: sub.answers_version, form_version: sub.form_version,
      });
      fact('PUT odd week', { status: saved.status, error: saved.body?.error });
      expect(saved.status).toBe(200);
    }
    return (await call(request, TREASURER, 'GET', `submissions/${sub.id}`)).body.submission;
  };

  test('9. 1,001 of combined offerings is 501 sent and 500 kept, on the paper and the PDF', async ({ browser, request }) => {
    const sub = await oddWeek(request, 72);
    fact('odd week', { id: sub.id, form_version: sub.form_version, remitted: sub.answers.remitted, statement: sub.answers.statement, decl_totals: sub.answers.decl_totals });
    expect(sub.form_version).toBe(2);
    expect(Number(sub.answers.decl_totals.total_trust)).toBe(501);
    expect(Number(sub.answers.decl_totals.total_local)).toBe(500);

    const s = await open(browser, request, TREASURER, `/reports/${sub.id}`);
    const paper = s.page.locator('[data-paper-pages]').first();
    await expect(paper.getByText('Combined Offerings - 50%').first()).toBeAttached();
    for (const figure of ['1,001', '501', '500']) await expect(paper.getByText(figure, { exact: true }).first()).toBeAttached();
    for (const [width, scheme] of [[1440, 'light'], [1440, 'dark'], [390, 'light'], [390, 'dark']] as const) {
      await s.page.setViewportSize({ width, height: width === 1440 ? 3800 : 1600 });
      await s.page.emulateMedia({ colorScheme: scheme });
      await s.page.waitForTimeout(1200);
      await paper.screenshot({ path: path.join(OUT, `real-odd-week-${width}-${scheme}.png`) });
    }
    await s.page.setViewportSize({ width: 1440, height: 1300 });
    await s.page.emulateMedia({ colorScheme: 'light' });
    expect((await download(s.page, 'PDF', 'real-odd-week.pdf')).subarray(0, 4).toString()).toBe('%PDF');
    const text = pdfText('real-odd-week.pdf');
    fact('odd week pdf', text);
    for (const figure of ['1,001', '501', '500']) expect(text).toContain(figure);
    expect(text).not.toContain('500.5');
    await done(s);
  });

  const stored = (page: Page) => page.evaluate(() => Object.fromEntries(Object.keys(window.localStorage).map((k) => [k, window.localStorage.getItem(k) ?? ''])));

  test('10. a sent weekly report leaves no giver name on the pastor\'s device; the treasurer\'s draft is kept', async ({ browser, request }) => {
    const id = (await weekly(request, '2026-12-19'))!.id;
    const names: string[] = (await call(request, TREASURER, 'GET', `churches/${CHURCH}/givers?per_page=200&include_merged=1`)).body.data.map((g: any) => g.name);
    const holding = (items: Record<string, string>) => Object.entries(items).filter(([, v]) => names.some((n) => v.includes(n))).map(([k]) => k);

    const s = await open(browser, request, PASTOR, `/reports/${id}`);
    await expect(s.page.locator('[data-paper-pages]').first().getByText('Nakato Sarah').first()).toBeAttached();
    await s.page.waitForTimeout(4000);
    let items = await stored(s.page);
    const me = (await call(request, PASTOR, 'GET', 'me')).body.user.id;
    fact('pastor storage', { keys: Object.keys(items), withGiverNames: holding(items) });
    expect(Object.keys(items).filter((k) => k.endsWith(`:sub:${id}`))).toEqual([]);
    expect(holding(items)).toEqual([]);
    await shots(s.page, 'pastor-sent-week');

    // A copy an earlier build saved goes at the next start.
    const old = (await call(request, PASTOR, 'GET', `submissions/${id}`)).body;
    await s.page.evaluate(([key, value]) => window.localStorage.setItem(key!, value!), [`offline:u${me}:sub:${id}`, JSON.stringify(old)] as const);
    await s.page.goto('/dashboard');
    await expect.poll(async () => Object.keys(await stored(s.page)).filter((k) => k.endsWith(`:sub:${id}`)), { timeout: SLOW }).toEqual([]);
    items = await stored(s.page);
    fact('pastor storage after the sweep', { withGiverNames: holding(items) });
    expect(holding(items)).toEqual([]);
    await done(s);

    const draft = await oddWeek(request, 71);
    const t = await open(browser, request, TREASURER, `/forms/${draft.id}`);
    const treasurer = (await call(request, TREASURER, 'GET', 'me')).body.user.id;
    await expect.poll(async () => Object.keys(await stored(t.page)).includes(`offline:u${treasurer}:sub:${draft.id}`), { timeout: SLOW }).toBe(true);
    fact('treasurer storage', { keys: Object.keys(await stored(t.page)) });
    await shown(t.page, /Sabbath 2 Jan 2027/);
    await shots(t.page, 'treasurer-draft');
    await done(t);
  });

  test('11. an assignment that has not started is cancelled, and its auditor reads no giving', async ({ browser, request }) => {
    const OTHER = 177;
    const auditor = (await call(request, AUDITOR, 'GET', 'me')).body.user.id;
    const reads = async (when: string) => {
      const givers = await call(request, AUDITOR, 'GET', `churches/${OTHER}/givers`);
      const register = await call(request, AUDITOR, 'GET', `treasury/register?church=${OTHER}&period=63`);
      fact(`auditor ${when}`, { [`GET churches/${OTHER}/givers`]: [givers.status, givers.body?.error?.code], 'GET treasury/register': [register.status, register.body?.error?.code] });
      expect([givers.status, register.status]).toEqual([403, 403]);
    };
    const made = await call(request, ET, 'POST', 'auditor-assignments', { user_id: auditor, church_id: OTHER, starts_on: '2027-02-01' });
    fact('POST auditor-assignments', { status: made.status, body: made.body });
    expect(made.status).toBe(201);
    const { id, status } = made.body.assignment;
    if (status === 'pending') expect((await call(request, ET, 'POST', `auditor-assignments/${id}/confirm`, {})).status).toBe(200);
    await reads('before cancel');

    const s = await open(browser, request, ET, '/auditors');
    const card = s.page.getByTestId(`assignment-${id}`);
    const [ended] = await Promise.all([
      s.page.waitForResponse((r) => r.url().endsWith(`/auditor-assignments/${id}/end`) && r.request().method() === 'POST', { timeout: SLOW }),
      card.getByRole('button', { name: 'Cancel', exact: true }).click(),
    ]);
    fact('cancel', { sent: ended.request().postDataJSON(), status: ended.status(), body: (await ended.text()).slice(0, 500) });
    expect(ended.status()).toBe(200);
    await expect(card.getByText('Cancelled', { exact: true })).toBeVisible();
    await expect(card.getByRole('button')).toHaveCount(0);
    await s.page.screenshot({ path: path.join(OUT, 'real-auditor-cancelled-1440-light.png'), fullPage: true });
    await done(s);
    const row = (await call(request, ET, 'GET', 'auditor-assignments?status=cancelled')).body.data.find((a: any) => a.id === id);
    fact('listed', row && { status: row.status, starts_on: row.starts_on, ends_on: row.ends_on });
    expect(row?.status).toBe('cancelled');
    await reads('after cancel');
  });

  test('12. in an audited month a sent week offers no edit and no edit request', async ({ browser, request }) => {
    const id = (await weekly(request, '2026-11-14'))!.id;
    const can = async (who: Who) => (await call(request, who, 'GET', `submissions/${id}`)).body.submission.can;
    const marks = async () => (await call(request, AUDITOR, 'GET', `audit/periods?church=${CHURCH}`)).body.data as { period: { label: string } }[];
    if (!(await marks()).some((m) => m.period.label.includes('November'))) {
      fact('can before the mark', { treasurer: await can(TREASURER), pastor: await can(PASTOR) });
      const open_ = (await call(request, AUDITOR, 'GET', `findings?church=${CHURCH}`)).body.data.filter((f: any) => f.status !== 'closed');
      for (const f of open_) {
        if (f.status === 'open') {
          const a = await call(request, TREASURER, 'POST', `findings/${f.id}/answer`, { response: 'accept', note: 'Checked against the receipt book.' });
          fact(`POST findings/${f.id}/answer`, { status: a.status, error: a.body?.error });
          expect(a.status).toBe(200);
        }
        const c = await call(request, PASTOR, 'POST', `findings/${f.id}/confirm`, {});
        fact(`POST findings/${f.id}/confirm`, { status: c.status, error: c.body?.error });
        expect(c.status).toBe(200);
      }
      const s = await open(browser, request, AUDITOR, `/audit/${CHURCH}?tab=audited`);
      await choose(s.page, 'Period', 'November 2026');
      await button(s.page, /^Mark/).first().click();
      const [marked] = await Promise.all([
        s.page.waitForResponse((r) => r.url().includes('/audit/periods') && r.request().method() === 'POST', { timeout: SLOW }),
        button(s.page, /^(Yes|Mark)/).last().click(),
      ]);
      fact('POST audit/periods', { sent: marked.request().postDataJSON(), status: marked.status(), body: (await marked.text()).slice(0, 500) });
      expect(marked.status()).toBe(201);
      // The mark waits for the Executive Treasurer to approve or return it (L342.1); it locks meanwhile.
      expect((await marked.json()).audited_period.status).toBe('awaiting');
      await done(s);
    }
    const after = { treasurer: await can(TREASURER), pastor: await can(PASTOR) };
    fact('can after the mark', after);
    for (const c of Object.values(after)) expect([c.edit, c.request_edit]).toEqual([false, false]);
    const asked = await call(request, TREASURER, 'POST', `submissions/${id}/edit-requests`, { reason: 'A figure to correct.' });
    fact('POST edit-requests', { status: asked.status, error: asked.body?.error });
    expect([asked.status, asked.body?.error?.code]).toEqual([409, 'period_audited']);
    for (const who of [TREASURER, PASTOR]) {
      const s = await open(browser, request, who, `/reports/${id}`);
      await expect(s.page.locator('[data-paper-pages]').first()).toBeAttached();
      // The history's "edit" rows open old changes; no button starts one.
      await expect(s.page.getByRole('button', { name: /edit (this|the)|edit report|ask to/i })).toHaveCount(0);
      await expect(button(s.page, 'Send back')).toHaveCount(0);
      await done(s);
    }
    const all = (await call(request, TREASURER, 'GET', 'submissions?per_page=100')).body.data.filter((x: any) => x.form_key === 'church_weekly' && x.period.ends_on?.startsWith('2026-11'));
    const mine = (await call(request, TREASURER, 'GET', 'my/forms')).body.data;
    fact('November weeks', all.map((x: any) => `${x.period.ends_on} ${x.status}`));
    fact('my forms', mine.map((i: any) => `${i.period.ends_on} ${i.display_status} closed=${i.closed}`));
  });

  test('13. a row added to a saved cash book joins the rows already there, and a removed middle row leaves the others', async ({ browser, request }) => {
    const made = await call(request, TREASURER, 'POST', 'forms/church_weekly/periods/71/draft', {});
    const id = made.body.submission.id;
    const read = async () => (await call(request, TREASURER, 'GET', `submissions/${id}`)).body.submission;
    // The row ids are left out of the comparisons: rows stored before L335 get theirs on the first save.
    const rowsOf = (sub: any) => Object.entries(sub.answers.cash_book ?? {}).filter(([k]) => k !== '_totals').map(([, { _row, ...row }]: [string, any]) => row as any);
    const money = (r: any) => Object.entries(r).filter(([k]) => /^(fund|local)_/.test(k)).reduce((sum, [, v]) => sum + Number(v ?? 0), 0);
    const log = async (step: string) => {
      const sub = await read();
      const rows = rowsOf(sub);
      fact(step, {
        submission: id,
        rows: rows.map((r) => ({ giver: r.giver?.name ?? 'loose', receipt_no: r.receipt_no ?? null, fund_tithe: r.fund_tithe ?? null, fund_sabbath_school: r.fund_sabbath_school ?? null, receipt_total: r.receipt_total ?? null })),
        totals: sub.answers.cash_book._totals,
      });
      return { rows, totals: sub.answers.cash_book._totals };
    };
    /** A row's total is the sum of its own money cells, and the table's total the sum of the rows. */
    const added = ({ rows, totals }: { rows: any[]; totals: any }) => {
      expect(rows.map((r) => Number(r.receipt_total ?? 0)), 'receipt totals, row by row').toEqual(rows.map(money));
      expect(Number(totals.receipt_total)).toBe(rows.reduce((sum, r) => sum + money(r), 0));
    };

    const start = await log('1. GET before');
    const before = start.rows;
    expect(before.length, 'a saved draft with a middle row').toBeGreaterThan(2);
    added(start);
    const receipt = Math.max(...before.map((r) => Number(r.receipt_no ?? 0))) + 1;
    // Someone not yet in the book.
    // A run that stopped half way has already added the 5,000 row: it goes on from there.
    const earlier = before.length > 3 ? before.find((r) => Number(r.fund_tithe) === 5000) : undefined;
    const giver: string = earlier?.giver.name ?? ['Nakato Sarah', 'Achieng Ruth', 'Ssemwogerere John'].find((n) => !before.some((r) => r.giver?.name === n))!;

    const s = await open(browser, request, TREASURER, `/forms/${id}`);
    const names = s.page.getByRole('button', { name: /^Name: / });
    const total = s.page.getByTestId('table-totals').filter({ visible: true }).first();
    await expect(names).toHaveCount(before.length);
    for (const row of before) await expect(s.page.getByRole('button', { name: `Name: ${row.giver.name}` }).first()).toBeVisible();
    fact('1. TOTAL row on screen', (await total.innerText()).replace(/\n/g, ' | '));

    if (!earlier) {
      await button(s.page, 'Add row').first().click();
      await expect(names).toHaveCount(before.length + 1);
      await names.last().click();
      await s.page.getByLabel('Search by name', { exact: true }).fill(giver);
      await s.page.getByRole('button', { name: new RegExp(`^${giver}`) }).last().click();
      await s.page.getByLabel('Receipt Number', { exact: true }).last().fill(String(receipt));
      await s.page.getByLabel('Tithe', { exact: true }).last().fill('5000');
      await expect.poll(async () => rowsOf(await read()).find((r) => Number(r.receipt_no) === receipt)?.fund_tithe, { timeout: SLOW }).toBe(5000);

      const after = await log('2. GET after adding a row');
      expect(after.rows.length).toBe(before.length + 1);
      // What was there stays.
      expect(after.rows.slice(0, before.length)).toEqual(before);
      added(after);

      await s.page.reload({ waitUntil: 'domcontentloaded' });
      await expect(names).toHaveCount(after.rows.length);
      await s.page.getByText('Total No. of Participants').first().waitFor();
      fact('2. TOTAL row on screen', (await total.innerText()).replace(/\n/g, ' | '));
      for (const [width, scheme] of [[1440, 'light'], [1440, 'dark'], [390, 'light'], [390, 'dark']] as const) {
        await s.page.setViewportSize({ width, height: width === 1440 ? 1300 : 1600 });
        await s.page.emulateMedia({ colorScheme: scheme });
        await s.page.waitForTimeout(1200);
        // A phone shows one step at a time: the cash book is the second.
        if (width === 390) await button(s.page, /Next: Cash book/).click({ timeout: 5000 }).catch(() => undefined);
        await expect(s.page.getByText(giver).filter({ visible: true }).first()).toBeVisible();
        await s.page.screenshot({ path: path.join(OUT, `real-cashbook-add-row-${width}-${scheme}.png`) });
      }
      await s.page.setViewportSize({ width: 1440, height: 1300 });
      await s.page.emulateMedia({ colorScheme: 'light' });

    }
    const after = earlier ? start : await log('2. GET (again)');
    // The middle row: its typed cells are cleared (the name cell has no way to be emptied), then it is removed.
    await expect(names).toHaveCount(after.rows.length);
    await s.page.getByLabel('Receipt Number', { exact: true }).nth(1).fill('');
    // Focus first: the field drops its thousand separators on focus, which would lose the selection `fill` makes.
    const tithe = s.page.getByLabel('Tithe', { exact: true }).nth(1);
    await tithe.focus();
    await expect(tithe).toHaveValue(/^\d*$/);
    await tithe.fill('');
    await expect.poll(async () => { const r = rowsOf(await read())[1]; return [r?.receipt_no ?? null, r?.fund_tithe ?? null]; }, { timeout: SLOW }).toEqual([null, null]);
    const cleared = await log('3a. GET after clearing row 2');
    added(cleared);
    for (const i of [0, 2, 3]) expect(cleared.rows[i], `row ${i + 1}`).toEqual(after.rows[i]);

    await button(s.page, 'Remove row 2').first().click();
    await expect(names).toHaveCount(after.rows.length - 1);
    await expect.poll(async () => rowsOf(await read()).length, { timeout: SLOW }).toBe(after.rows.length - 1);
    const removed = await log('3b. GET after removing row 2');
    expect(removed.rows).toEqual(after.rows.filter((_, i) => i !== 1));
    added(removed);
    await s.page.reload({ waitUntil: 'domcontentloaded' });
    await expect(names).toHaveCount(removed.rows.length);
    fact('3. TOTAL row on screen', (await total.innerText()).replace(/\n/g, ' | '));
    await done(s);
  });

  test('14. the district monthly report saves once for each thing typed (L331)', async ({ browser, request }) => {
    const mine = (await call(request, PASTOR, 'GET', 'my/forms')).body.data as { form: { key: string }; period: { id: number }; submission_id: number | null; display_status: string }[];
    const item = mine.find((i) => i.form.key === 'district_monthly' && !['submitted', 'late_submitted'].includes(i.display_status))!;
    const id = item.submission_id ?? (await call(request, PASTOR, 'POST', `forms/district_monthly/periods/${item.period.id}/draft`, {})).body.submission.id;
    const read = async () => (await call(request, PASTOR, 'GET', `submissions/${id}`)).body.submission;

    const s = await open(browser, request, PASTOR, `/forms/${id}`);
    const writes: string[][] = [];
    s.page.on('request', (r) => { if (r.url().startsWith(API) && r.method() === 'PUT') writes.push(r.postDataJSON()?.changed_paths); });
    const submitted = s.page.getByLabel('Number of churches that submitted monthly financial reports', { exact: true });
    await submitted.waitFor();
    await s.page.waitForTimeout(8000);
    fact('writes on opening', writes);
    writes.length = 0;

    // A new figure each run, so there is always something to save. The organised churches come from the register.
    const before = (await read()).answers;
    const count = (Number(before.e?.e_submitted ?? 0) % 3) + 1;
    const organised = Number(before.a?.a_organised_churches ?? 0);
    await submitted.fill(String(count));
    await expect.poll(async () => (await read()).answers.e?.e_not_submitted, { timeout: SLOW }).toBe(organised - count);
    await s.page.waitForTimeout(15_000);
    fact('writes after section E', writes);
    expect(writes).toHaveLength(1);
    writes.length = 0;

    const visits = s.page.getByLabel('Churches visited during the month', { exact: true });
    await visits.fill(String(Number(before.b?.b1 ?? 0) % 9 + 1));
    await expect.poll(async () => (await read()).answers.b?.b1, { timeout: SLOW }).toBe(Number(before.b?.b1 ?? 0) % 9 + 1);
    await s.page.waitForTimeout(15_000);
    fact('writes after section B', writes);
    expect(writes).toHaveLength(1);
    await expect(s.page.getByText('Saved · synced').filter({ visible: true }).first()).toBeVisible();
    const after = await read();
    writes.length = 0;
    // L332: a row added and left blank is nothing to save.
    await button(s.page, 'Add row').first().click();
    await s.page.waitForTimeout(5000);
    fact('writes after Add row', writes);
    expect(writes).toHaveLength(0);
    fact('GET', { submission: id, answers_version: after.answers_version, a_organised_churches: after.answers.a?.a_organised_churches, e_submitted: after.answers.e?.e_submitted, e_not_submitted: after.answers.e?.e_not_submitted });
    await done(s);
  });

  test('15. the district stewardship report, whole district, saves once for each edit (L334)', async ({ browser, request }) => {
    const mine = (await call(request, PASTOR, 'GET', 'my/forms')).body.data as { form: { key: string }; period: { id: number }; submission_id: number | null; display_status: string }[];
    const item = mine.find((i) => i.form.key === 'stewardship_q' && !['submitted', 'late_submitted'].includes(i.display_status))!;
    const id = item.submission_id ?? (await call(request, PASTOR, 'POST', `forms/stewardship_q/periods/${item.period.id}/draft`, {})).body.submission.id;
    const read = async () => (await call(request, PASTOR, 'GET', `submissions/${id}`)).body.submission;
    const district = async () => (await read()).answers.church?._district ?? {};

    const s = await open(browser, request, PASTOR, `/forms/${id}`);
    const writes: string[][] = [];
    s.page.on('request', (r) => { if (r.url().startsWith(API) && r.method() === 'PUT') writes.push(r.postDataJSON()?.changed_paths); });
    const members = s.page.getByLabel('Total Membership', { exact: true }).first();
    await members.waitFor();
    await s.page.getByText('Whole district', { exact: true }).click();
    await s.page.waitForTimeout(8000);
    fact('writes on opening', writes);
    expect(writes).toHaveLength(0);

    const step = async (name: string, type: () => Promise<void>, stored: () => Promise<unknown>, want: unknown) => {
      writes.length = 0;
      await type();
      await expect.poll(stored, { timeout: SLOW }).toBe(want);
      await s.page.waitForTimeout(12_000);
      fact(`writes after ${name}`, writes);
      expect(writes).toHaveLength(1);
    };
    const total = (Number((await district()).head?.total_membership ?? 100) % 100) + 101;
    await step('total membership', () => members.fill(String(total)), async () => (await district()).head?.total_membership, total);
    const paying = (Number((await district()).head?.tithe_participants ?? 0) % 50) + 1;
    await step('tithe participants', () => s.page.getByLabel('Membership Participating in Returning Tithe', { exact: true }).first().fill(String(paying)),
      async () => (await district()).head?.tithe_participants, paying);
    expect(writes[0]).toEqual(['church._district.head.tithe_participants']);
    const note = `Checked ${total}`;
    await step('challenges', () => s.page.getByLabel('What Challenges do you face in this ministry?', { exact: true }).first().fill(`${note} `),
      // L335: a draft keeps text as typed.
      async () => (await district()).questions?.challenges, `${note} `);
    await expect(s.page.getByText('Saved · synced').filter({ visible: true }).first()).toBeVisible();
    const after = await read();
    fact('GET', { submission: id, answers_version: after.answers_version, district: after.answers.church?._district?.head });
    await done(s);
  });

  test('16. two people on one cash book: a removed row stays removed and the other\'s typing lands on its own row (L335)', async ({ browser, request }) => {
    // The second person is the assistant treasurer of the same church (D63).
    const other = TREASURER_2;
    const id = (await call(request, TREASURER, 'POST', 'forms/church_weekly/periods/71/draft', {})).body.submission.id;
    const read = async () => (await call(request, TREASURER, 'GET', `submissions/${id}`)).body.submission;
    const rowsIn = (sub: any) => Object.entries(sub.answers.cash_book ?? {}).filter(([k]) => k !== '_totals').map(([, row]) => row as any);
    const book = async () => rowsIn(await read());
    const brief = (rows: any[]) => rows.map((r) => [r._row, r.giver?.name ?? 'loose', r.fund_tithe ?? null]);

    // Four named rows to start from.
    let sub = await read();
    const rows = rowsIn(sub);
    const missing = ['Akello Grace', 'Bosa Peter', 'Cato John', 'Daka Mary'].slice(0, Math.max(0, 4 - rows.length));
    if (missing.length > 0) {
      const added = missing.map((name, i) => ({ _row: `t16${String(Date.now() % 1_000_000).padStart(6, '0')}${i}`, giver: { ...rows[0]?.giver, name }, fund_tithe: 1000 }));
      const put = await call(request, TREASURER, 'PUT', `submissions/${id}`, {
        answers: { ...sub.answers, cash_book: [...rows, ...added] }, changed_paths: added.map((r) => `cash_book.~${r._row}`), base_version: sub.answers_version, form_version: sub.form_version,
      });
      expect(put.status).toBe(200);
    }
    const before = await book();
    fact('16. before', brief(before));

    const a = await open(browser, request, TREASURER, `/forms/${id}`);
    const b = await open(browser, request, other, `/forms/${id}`);
    const tithe = (s: Session, i: number) => s.page.getByLabel('Tithe', { exact: true }).nth(i);
    const type = async (s: Session, i: number, value: string) => {
      await tithe(s, i).focus();
      await expect(tithe(s, i)).toHaveValue(/^\d*$/);
      await tithe(s, i).fill(value);
    };
    for (const s of [a, b]) await expect(s.page.getByRole('button', { name: /^Name: / })).toHaveCount(before.length);
    const puts: { who: string; paths: string[] }[] = [];
    for (const [who, s] of [['A', a], ['B', b]] as const) s.page.on('request', (r) => { if (r.url().startsWith(API) && r.method() === 'PUT') puts.push({ who, paths: r.postDataJSON()?.changed_paths }); });

    // A removes the second row while B types in the third.
    const value = (Number(before[2].fund_tithe ?? 0) % 9000) + 100;
    await button(a.page, 'Remove row 2').first().click();
    await type(b, 2, String(value));
    await expect.poll(async () => { const now = await book(); return [now.some((r) => r._row === before[1]._row), now.find((r) => r._row === before[2]._row)?.fund_tithe]; }, { timeout: SLOW }).toEqual([false, value]);
    await tithe(b, 2).blur();
    const after = await book();
    fact('16. after', brief(after));
    expect(after.map((r) => r._row)).toEqual(before.filter((_, i) => i !== 1).map((r) => r._row));
    for (const s of [a, b]) {
      await expect(s.page.getByRole('button', { name: /^Name: / })).toHaveCount(after.length, { timeout: SLOW });
      // Each screen has the other's figure before the next step.
      await expect.poll(async () => (await tithe(s, 1).inputValue()).replace(/,/g, ''), { timeout: SLOW }).toBe(String(value));
    }

    // B types in a row A removes before B has seen the removal: B is asked, and nothing is sent for the row until then.
    const gone = after[1];
    await button(a.page, 'Remove row 2').first().click();
    await type(b, 1, String((Number(gone.fund_tithe ?? 0) % 9000) + 200));
    const dialog = b.page.getByText('Restore my row').filter({ visible: true }).first();
    await expect(dialog).toBeVisible({ timeout: SLOW });
    await expect.poll(async () => (await book()).length, { timeout: SLOW }).toBe(after.length - 1);
    await shots(b.page, 'conflict-dialog');
    // The backdrop lies under the panel; Escape closes the dialog as a tap beside it does.
    await b.page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
    await expect(b.page.getByText(/Changes waiting for your choice/).filter({ visible: true }).first()).toBeVisible();
    // L336: the save state says what waits, not that the save failed.
    await expect(b.page.getByText('Waiting for your choice').filter({ visible: true }).first()).toBeVisible();
    await expect(b.page.getByText('Not saved — tap to retry')).toHaveCount(0);
    await shots(b.page, 'conflict-banner');
    await b.page.waitForTimeout(17_000);
    expect((await book()).some((r) => r._row === gone._row), 'not sent before the choice').toBe(false);
    await button(b.page, 'Choose now').filter({ visible: true }).first().click();
    await b.page.getByText('Leave it removed').filter({ visible: true }).first().click();
    await button(b.page, 'Keep my choices').click();
    await expect(b.page.getByRole('button', { name: /^Name: / })).toHaveCount(after.length - 1, { timeout: SLOW });
    await b.page.waitForTimeout(8000);
    const end = await book();
    fact('16. end', brief(end));
    fact('16. writes', puts);
    expect(end.map((r) => r._row)).toEqual(after.filter((r) => r._row !== gone._row).map((r) => r._row));
    await done(a);
    await done(b);
  });
});
