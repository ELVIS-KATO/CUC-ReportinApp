/**
 * Web start-up time (L24), phase 3 measurements. Run from app/ against a served production export:
 *   EXPO_PUBLIC_GALLERY=1 npx expo export --platform web --clear     (or without the flag, for the normal build)
 *   npx serve -s dist -l 8123                                          (any free port; stop it afterwards)
 *   node scripts/measure-startup.cjs http://127.0.0.1:8123
 * Prints the median of six runs for: no throttling, slow phone and link (cold, empty cache) and the same warm
 * (second visit in the same browser context, HTTP cache kept).
 */
const { chromium } = require('@playwright/test');
let CONFIG;
let USER;
const API = 'http://api.test/api/v1';
async function run(profile) {
  ({ CONFIG, USER } = await import('../e2e/p2-mocks.ts'));
  const browser = await chromium.launch();
  const out = [];
  for (let i = 0; i < 6; i++) {
    const ctx = await browser.newContext({ viewport: { width: 390, height: 844 } });
    await ctx.addInitScript((api) => { localStorage.setItem('api_base', api); localStorage.setItem('auth.token', 't'); }, API);
    const page = await ctx.newPage();
    await page.route(`${API}/**`, (route) => {
      const cors = { 'access-control-allow-origin': '*', 'access-control-allow-headers': '*' };
      if (route.request().method() === 'OPTIONS') return route.fulfill({ status: 204, headers: cors });
      const p = new URL(route.request().url()).pathname.replace('/api/v1/', '');
      const body = p === 'me' ? { user: { ...USER, name: 'Paul Pastor', roles: ['district_pastor'], permissions: ['reports.fill.district'] } } : p === 'config' ? CONFIG : p.startsWith('i18n/') ? { locale: 'en', version: 'v-test-1', app: {}, term: {} } : { data: [], unread: 0 };
      route.fulfill({ status: 200, headers: cors, contentType: 'application/json', body: JSON.stringify(body) });
    });
    if (profile.cpu) {
      const c = await ctx.newCDPSession(page);
      await c.send('Emulation.setCPUThrottlingRate', { rate: profile.cpu });
      if (profile.net) await c.send('Network.emulateNetworkConditions', { offline: false, latency: profile.net.lat, downloadThroughput: profile.net.down, uploadThroughput: profile.net.up });
    }
    if (profile.warm) {
      await page.goto(process.argv[2] + '/dashboard');
      await page.getByText(/Welcome, Paul Pastor/).waitFor({ timeout: 120000 });
    }
    const t0 = Date.now();
    await page.goto(process.argv[2] + '/dashboard', { waitUntil: 'commit' });
    await page.getByText(/Welcome, Paul Pastor/).waitFor({ timeout: 120000 });
    const interactive = Date.now() - t0;
    const nav = await page.evaluate(() => { const n = performance.getEntriesByType('navigation')[0]; const fcp = performance.getEntriesByName('first-contentful-paint')[0]; return { dcl: Math.round(n.domContentLoadedEventEnd), load: Math.round(n.loadEventEnd), fcp: fcp ? Math.round(fcp.startTime) : null, transfer: performance.getEntriesByType('resource').reduce((s, r) => s + (r.transferSize || 0), 0) }; });
    out.push({ interactive, ...nav });
    await ctx.close();
  }
  await browser.close();
  const med = (k) => out.map((o) => o[k]).sort((a, b) => a - b)[Math.floor(out.length / 2)];
  console.log(profile.name, 'median ms: FCP', med('fcp'), 'DCL', med('dcl'), 'load', med('load'), 'welcome visible', med('interactive'), 'transfer(KB)', Math.round(med('transfer') / 1024), 'runs', JSON.stringify(out.map((o) => o.interactive)));
}
(async () => {
  await run({ name: 'no throttle' });
  await run({ name: 'CPU 4x + 1.6 Mbps/150 ms (slow 4G), cold', cpu: 4, net: { lat: 150, down: 200 * 1024, up: 100 * 1024 } });
  await run({ name: 'CPU 4x + 1.6 Mbps/150 ms (slow 4G), warm', cpu: 4, warm: true, net: { lat: 150, down: 200 * 1024, up: 100 * 1024 } });
})();
