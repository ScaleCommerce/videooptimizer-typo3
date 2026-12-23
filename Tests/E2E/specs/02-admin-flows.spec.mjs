import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { test, expect } from '@playwright/test';
import { fake, IDS } from '../helpers/fake.mjs';
import { cli, openVideoOptimizer, setBackendLanguage, setColorScheme, watchErrors } from '../helpers/typo3.mjs';

const sample = path.join(path.dirname(fileURLToPath(import.meta.url)), '../fake-api/media/sample.mp4');

test.beforeEach(async ({ page }) => {
  await fake.reset();
  await setBackendLanguage(page, 'default');
  await setColorScheme(page, 'light');
});

const openLibrary = async (page, name = 'E2E Library') => {
  const frame = await openVideoOptimizer(page);
  await frame.getByRole('link', { name, exact: true }).first().click();
  await expect(frame.locator('h1')).toContainText(name);
  return frame;
};

const patchCalls = async () => (await fake.calls()).filter((call) => call.method === 'PATCH');

test('library to video details: rename and tags are saved with one Save', async ({ page }) => {
  const problems = watchErrors(page);
  const frame = await openLibrary(page);
  await frame.locator('tbody tr', { hasText: 'E2E Sample one' }).getByRole('link', { name: 'Details' }).click();

  await expect(frame.locator('#vo-video-title')).toHaveValue('E2E Sample one');
  await expect(frame.locator('#vo-video-tags')).toHaveValue('demo');
  await expect(frame.locator('#vo-video-metadata')).toHaveValue('campaign: e2e');

  await frame.locator('#vo-video-title').fill('E2E Renamed');
  await frame.locator('#vo-video-tags').fill('demo, spring');
  await frame.locator('#vo-video-metadata').fill('campaign: e2e\ncms.page: 42');
  await frame.getByRole('button', { name: 'Save' }).first().click();

  await expect(frame.locator('.alert-success, .typo3-messages .alert').first()).toContainText('E2E Renamed');
  await expect(frame.locator('#vo-video-title')).toHaveValue('E2E Renamed');
  await expect(frame.locator('#vo-video-tags')).toHaveValue('demo, spring');
  await expect(frame.locator('#vo-video-metadata')).toHaveValue('campaign: e2e\ncms.page: 42');

  const patches = await patchCalls();
  expect(patches).toHaveLength(1);
  expect(patches[0].path).toContain(IDS.video);
  expect(patches[0].body).toEqual({ title: 'E2E Renamed', tags: ['demo', 'spring'], metadata: { 'cms.page': '42' } });
  expect(problems).toEqual([]);
});

test('a validation error keeps what was typed (import URL, metadata)', async ({ page }) => {
  const frame = await openLibrary(page);

  await frame.getByRole('button', { name: 'Ingest from a public URL' }).click();
  await frame.locator('#vo-ingest-url').fill('http://not-https.example/video.mp4');
  await frame.locator('#vo-ingest-title').fill('Draft title');
  await frame.locator('#vo-ingest-tags').fill('draft, keep');
  await frame.locator('#vo-ingest-metadata').fill('campaign: keep');
  await frame.locator('form[action*="ingest"] button[type="submit"]').click();

  await expect(frame.locator('.alert-danger').first()).toContainText('https://');
  await expect(frame.locator('#vo-ingest-url')).toHaveValue('http://not-https.example/video.mp4');
  await expect(frame.locator('#vo-ingest-title')).toHaveValue('Draft title');
  await expect(frame.locator('#vo-ingest-tags')).toHaveValue('draft, keep');
  await expect(frame.locator('#vo-ingest-metadata')).toHaveValue('campaign: keep');

  // The draft is shown once.
  await frame.locator('.module-docheader a.btn').first().click();
  await frame.getByRole('link', { name: 'E2E Library', exact: true }).first().waitFor();
  await frame.getByRole('link', { name: 'E2E Library', exact: true }).first().click();
  await frame.getByRole('button', { name: 'Ingest from a public URL' }).click();
  await expect(frame.locator('#vo-ingest-title')).toHaveValue('');

  // Invalid metadata on the details page: nothing is saved, the text stays.
  await frame.locator('tbody tr', { hasText: 'E2E Sample two' }).getByRole('link', { name: 'Details' }).click();
  await frame.locator('#vo-video-metadata').fill('this is not valid');
  await frame.getByRole('button', { name: 'Save' }).first().click();
  await expect(frame.locator('.alert-danger').first()).toBeVisible();
  await expect(frame.locator('#vo-video-metadata')).toHaveValue('this is not valid');
  expect(await patchCalls()).toHaveLength(0);
});

