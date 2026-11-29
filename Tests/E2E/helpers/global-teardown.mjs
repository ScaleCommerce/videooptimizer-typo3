import { chromium } from '@playwright/test';
import { BROWSER_ARGS } from '../playwright.config.mjs';
import { setBackendLanguage, setColorScheme } from './typo3.mjs';

/** The specs switch the admin's backend language and color scheme: put them back (English, follow the system). */
export default async function globalTeardown(config) {
  const browser = await chromium.launch({ channel: 'chrome', args: BROWSER_ARGS });
  const context = await browser.newContext({ baseURL: config.projects[0].use.baseURL, storageState: '.state/admin.json', ignoreHTTPSErrors: true });
  const page = await context.newPage();
  page.setDefaultTimeout(15_000);
  try {
    await setBackendLanguage(page, 'default');
    await setColorScheme(page, 'auto');
  } catch (error) {
    // Restoring is a courtesy to whoever uses this backend next: never let it fail or hang the run.
    console.warn(`Could not restore the backend language/color scheme: ${error.message}`);
  } finally {
    await browser.close();
  }
}
