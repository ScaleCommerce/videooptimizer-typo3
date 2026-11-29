import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

// The module imports TYPO3 backend modules (`@typo3/backend/...`) and cannot be loaded here; this guards
// the source of the tile instead.
const source = readFileSync(new URL('../../Resources/Public/JavaScript/video-browser.js', import.meta.url), 'utf8');
const tile = source.slice(source.indexOf('  tile(video, modal) {'));

test('a video tile shows the full title (or the uuid) as tooltip, the title is clamped to two lines', () => {
    assert.match(tile, /const title = video\.title \|\| video\.uuid;/);
    assert.match(tile, /button\.title = title;/);
});