test('a YouTube link refused by the API is explained as information, not as an error', async ({ page }) => {
  const frame = await openLibrary(page);

  await frame.getByRole('button', { name: 'Ingest from a public URL' }).click();
  await frame.locator('#vo-ingest-url').fill('https://www.youtube.com/watch?v=dQw4w9WgXcQ');
  await frame.locator('form[action*="ingest"] button[type="submit"]').click();

  await expect(frame.locator('.alert-info').first()).toContainText('YouTube Studio');
  await expect(frame.locator('.alert-danger')).toHaveCount(0);
  await expect(frame.locator('tbody tr')).toHaveCount(4);
});

test('"Change preview image" is offered for ready videos only and the frames finish loading', async ({ page }) => {
  const frame = await openLibrary(page);

  const processing = frame.locator('tbody tr', { hasText: 'E2E Processing' });
  await expect(processing.locator('a[href*="thumbnail"]')).toHaveCount(0);

  const ready = frame.locator('tbody tr', { hasText: 'E2E Sample one' });
  await ready.locator('.dropdown-toggle').click();
  await ready.getByRole('link', { name: 'Change preview image' }).click();

  await expect(frame.locator('h1')).toContainText('Preview image – E2E Sample one');
  const frames = frame.locator('[data-vo-frame]');
  await expect(frames).toHaveCount(5);
  await expect(frame.locator('[data-vo-frame][aria-busy="true"]')).toHaveCount(0);
  await expect(frame.locator('.vo-frame--failed')).toHaveCount(0);
  await expect(frame.locator('[data-vo-frame] [role="status"]')).toHaveCount(0);
});

test('browser upload shows progress and the new video becomes ready (stubbed storage)', async ({ page }) => {
  const problems = watchErrors(page);
  const frame = await openLibrary(page);
  await frame.getByRole('button', { name: 'Upload a video file' }).click();
  await frame.locator('#vo-upload-file').setInputFiles(sample);
  await frame.locator('#vo-upload-title').fill('E2E Uploaded');
  await frame.locator('form[data-vo-upload] button[type="submit"]').click();

  const bar = frame.locator('.vo-upload-panel [role="progressbar"]');
  await expect(bar).toBeVisible();
  await expect(frame.locator('.vo-upload-panel [role="status"]')).toContainText(/Done: the video is ready|Encoding/, { timeout: 30_000 });
  await expect(frame.locator('.vo-upload-panel [role="status"]')).toContainText('Done: the video is ready', { timeout: 30_000 });

  const calls = await fake.calls();
  expect(calls.some((call) => call.method === 'PUT' && call.path.startsWith('/storage/'))).toBe(true);
  expect(calls.some((call) => call.path.startsWith('/videos/upload/complete'))).toBe(true);
  await expect(frame.locator('tbody tr', { hasText: 'E2E Uploaded' })).toBeVisible();
  expect(problems).toEqual([]);
});

