import { expect, test, type Page } from '@playwright/test';
import path from 'node:path';

import { ADMIN, CHURCH_META, CHURCHES, CONFIG, HISTORY, HISTORY_CANCELLED, MOVE_CANCEL, MOVE_PREVIEW, MOVE_REFUSED, ORG, REGISTRATION, RETIRE_BLOCKED, TERM_EN, TREE, TYPES } from './p2b-mocks';

/**
 * Phase 2B screenshots with a mocked API (no backend needed). Skipped in the default e2e run.
 *   P2_SHOTS=1 E2E_BASE_URL=http://127.0.0.1:8099 npx playwright test e2e/p2b-shots.spec.ts --project=desktop
 * Serve an `expo export --platform web` build at E2E_BASE_URL. Output: P2B_SHOTS_DIR (default design/p2b).
 */
const ENABLED = !!process.env.P2_SHOTS;
const OUT = process.env.P2B_SHOTS_DIR ?? path.resolve(__dirname, '../../design/p2b');
const API = 'http://api.test/api/v1';
const VIEWS = [{ size: '1440', width: 1440, height: 1000 }, { size: '390', width: 390, height: 1500 }];
const SCHEMES = ['light', 'dark'] as const;

async function mockApi(page: Page, signedIn = true) {
  page.on('pageerror', (e) => console.log('PAGEERROR', e.message));
  page.on('console', (m) => { if (m.type() === 'error') console.log('CONSOLE', m.text().slice(0, 300)); });
  await page.context().addInitScript(([api, signed]) => {
    window.localStorage.setItem('api_base', api as string);
    if (signed) window.localStorage.setItem('auth.token', 'test-token');
    window.localStorage.setItem('cuc_pref_theme', 'system');
  }, [API, signedIn] as const);
  await page.route(`${API}/**`, async (route) => {
    const req = route.request();
    const cors = { 'access-control-allow-origin': '*', 'access-control-allow-headers': '*', 'access-control-allow-methods': '*' };
    if (req.method() === 'OPTIONS') return route.fulfill({ status: 204, headers: cors });
    const url = new URL(req.url());
    const p = url.pathname.replace('/api/v1/', '');
    const json = (body: unknown, status = 200) => route.fulfill({ status, headers: cors, contentType: 'application/json', body: JSON.stringify(body) });
    if (p === 'me') return json({ user: ADMIN });
    if (p === 'config') return json(CONFIG);
    if (p.startsWith('i18n/')) return json({ locale: p.slice(5), version: 'v-test-1', app: {}, term: p === 'i18n/en' ? TERM_EN : {} });
    if (p === 'admin/structure/tree') {
      const q = url.searchParams.get('search')?.toLowerCase();
      if (q) {
        const zones = TREE.zones.map((z) => ({ ...z, districts: z.districts.map((d) => ({ ...d, churches: (d.churches as { name: string }[]).filter((c) => c.name.toLowerCase().includes(q)) })).filter((d) => d.churches.length > 0) })).filter((z) => z.districts.length > 0);
        return json({ ...TREE, zones });
      }
      return json(TREE);
    }
    if (p === 'admin/structure/types') return json({ data: TYPES.filter((t) => t.level === (url.searchParams.get('level') ?? t.level)) });
    if (p.endsWith('/history')) return json(p.includes('/churches/103/') ? HISTORY_CANCELLED : HISTORY);
    if (p.endsWith('/move/preview')) {
      const body = (req.postDataJSON() ?? {}) as { district_id?: number };
      return json(body.district_id === 12 ? MOVE_REFUSED : p.includes('/churches/101/') ? MOVE_CANCEL : MOVE_PREVIEW);
    }
    if (p === 'directory/registration') return json(REGISTRATION);
    if (p === 'churches') return json({ data: CHURCHES, meta: CHURCH_META });
    if (p.endsWith('/retire/preview')) return json(RETIRE_BLOCKED);
    if (p === 'directory/org') return json(ORG);
    if (p === 'admin/overview') return json({ attention: {}, users: {}, teams: {}, reference: {}, forms: {}, system: {} });
    if (req.method() === 'GET') return json({ data: [], meta: { last_page: 1, total: 0 }, count: 0 });
    return json({});
  });
}

async function shoot(page: Page, route: string, name: string, ready: string | RegExp, prep?: (p: Page) => Promise<void>, tall = false) {
  for (const scheme of SCHEMES) {
    for (const v of VIEWS) {
      await page.setViewportSize({ width: v.width, height: tall ? 1500 : v.height });
      await page.emulateMedia({ colorScheme: scheme });
      await page.goto(route, { waitUntil: 'load' });
      try {
        await expect(page.getByText(ready).first()).toBeVisible({ timeout: 90_000 });
        if (prep) await prep(page);
      } catch (e) {
        await page.screenshot({ path: path.join(OUT, `FAILED_${name}_${v.size}_${scheme}.png`) }).catch(() => undefined);
        throw e;
      }
      await page.waitForTimeout(800);
      await page.screenshot({ path: path.join(OUT, `${name}_${v.size}_${scheme}.png`) });
    }
  }
}

