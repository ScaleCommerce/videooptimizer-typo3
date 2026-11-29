import { test, expect } from '@playwright/test';
import { fake, IDS } from '../helpers/fake.mjs';
import { cli, newElementUrl, setBackendLanguage, setColorScheme } from '../helpers/typo3.mjs';

// Editor: insert a Video Single element, pick a library and a video, save; the frontend renders the player and JSON-LD.
// The test only deletes what it created (header "E2E Editor ..."; the purge command removes just those records).
const header = `E2E Editor ${Date.now()}`;

test.beforeEach(async ({ page }) => {
  await fake.reset();
  await setBackendLanguage(page, 'default');
  await setColorScheme(page, 'light');
});
test.afterEach(() => {
  cli('videooptimizer:demo --purge-e2e');
  cli('cache:flush');
});

test('insert a video element, pick a video, save, and see it on the page', async ({ page }) => {
  await page.goto(await newElementUrl(page, 'videooptimizer_videosingle'));

  await page.getByRole('textbox', { name: 'Header' }).first().fill(header);
  await page.getByRole('radio', { name: /E2E Library/ }).click();
  await page.getByRole('button', { name: 'Choose video' }).click();
  const dialog = page.getByRole('dialog');
  await expect(dialog).toBeVisible();
  await dialog.getByRole('button', { name: /E2E Sample two/ }).first().click();
  if (await dialog.isVisible()) {
    await page.keyboard.press('Escape');
  }
  await expect(page.locator('typo3-videooptimizer-video-browser')).toContainText('E2E Sample two');

  await page.getByRole('button', { name: 'Save', exact: true }).click();
  await expect(page.locator('.alert-danger')).toHaveCount(0);

  cli('cache:flush');
  await page.goto('/');
  const element = page.locator('.frame').filter({ has: page.locator('h2', { hasText: header }) });
  await expect(element.locator('iframe.vo-player')).toHaveAttribute('src', new RegExp(`/embed-page/${IDS.video2}\\?`));
  const names = (await page.locator('script[type="application/ld+json"]').allTextContents())
    .map((text) => JSON.parse(text)).flatMap((item) => (Array.isArray(item) ? item : [item])).map((item) => item.name);
  expect(names).toContain('E2E Sample two');
});

test('player options: the dependent fields appear and disappear', async ({ page }) => {
  await page.goto(await newElementUrl(page, 'videooptimizer_videosingle'));
  await page.getByRole('textbox', { name: 'Header' }).first().fill(`${header} options`);
  await page.getByRole('tab', { name: 'Player options' }).click();

  await expect(page.locator('legend', { hasText: 'Play while scrolling' })).toBeVisible();
  await expect(page.locator('input[data-formengine-input-name$="[vo_focus_x]"]')).toHaveCount(0);
  const presentation = page.locator('select[name$="[vo_presentation]"]');
  await presentation.selectOption('lightbox');
  // A field with onChange=reload asks to save first (the record is created with the E2E header, removed afterwards).
  await page.getByRole('dialog').getByRole('button', { name: 'Save and refresh' }).click();
  await page.getByRole('tab', { name: 'Player options' }).click();
  await expect(page.locator('legend', { hasText: 'Play while scrolling' })).toHaveCount(0);
  await page.locator('select[name$="[vo_format]"]').selectOption('9-16');
  await page.getByRole('dialog').getByRole('button', { name: 'Save and refresh' }).click();
  await page.getByRole('tab', { name: 'Player options' }).click();
  await expect(page.locator('input[data-formengine-input-name$="[vo_focus_x]"]').first()).toBeVisible();
});