test('a rejected token shows one banner and no actions', async ({ page }) => {
  await fake.mode({ reject: true });
  cli('cache:flush'); // the API client caches answers (and failures) for a short time
  const frame = await openVideoOptimizer(page);
  const banner = frame.locator('[data-vo-token-notice]');
  await expect(banner).toBeVisible();
  await expect(banner).toContainText('rejected the token');
  await expect(banner.getByRole('link', { name: 'Open extension configuration' })).toBeVisible();
  await expect(frame.locator('table')).toHaveCount(0);
  await expect(frame.locator('[data-vo-toggle]')).toHaveCount(0);
  await expect(frame.locator('.alert')).toHaveCount(1);

  await fake.reset();
  cli('cache:flush');
});

const editLibrary = async (page, name = 'E2E Library') => {
  const frame = await openVideoOptimizer(page);
  const row = frame.locator('tbody tr', { hasText: name });
  await row.locator('.dropdown-toggle').click();
  await row.locator('a[href*="editLibrary"]').click();
  await frame.locator('#vo-library-form').waitFor();
  return frame;
};

test('renaming a library sends neither codecs nor resolutions', async ({ page }) => {
  const frame = await editLibrary(page);
  await frame.locator('#vo-edit-name').fill('E2E Renamed library');
  await frame.getByRole('button', { name: 'Save' }).first().click();
  // The field holds the new name before anything was sent: wait for the answer of the save.
  await expect(frame.locator('.alert').filter({ hasText: 'updated' })).toBeVisible();

  const patches = await patchCalls();
  expect(patches).toHaveLength(1);
  expect(patches[0].body).not.toHaveProperty('codec');
  expect(patches[0].body).not.toHaveProperty('resolutions');
});

test('removing a resolution asks on a page of its own first; cancel keeps the form', async ({ page }) => {
  const frame = await editLibrary(page);
  const resolution = frame.getByLabel('720p', { exact: true });
  await resolution.uncheck();
  await frame.getByRole('button', { name: 'Save' }).first().click();

  await expect(frame.locator('#vo-library-confirm')).toContainText('720p');
  await frame.getByRole('link', { name: 'Cancel' }).click();
  await expect(resolution).not.toBeChecked();
  expect(await patchCalls()).toHaveLength(0);

  await frame.getByRole('button', { name: 'Save' }).first().click();
  await frame.getByRole('button', { name: 'Save and delete' }).click();
  await expect(frame.locator('.alert').filter({ hasText: 'updated' })).toBeVisible();

  const patches = await patchCalls();
  expect(patches).toHaveLength(1);
  expect(patches[0].body.resolutions).toBe('360p');
  expect(patches[0].body).not.toHaveProperty('codec');
});

test('library actions: create from the DocHeader, delete with a confirmation dialog', async ({ page }) => {
  const frame = await openVideoOptimizer(page);
  await frame.getByRole('button', { name: 'Create a new library' }).click();
  await frame.locator('#vo-lib-name').fill('E2E New Library');
  await frame.locator('#vo-lib-res-1').check();
  await frame.locator('#vo-create-form button[type="submit"]').click();
  await expect(frame.locator('tbody tr', { hasText: 'E2E New Library' })).toBeVisible();
  const created = (await fake.calls()).find((call) => call.method === 'POST' && call.path === '/libraries');
  expect(created.body.name).toBe('E2E New Library');
  expect(created.body.resolutions).toContain('480p');

  const row = frame.locator('tbody tr', { hasText: 'E2E New Library' });
  await row.locator('.dropdown-toggle').click();
  await row.getByRole('button', { name: 'Delete library' }).click();
  // The confirmation is TYPO3's modal in the top frame: cancel first, nothing is deleted.
  const modal = page.getByRole('dialog').filter({ hasText: 'Please confirm' });
  await expect(modal).toBeVisible();
  await modal.getByRole('button', { name: /Cancel/ }).click();
  await expect(row).toBeVisible();

  await row.locator('.dropdown-toggle').click();
  await row.getByRole('button', { name: 'Delete library' }).click();
  await page.getByRole('dialog').filter({ hasText: 'Please confirm' }).getByRole('button', { name: 'Delete library' }).click();
  await expect(frame.locator('tbody tr', { hasText: 'E2E New Library' })).toHaveCount(0);
});