const selectKasubi = async (p: Page) => {
  const wide = (p.viewportSize()?.width ?? 0) >= 900;
  if (wide) {
    await p.getByRole('button', { name: 'Open Makerere' }).click();
    await p.getByRole('button', { name: /^Kasubi Church, Church/ }).first().click();
  } else {
    await p.getByRole('button', { name: /^Central Zone, Zone/ }).click();
    await p.getByRole('button', { name: /^Makerere, District/ }).first().click();
    await p.getByRole('button', { name: /^Kasubi Church, Church/ }).click();
  }
  await expect(p.getByRole('button', { name: 'Move', exact: true })).toBeVisible();
};

/** Opens a church of Makerere in the tree (wide: expand the district; phone: drill down). */
const selectChurch = (name: RegExp) => async (p: Page) => {
  const wide = (p.viewportSize()?.width ?? 0) >= 900;
  if (wide) {
    await p.getByRole('button', { name: 'Open Makerere' }).click();
    await p.getByRole('button', { name }).first().click();
  } else {
    await p.getByRole('button', { name: /^Central Zone, Zone/ }).click();
    await p.getByRole('button', { name: /^Makerere, District/ }).first().click();
    await p.getByRole('button', { name }).first().click();
  }
  await expect(p.getByRole('button', { name: 'History', exact: true })).toBeVisible();
};

const openMove = async (p: Page) => {
  await p.getByRole('button', { name: 'Move', exact: true }).click();
  await expect(p.getByText(/Choose where it goes/)).toBeVisible();
};

