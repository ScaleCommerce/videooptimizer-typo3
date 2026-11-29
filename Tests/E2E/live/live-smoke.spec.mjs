import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { test, expect } from '@playwright/test';
import { openVideoOptimizer } from '../helpers/typo3.mjs';

// Live smoke: creates a temporary library "Plugin QA <date> typo3 e2e" through the module, uploads a tiny video of
// at least 360p (a source below every ladder rung never becomes ready), waits until it is ready and always deletes
// the library again. Runs only when VO_E2E_TOKEN is set; TYPO3 must be configured with that same token.
const TOKEN = process.env.VO_E2E_TOKEN;
const API = 'https://api.videooptimizer.eu/api/v1';
const video = path.join(path.dirname(fileURLToPath(import.meta.url)), '../fake-api/media/sample-360p.mp4');
const NAME_PATTERN = /^Plugin QA .+ typo3 e2e$/;

const api = async (method, url) => fetch(`${API}${url}`, { method, headers: { Authorization: `Bearer ${TOKEN}` } });
const libraries = async () => (await (await api('GET', '/libraries?limit=100')).json()).data ?? [];

test.skip(!TOKEN, 'VO_E2E_TOKEN is not set');

test('create a temporary library, upload, wait until ready, delete the library', async ({ page }) => {
  // Leftovers of earlier runs (older than one hour) are removed first; nothing else is touched.
  for (const library of await libraries()) {
    if (NAME_PATTERN.test(library.name) && Date.now() - Date.parse(library.created_at) > 3_600_000) {
      await api('DELETE', `/libraries/${library.id}`);
    }
  }

  const name = `Plugin QA ${new Date().toISOString().slice(0, 16).replace('T', ' ')} ${process.env.GITHUB_RUN_ID ?? 'local'} typo3 e2e`;
  try {
    const frame = await openVideoOptimizer(page);
    await frame.getByRole('button', { name: 'Create a new library' }).click();
    await frame.locator('#vo-lib-name').fill(name);
    // The lowest rung only: the test video is 640x360.
    await frame.getByLabel('360p', { exact: true }).check();
    await frame.locator('#vo-create-form button[type="submit"]').click();
    await frame.getByRole('link', { name, exact: true }).first().click();

    await frame.getByRole('button', { name: 'Upload a video file' }).click();
    await frame.locator('#vo-upload-file').setInputFiles(video);
    await frame.locator('form[data-vo-upload] button[type="submit"]').click();
    await expect(frame.locator('.vo-upload-panel [role="status"]')).toContainText('Done: the video is ready', { timeout: 10 * 60_000 });
  } finally {
    for (const library of await libraries()) {
      if (library.name === name) {
        await api('DELETE', `/libraries/${library.id}`);
      }
    }
  }
  expect((await libraries()).some((library) => library.name === name)).toBe(false);
});
