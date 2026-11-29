import { chromium } from '@playwright/test';
import fs from 'node:fs';

export default async function globalSetup(config) {
  fs.mkdirSync('.state', { recursive: true });
  const browser = await chromium.launch({ channel: 'chrome' });
  const page = await browser.newPage({ baseURL: config.projects[0].use.baseURL });
  await page.goto('/typo3/login');
  await page.fill('#t3-username', process.env.E2E_BE_USER || 'admin');
  await page.fill('#t3-password', process.env.E2E_BE_PASSWORD || 'admin');
  await page.click('button[type=submit]');
  await page.waitForURL(/typo3\/main/);
  await page.context().storageState({ path: '.state/admin.json' });
  await browser.close();
}