test.describe('p2b screenshots', () => {
  test.skip(!ENABLED, 'set P2_SHOTS=1 to take the phase 2B screenshots');
  test.setTimeout(900_000);

  test('structure', async ({ page }) => {
    await mockApi(page);
    await shoot(page, '/admin/structure', 'structure-tree', /Zones and the station/);
    await shoot(page, '/admin/structure', 'structure-detail', /Zones and the station/, async (p) => { await selectKasubi(p); });
    await shoot(page, '/admin/structure', 'structure-search', /Zones and the station/, async (p) => {
      await p.getByPlaceholder('Search by name or code').fill('kasubi');
      await p.waitForTimeout(1200);
    });
    await shoot(page, '/admin/structure', 'structure-move-preview', /Zones and the station/, async (p) => {
      await selectKasubi(p);
      await p.getByRole('button', { name: 'Move', exact: true }).click();
      await p.getByRole('button', { name: /Choose district/i }).click();
      await p.getByRole('button', { name: 'Mengo' }).last().click();
      await p.getByRole('button', { name: 'Preview', exact: true }).click();
      await expect(p.getByText(/The move takes effect at once/)).toBeVisible();
    });
    await shoot(page, '/admin/structure', 'structure-history', /Zones and the station/, async (p) => {
      await selectKasubi(p);
      await p.getByRole('button', { name: 'History', exact: true }).click();
      await expect(p.getByText('Where it has been')).toBeVisible();
    });
    await shoot(page, '/admin/structure', 'structure-retire-blocked', /Zones and the station/, async (p) => {
      const wide = (p.viewportSize()?.width ?? 0) >= 900;
      if (wide) await p.getByRole('button', { name: /^Makerere, District/ }).first().click();
      else { await p.getByRole('button', { name: /^Central Zone, Zone/ }).click(); await p.getByRole('button', { name: 'Details of Makerere' }).click(); }
      await p.getByRole('button', { name: 'Retire', exact: true }).click();
      await p.getByRole('button', { name: 'Preview', exact: true }).click();
      await expect(p.getByText(/items under it are still listed/).first()).toBeVisible();
    });
    await shoot(page, '/admin/structure?tab=types', 'structure-types', /Church types/);
  });

  test('structure dialogs', async ({ page }) => {
    await mockApi(page);
    // The console searched for a church: the move targets must still list the other districts (B1).
    await shoot(page, '/admin/structure', 'structure-move-after-search', /Zones and the station/, async (p) => {
      await p.getByPlaceholder('Search by name or code').fill('kasubi');
      await p.waitForTimeout(1200);
      if ((p.viewportSize()?.width ?? 0) >= 900) await p.getByRole('button', { name: /^Kasubi Church, Church/ }).first().click();
      else {
        await p.getByRole('button', { name: /^Central Zone, Zone/ }).click();
        await p.getByRole('button', { name: /^Makerere, District/ }).first().click();
        await p.getByRole('button', { name: /^Kasubi Church, Church/ }).first().click();
      }
      await openMove(p);
      await p.getByRole('button', { name: /Choose district/i }).click();
      await expect(p.getByRole('button', { name: 'Mengo' }).last()).toBeVisible();
    });
    await shoot(page, '/admin/structure', 'structure-move-refusal', /Zones and the station/, async (p) => {
      await selectChurch(/^Kasubi Church, Church/)(p);
      await openMove(p);
      await p.getByRole('button', { name: /Central Zone/ }).last().click();
      await p.getByRole('button', { name: 'Kampala Station' }).last().click();
      await p.getByRole('button', { name: /Choose district/i }).click();
      await p.getByRole('button', { name: 'Rubaga' }).last().click();
      await p.getByRole('button', { name: 'Preview', exact: true }).click();
      await expect(p.getByText(/That date is too early/).first()).toBeVisible();
    });
    await shoot(page, '/admin/structure', 'structure-move-pending-list', /Zones and the station/, async (p) => {
      await selectChurch(/^Wandegeya Company, Church/)(p);
      await openMove(p);
      await p.getByRole('button', { name: /Choose district/i }).click();
      await expect(p.getByRole('button', { name: /keep here/ })).toBeVisible();
    });
    await shoot(page, '/admin/structure', 'structure-move-pending-cancel', /Zones and the station/, async (p) => {
      await selectChurch(/^Wandegeya Company, Church/)(p);
      await openMove(p);
      await p.getByRole('button', { name: /Choose district/i }).click();
      await p.getByRole('button', { name: /keep here/ }).click();
      await p.getByRole('button', { name: 'Preview', exact: true }).click();
      await expect(p.getByText(/Cancels the pending move to Mengo on 2027-01-05/).first()).toBeVisible();
      await expect(p.getByRole('button', { name: 'Cancel the move' })).toBeVisible();
    });
    await shoot(page, '/admin/structure', 'structure-restore', /Zones and the station/, async (p) => {
      await selectChurch(/^Old Mulago Branch, Church/)(p);
      await p.getByRole('button', { name: 'Restore', exact: true }).click();
      await expect(p.getByText(/appears in lists again/)).toBeVisible();
    });
    const openMengoCentral = async (p: Page) => {
      const wide = (p.viewportSize()?.width ?? 0) >= 900;
      if (wide) { await p.getByRole('button', { name: 'Open Mengo' }).click(); await p.getByRole('button', { name: /^Mengo Central, Church/ }).first().click(); }
      else {
        await p.getByRole('button', { name: /^Central Zone, Zone/ }).click();
        await p.getByRole('button', { name: /^Mengo, District/ }).first().click();
        await p.getByRole('button', { name: /^Mengo Central, Church/ }).first().click();
      }
    };
    await shoot(page, '/admin/structure', 'structure-retires-later', /Zones and the station/, async (p) => {
      await openMengoCentral(p);
      await expect(p.getByText('Retires on 2027-03-31').first()).toBeVisible();
      await expect(p.getByRole('button', { name: 'Cancel retirement', exact: true })).toBeVisible();
      await p.getByRole('button', { name: 'Cancel retirement', exact: true }).scrollIntoViewIfNeeded();
    });
    await shoot(page, '/admin/structure', 'structure-cancel-retirement', /Zones and the station/, async (p) => {
      await openMengoCentral(p);
      await p.getByRole('button', { name: 'Cancel retirement', exact: true }).click();
      await expect(p.getByText(/It is due to retire on 2027-03-31/)).toBeVisible();
    });
    await shoot(page, '/admin/structure', 'structure-history-retire-cancelled', /Zones and the station/, async (p) => {
      await openMengoCentral(p);
      await p.getByRole('button', { name: 'History', exact: true }).click();
      await expect(p.getByText('Retirement cancelled')).toBeVisible();
    });
    await shoot(page, '/admin/structure?tab=types', 'structure-types-retire-confirm', /Church types/, async (p) => {
      await p.getByRole('button', { name: 'Retire', exact: true }).first().click();
      await expect(p.getByText(/is no longer offered for new records/)).toBeVisible();
    });
  });

  test('registration and churches register', async ({ page }) => {
    await mockApi(page, false);
    const positions: [string, RegExp][] = [
      ['district-pastor', /District Pastor/], ['associate', /Associate Pastor/], ['treasurer', /^Church Treasurer/], ['assistant-treasurer', /^Assistant Treasurer/],
    ];
    for (const [name, label] of positions) {
      await shoot(page, '/register', `register-${name}`, /Register|Your position/i, async (p) => {
        await p.getByRole('radio', { name: label }).click();
        await p.getByRole('button', { name: 'Central Zone' }).click();
        await p.getByRole('button', { name: 'Makerere' }).click();
        await p.waitForTimeout(300);
      }, true);
    }
  });

  test('churches register type picker', async ({ page }) => {
    await mockApi(page);
    await shoot(page, '/churches', 'churches-register', /Church register|Churches/i, async (p) => {
      await p.getByRole('button', { name: 'Central Zone' }).first().click();
      await p.getByRole('button', { name: 'Makerere' }).first().click();
      await expect(p.getByText('Kasubi Church').first()).toBeVisible();
    });
    await shoot(page, '/churches', 'churches-type-picker', /Church register|Churches/i, async (p) => {
      await p.getByRole('button', { name: 'Central Zone' }).first().click();
      await p.getByRole('button', { name: 'Makerere' }).first().click();
      await p.getByText('Kasubi Church').first().click();
      await p.getByRole('button', { name: /Organized church/ }).last().click();
      await expect(p.getByRole('button', { name: /Company/ }).last()).toBeVisible();
    });
  });
});
