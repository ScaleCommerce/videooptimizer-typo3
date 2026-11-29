import { chromium } from '@playwright/test';
import fs from 'node:fs';
import { FAKE } from './fake.mjs';
import { BROWSER_ARGS } from '../playwright.config.mjs';

/**
 * Waits for the fake API, resets it and logs in as the backend admin (admin / admin: the dev environment's and
 * the CI instance's seeded user) once; the session is reused by all specs.
 */
export default async function globalSetup(config) {
  const base = config.projects[0].use.baseURL;
  for (let attempt = 0; ; attempt++) {
    try {
      await fetch(`${FAKE}/__fake/health`);
      break;
    } catch (error) {
      if (attempt > 30) {
        throw new Error(`The fake API is not reachable at ${FAKE}: start it with "node fake-api/server.mjs" (just e2e does).`);
      }
      await new Promise((resolve) => setTimeout(resolve, 500));
    }
  }
  await fetch(`${FAKE}/__fake/reset`, { method: 'POST' });

  fs.mkdirSync('.state', { recursive: true });
  const browser = await chromium.launch({ channel: 'chrome', args: BROWSER_ARGS });
  const page = await browser.newPage({ baseURL: base });
  await page.goto('/typo3/login');
  await page.fill('#t3-username', process.env.E2E_BE_USER || 'admin');
  await page.fill('#t3-password', process.env.E2E_BE_PASSWORD || 'admin');
  await page.click('button[type=submit]');
  await page.waitForURL(/typo3\/main/);
  // Fail fast: every spec writes only to the fake API, so make sure TYPO3 really talks to it (and not to the real one).
  const href = await page.locator('[data-moduleroute-identifier="system_videooptimizer"]').first().getAttribute('href');
  await page.goto(href);
  const text = await page.frameLocator('#typo3-contentIframe').locator('body').innerText();
  if (!text.includes('E2E Library')) {
    throw new Error('TYPO3 does not use the fake API (VO_E2E_API_BASE, Development context): refusing to run the specs.');
  }
  await page.context().storageState({ path: '.state/admin.json' });
  await browser.close();
}
