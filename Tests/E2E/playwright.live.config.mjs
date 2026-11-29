import { defineConfig } from '@playwright/test';

// Live smoke against the real VideoOptimizer API (nightly / on demand, only with the repository secret VO_E2E_TOKEN):
// TYPO3 runs WITHOUT the fake API and with that token. See live/live-smoke.spec.mjs.
export default defineConfig({
  testDir: './live',
  workers: 1,
  retries: 0,
  timeout: 12 * 60_000,
  reporter: [['list']],
  globalSetup: './live/global-setup.mjs',
  use: {
    baseURL: process.env.E2E_BASE_URL || 'http://localhost:8093',
    storageState: '.state/admin.json',
    viewport: { width: 1440, height: 900 },
    trace: 'retain-on-failure',
  },
  projects: [{ name: 'chrome', use: { channel: 'chrome' } }],
});
