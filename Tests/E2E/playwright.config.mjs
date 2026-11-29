import { defineConfig } from '@playwright/test';

// End-to-end tests of the extension. They need a running TYPO3 with the extension in E2E mode and the fake API
// (fake-api/server.mjs); `just e2e` in the dev environment and the CI job (.github/workflows/e2e.yml) set both up.
//   E2E_BASE_URL   TYPO3 under test (default http://localhost:8093)
//   E2E_FAKE_API   the fake API's http port, for the specs' control calls (default http://localhost:9411)
//   FAKE_TLS_PORT  the fake API's https port the browser is mapped to (default 9412)
//   E2E_CLI        command that runs the TYPO3 console, e.g. "docker compose exec -T php vendor/bin/typo3"
const tlsPort = process.env.FAKE_TLS_PORT || '9412';

// The production host names the extension allows for media, API links and storage resolve to the fake's https port.
export const BROWSER_ARGS = [`--host-resolver-rules=MAP *.videooptimizer.eu:443 127.0.0.1:${tlsPort}, MAP videooptimizer.eu:443 127.0.0.1:${tlsPort}, MAP object-storage.scale.sc:443 127.0.0.1:${tlsPort}`];

export default defineConfig({
  testDir: './specs',
  // One TYPO3 instance, one fake API: the specs share state, so they run one after the other.
  workers: 1,
  fullyParallel: false,
  retries: process.env.CI ? 1 : 0,
  timeout: 60_000,
  expect: { timeout: 10_000 },
  reporter: process.env.CI ? [['list'], ['html', { open: 'never' }]] : [['list']],
  globalSetup: './helpers/global-setup.mjs',
  globalTeardown: './helpers/global-teardown.mjs',
  outputDir: 'test-results',
  use: {
    baseURL: process.env.E2E_BASE_URL || 'http://localhost:8093',
    storageState: '.state/admin.json',
    viewport: { width: 1440, height: 900 },
    ignoreHTTPSErrors: true, // the fake API's self-signed certificate
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
  },
  projects: [{ name: 'chrome', use: { channel: 'chrome', launchOptions: { args: BROWSER_ARGS } } }],
});
