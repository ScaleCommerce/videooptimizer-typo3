import { test, expect } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { fake } from '../helpers/fake.mjs';
import { cli, newElementUrl, openVideoOptimizer, setBackendLanguage, setColorScheme } from '../helpers/typo3.mjs';

// axe-core on every module page and on the demo page (no serious or critical violations), and screenshots of
// the module pages in the dark color scheme (attached to the report; the dark pages are checked for contrast too).

/** Serious and critical violations inside the module frame (the TYPO3 scaffold around it is core's). */
const moduleViolations = async (page) => {
  const { violations } = await new AxeBuilder({ page }).include(['#typo3-contentIframe', 'body']).withTags(['wcag2a', 'wcag2aa']).analyze();

  return violations.filter((v) => v.impact === 'serious' || v.impact === 'critical').map((v) => `${v.id}: ${v.help} (${v.nodes.map((n) => n.target.join(' ')).slice(0, 3).join(' | ')})`);
};

/** The DocHeader's back button; resolves once the page that is shown next contains `arrived`. */
const back = async (frame, arrived) => {
  await frame.locator('.module-docheader a.btn').first().click();
  await frame.locator(arrived).first().waitFor();
};

test.beforeEach(async ({ page }) => {
  await fake.reset();
  await setBackendLanguage(page, 'default');
});

for (const scheme of ['light', 'dark']) {
  test(`module pages: no serious axe violations, screenshots (${scheme})`, async ({ page }, testInfo) => {
    await setColorScheme(page, scheme);
    const frame = await openVideoOptimizer(page);
    const check = async (name) => {
      await page.waitForTimeout(300);
      await testInfo.attach(`${scheme}-${name}`, { body: await page.screenshot(), contentType: 'image/png' });
      expect(await moduleViolations(page), `${scheme} ${name}`).toEqual([]);
    };

    await frame.getByRole('button', { name: 'Create a new library' }).click();
    await check('libraries');

    const libraryRow = frame.locator('tbody tr', { hasText: 'E2E Library' }).first();
    await libraryRow.locator('.dropdown-toggle').click();
    await libraryRow.locator('a[href*="editLibrary"]').click();
    await frame.locator('#vo-library-form').waitFor();
    await check('edit-library');

    await frame.getByLabel('720p', { exact: true }).uncheck();
    await frame.getByRole('button', { name: 'Save' }).first().click();
    await frame.locator('#vo-library-confirm').waitFor();
    await check('confirm-removal');
    await frame.getByRole('link', { name: 'Cancel' }).click();
    await frame.locator('#vo-library-form').waitFor();
    await back(frame, '[data-vo-toggle]');

    await frame.getByRole('link', { name: 'E2E Library', exact: true }).first().click();
    await frame.locator('[data-vo-list]').waitFor();
    await frame.getByRole('button', { name: 'Upload a video file' }).click();
    await frame.getByRole('button', { name: 'Ingest from a public URL' }).click();
    await check('videos');

    await frame.locator('tbody tr', { hasText: 'E2E Sample one' }).getByRole('link', { name: 'Details' }).click();
    await frame.locator('#vo-video-form').waitFor();
    await check('video-details');
    await back(frame, '[data-vo-list]');

    const row = frame.locator('tbody tr', { hasText: 'E2E Sample one' });
    await row.locator('.dropdown-toggle').click();
    await row.locator('a[href*="subtitles"]').click();
    await frame.locator('#vo-sub-language').waitFor();
    await check('subtitles');
    await back(frame, '[data-vo-list]');

    await row.locator('.dropdown-toggle').click();
    await row.locator('a[href*="thumbnail"]').click();
    await frame.locator('img').first().waitFor();
    await check('thumbnail');
  });
}

test('the content element form (player options) has no serious axe violations', async ({ page }) => {
  await setColorScheme(page, 'light');
  await page.goto(await newElementUrl(page, 'videooptimizer_videosingle'));
  await page.getByRole('tab', { name: 'Player options' }).click();
  const { violations } = await new AxeBuilder({ page }).include('#EditDocumentController, form').withTags(['wcag2a', 'wcag2aa']).analyze();
  expect(violations.filter((v) => v.impact === 'serious' || v.impact === 'critical').map((v) => `${v.id}: ${v.help}`)).toEqual([]);
});

test('the demo page has no serious axe violations', async ({ page }) => {
  cli('cache:flush');
  await page.goto('/');
  await page.waitForLoadState('networkidle');
  const { violations } = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa']).analyze();
  expect(violations.filter((v) => v.impact === 'serious' || v.impact === 'critical').map((v) => `${v.id}: ${v.help} (${v.nodes[0]?.target})`)).toEqual([]);
});
