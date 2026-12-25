import { defineConfig } from '@playwright/test';

// Runs the Expo web dev server (see npm script `e2e` / `e2e:server`) at
// E2E_BASE_URL against the API at E2E_API_BASE_URL.
const baseURL = process.env.E2E_BASE_URL ?? 'http://127.0.0.1:8082';

export default defineConfig({
  testDir: './e2e',
  timeout: 300_000,
  expect: { timeout: 15_000 },
  workers: 1,
  retries: 0,
  reporter: [['list']],
  use: {
    baseURL,
    // php artisan serve is single-threaded: bursts of app API calls queue
    // serially, so 15s is too tight under load. 30s covers the queue tail.
    actionTimeout: 30_000,
    // E2E_DSF=2 runs every project on a retina-like screen (device scale factor 2); the default is 1.
    deviceScaleFactor: Number(process.env.E2E_DSF ?? 1) || 1,
  },
  projects: [
    { name: 'desktop', use: { viewport: { width: 1280, height: 800 } } },
    { name: 'phone', use: { viewport: { width: 390, height: 844 } } },
  ],
});
