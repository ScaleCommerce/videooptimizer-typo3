import { test, expect } from '@playwright/test';
import { fake, IDS } from '../helpers/fake.mjs';
import { cli, watchErrors } from '../helpers/typo3.mjs';

// The demo page (root page) carries one element of each kind (see Classes/Command/DemoCommand.php), pointed at
// the fake API's video. "n)" in the header of a sample names it.
const sample = (page, prefix) => page.locator('.frame').filter({ has: page.locator('h2', { hasText: new RegExp(`^\\s*${prefix.replace(')', '\\)')}`) }) }).first();

test.beforeEach(async ({ page }) => {
  await fake.reset();
  cli('cache:flush');
  // Reduced motion and hover do not matter here; keep the viewport tall enough to scroll the long page.
  await page.setViewportSize({ width: 1280, height: 800 });
});

test('a native facade starts playback on click (hls.js attached, time advances)', async ({ page }) => {
  const problems = watchErrors(page);
  await page.goto('/');
  const spotlight = sample(page, '6)');
  await spotlight.scrollIntoViewIfNeeded();
  await spotlight.locator('[data-vo-play]').click();
  const video = spotlight.locator('video').first();
  await expect(video).toBeVisible();
  await expect.poll(() => video.evaluate((v) => v.currentTime), { timeout: 15_000 }).toBeGreaterThan(0.3);
  expect(await video.evaluate((v) => v.paused)).toBe(false);
  expect(problems).toEqual([]);
});

test('the grid opens a lightbox: Escape closes it and the focus returns to the card', async ({ page }) => {
  await page.goto('/');
  const grid = sample(page, '2)');
  const card = grid.locator('a.vo-card').first();
  await card.scrollIntoViewIfNeeded();
  await card.focus();
  await card.press('Enter');
  const dialog = page.locator('dialog[open]');
  await expect(dialog).toBeVisible();
  await expect(dialog.locator('iframe, video').first()).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(dialog).toHaveCount(0);
  await expect(card).toBeFocused();
});

test('chapters: a scene seeks the native player and plays', async ({ page }) => {
  await page.goto('/');
  const chapters = sample(page, '7)');
  await chapters.scrollIntoViewIfNeeded();
  const scenes = chapters.locator('button[data-vo-scene]');
  await expect(scenes).toHaveCount(5);
  const second = scenes.nth(1);
  const start = Number(await second.getAttribute('data-vo-scene'));
  expect(start).toBeGreaterThan(0);
  await second.click();
  const video = chapters.locator('video').first();
  await expect.poll(() => video.evaluate((v) => v.currentTime), { timeout: 15_000 }).toBeGreaterThanOrEqual(start - 0.5);
  expect(await video.evaluate((v) => v.paused)).toBe(false);
});

test('mini player: pinned after the visitor started playback and scrolled away, unpinned on scroll back or close', async ({ page }) => {
  await page.goto('/');
  const element = sample(page, '12)');
  await element.scrollIntoViewIfNeeded();
  const mini = element.locator('[data-vo-mini]');
  const box = mini.locator('[data-vo-box]');
  await expect(mini).toBeVisible();
  const position = () => box.evaluate((el) => getComputedStyle(el).position);
  expect(await position()).not.toBe('fixed');

  await element.locator('video').first().evaluate((v) => v.scrollIntoView({ block: 'center' }));
  await element.locator('.vo-native__video').click(); // native control bar / click starts playback
  await expect.poll(() => element.locator('video').first().evaluate((v) => v.currentTime), { timeout: 15_000 }).toBeGreaterThan(0.2);

  await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
  await expect.poll(position).toBe('fixed');

  await page.evaluate(() => document.querySelector('[data-vo-mini] [data-vo-box]').parentElement.scrollIntoView({ block: 'center' }));
  await expect.poll(position).not.toBe('fixed');

  await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
  await expect.poll(position).toBe('fixed');
  await box.locator('[data-vo-mini-close]').click();
  await expect.poll(position).not.toBe('fixed');
});

test('hosted elements embed the hosted player and the list shows every ready video with JSON-LD', async ({ page }) => {
  await page.goto('/');
  const single = sample(page, '1)');
  await expect(single.locator('iframe.vo-player')).toHaveAttribute('src', new RegExp(`/embed-page/${IDS.video}\\?`));

  const list = sample(page, '3)');
  await expect(list.locator('a.vo-list__title')).toHaveCount(4);
  const jsonLd = await page.locator('script[type="application/ld+json"]').allTextContents();
  const types = jsonLd.map((text) => JSON.parse(text)).flatMap((item) => (Array.isArray(item) ? item : [item])).map((item) => item['@type']);
  expect(types).toContain('VideoObject');
  expect(types).toContain('ItemList');
});

test('an unknown video does not break the page (the element shows its notice for editors)', async ({ page }) => {
  await fake.remove(IDS.video);
  cli('cache:flush');
  const response = await page.goto('/');
  expect(response?.status()).toBe(200);
  await expect(page.locator('.vo-notice').first()).toBeVisible();
  await expect(sample(page, '3)').locator('a.vo-list__title').first()).toBeVisible();
});
