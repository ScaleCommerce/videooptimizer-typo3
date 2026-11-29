import { test, expect } from '@playwright/test';
import { fake, IDS } from '../helpers/fake.mjs';
import { openVideoOptimizer, RAW_KEY, setBackendLanguage, setColorScheme, watchErrors } from '../helpers/typo3.mjs';

/** The DocHeader's back button (first button of the bar). */
const back = async (frame, arrived = '[data-vo-list]') => {
  await frame.locator('.module-docheader a.btn').first().click();
  await frame.locator(arrived).first().waitFor();
};

// The module pages load without console errors and without raw translation keys, in English and German.
for (const [language, labels] of [
  ['default', { title: 'VideoOptimizer libraries', create: 'Create a new library', actions: 'Actions', details: 'Details' }],
  ['de', { title: 'VideoOptimizer-Bibliotheken', create: 'Neue Bibliothek anlegen', actions: 'Aktionen', details: 'Details' }],
]) {
  test.describe(`module smoke (${language})`, () => {
    test.beforeAll(async ({ browser }) => {
      const page = await (await browser.newContext({ storageState: '.state/admin.json' })).newPage();
      await setBackendLanguage(page, language);
      await page.context().close();
    });
    test.afterAll(async ({ browser }) => {
      const page = await (await browser.newContext({ storageState: '.state/admin.json' })).newPage();
      await setBackendLanguage(page, 'default');
      await page.context().close();
    });
    test.beforeEach(async () => {
      await fake.reset();
    });

    test('all pages of the module render cleanly', async ({ page }) => {
      const problems = watchErrors(page);
      await setColorScheme(page, 'light');
      const frame = await openVideoOptimizer(page);
      const visit = async (name) => {
        const text = await frame.locator('body').innerText();
        expect(text, `${name}: raw translation key`).not.toMatch(RAW_KEY);
        expect(text, `${name}: not empty`).not.toHaveLength(0);
      };

      await expect(frame.locator('h1')).toHaveText(labels.title);
      await expect(frame.getByRole('button', { name: labels.create })).toBeVisible();
      await visit('libraries');

      await frame.getByRole('link', { name: 'E2E Library', exact: true }).first().click();
      await expect(frame.locator('h1')).toContainText('E2E Library');
      await visit('videos');

      await frame.getByRole('link', { name: labels.details }).first().click();
      await expect(frame.locator('#vo-video-form')).toBeVisible();
      await visit('video details');
      await back(frame);

      await frame.locator('tbody tr').first().locator('.dropdown-toggle').click();
      await frame.locator('tbody tr').first().locator('a[href*="subtitles"]').click();
      await expect(frame.locator('#vo-sub-language, #vo-lang-code').first()).toBeVisible();
      await visit('subtitles');
      await back(frame);

      await frame.locator('tbody tr').first().locator('.dropdown-toggle').click();
      await frame.locator('tbody tr').first().locator('a[href*="thumbnail"]').click();
      await expect(frame.locator('img').first()).toBeVisible();
      await visit('thumbnail');

      expect(problems).toEqual([]);
    });

    test('library edit page renders', async ({ page }) => {
      const problems = watchErrors(page);
      const frame = await openVideoOptimizer(page);
      await frame.locator('tbody tr').first().locator('.dropdown-toggle').click();
      await frame.locator('tbody tr').first().locator('a[href*="editLibrary"]').click();
      await expect(frame.locator('#vo-library-form')).toBeVisible();
      expect(await frame.locator('body').innerText()).not.toMatch(RAW_KEY);
      expect(problems).toEqual([]);
    });
  });
}
