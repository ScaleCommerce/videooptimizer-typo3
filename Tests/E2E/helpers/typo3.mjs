import { execSync } from 'node:child_process';
import { existsSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import AxeBuilder from '@axe-core/playwright';
import { expect } from '@playwright/test';

/** Run the TYPO3 console (E2E_CLI) and return its output. */
export function cli(args) {
  const base = process.env.E2E_CLI;
  if (!base) {
    throw new Error('E2E_CLI is not set (command that runs the TYPO3 console)');
  }
  return execSync(`${base} ${args}`, { encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] });
}

/** Switch the backend color scheme of the logged-in user ('light' | 'dark'). */
export async function setColorScheme(page, scheme) {
  await page.goto('/typo3/main');
  await page.evaluate(async (value) => {
    await fetch(TYPO3.settings.ajaxUrls.color_scheme_update, {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: `colorScheme=${value}`,
    });
  }, scheme);
}

/** Open a backend module in the backend frame (menu item identifier, e.g. system_videooptimizer). */
export async function openModule(page, identifier) {
  await page.goto('/typo3/main');
  const href = await page.locator(`[data-moduleroute-identifier="${identifier}"]`).first().getAttribute('href');
  await page.goto(href);
  const frame = page.frameLocator('#typo3-contentIframe');
  await frame.locator('h1').first().waitFor();
  return frame;
}

/** The module frame of the VideoOptimizer module. */
export const openVideoOptimizer = (page) => openModule(page, 'system_videooptimizer');

/**
 * Collects console errors and failed requests of a page and its frames, so a spec can assert a clean page.
 */
export function watchErrors(page) {
  const problems = [];
  page.on('console', (message) => {
    // "Failed to load resource" carries no URL: failed requests are reported below with theirs.
    if (message.type() === 'error' && !message.text().startsWith('Failed to load resource')) {
      problems.push(`console: ${message.text()}`);
    }
  });
  page.on('response', (response) => {
    if (response.status() >= 400 && !/favicon/.test(response.url()) && response.request().resourceType() !== 'ping') {
      problems.push(`${response.status()} ${response.url()}`);
    }
  });
  page.on('pageerror', (error) => problems.push(`pageerror: ${error.message}`));
  return problems;
}

/** Serious and critical axe violations of the page (or of one frame's document). */
export async function seriousViolations(page, { include, exclude = [] } = {}) {
  let builder = new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa']);
  if (include) {
    builder = builder.include(include);
  }
  for (const selector of exclude) {
    builder = builder.exclude(selector);
  }
  const { violations } = await builder.analyze();

  return violations.filter((v) => v.impact === 'serious' || v.impact === 'critical').map((v) => `${v.id}: ${v.help} (${v.nodes.length} node(s), e.g. ${v.nodes[0]?.target})`);
}

/** Switch the backend language of the logged-in user ('default' = English, or 'de'). */
export async function setBackendLanguage(page, language) {
  await page.goto('/typo3/main');
  const href = await page.locator('[data-moduleroute-identifier="user_setup"]').first().getAttribute('href');
  await page.goto(href);
  const frame = page.frameLocator('#typo3-contentIframe');
  const select = frame.locator('select[name$="[be_users__lang]"]');
  await select.waitFor({ state: 'attached' });
  const value = language === 'default' ? 'en' : language;
  await select.selectOption(value, { force: true });
  await frame.locator('button[name="data[save]"]').click();
  await expect(async () => {
    expect(await select.inputValue()).toBe(value);
  }).toPass({ timeout: 15_000 });
  await page.waitForTimeout(800);
}

/** Text of translation keys that were shown instead of a translation (the module falls back to the key). */
export const RAW_KEY = /\b(?:list|videos?|library|thumbnail|subtitles|flash|poster|nav|notice|js|confirm|common|mlang)\.[A-Za-z][A-Za-z0-9]*(?:\.[A-Za-z0-9]+)*\b|LLL:/;

/**
 * URL of the "new content element" form on the root page for a CType. The route token comes from any tt_content
 * edit link of the page module (the first record/edit link there can be the "internal note" one).
 */
export async function newElementUrl(page, ctype) {
  await page.goto('/typo3/main');
  const layout = await page.locator('[data-moduleroute-identifier="web_layout"]').first().getAttribute('href');
  await page.goto(`${layout}&id=1`);
  const link = page.frameLocator('#typo3-contentIframe').locator('a[href*="record/edit"][href*="tt_content"]').first();
  await link.waitFor({ state: 'attached' });
  const edit = await link.getAttribute('href');
  expect(edit).toMatch(/%5Btt_content%5D%5B[^%]*%5D=edit/);

  return edit.replace(/%5Btt_content%5D%5B[^%]*%5D=edit/, '%5Btt_content%5D%5B1%5D=new') + `&defVals%5Btt_content%5D%5BCType%5D=${ctype}`;
}

/**
 * Runs `body` with temporary site settings of the site "main" (settings.yaml of its site configuration) and
 * restores the previous file afterwards (or removes it), flushing the caches both times. The site
 * configuration lives in E2E_SITE_CONFIG; the default is the one of the dev environment around this checkout.
 */
export async function withSiteSettings(yaml, body) {
  const dir = process.env.E2E_SITE_CONFIG || fileURLToPath(new URL('../../../../../config/sites/main/', import.meta.url));
  if (!existsSync(join(dir, 'config.yaml'))) {
    throw new Error(`No site configuration in ${dir} (set E2E_SITE_CONFIG)`);
  }
  const file = join(dir, 'settings.yaml');
  const previous = existsSync(file) ? readFileSync(file, 'utf8') : null;
  writeFileSync(file, yaml);
  try {
    cli('cache:flush');
    return await body();
  } finally {
    if (previous === null) {
      rmSync(file, { force: true });
    } else {
      writeFileSync(file, previous);
    }
    cli('cache:flush');
  }
}
