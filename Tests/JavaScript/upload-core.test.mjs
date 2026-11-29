import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
  UploadAbort, backendCancelLabel, confirmButtons, confirmDialog, createPosterWatcher, putBlob, format, refreshList, formatBytes, pollVideo, uploadParts, withParams,
} from '../../Resources/Public/JavaScript/upload-core.js';

const file = (size) => ({ size, slice: (start, end) => ({ size: Math.min(end, size) - start }) });
const session = (count, partSize = 10) => ({
  partSize,
  parts: Array.from({ length: count }, (_, i) => ({ partNumber: i + 1, url: `https://s.example/p${i + 1}` })),
});

test('format replaces positional and plain placeholders', () => {
  assert.equal(format('Uploading: %1$d%% (%2$s of %3$s)', 42, '1 MB', '2 MB'), 'Uploading: 42% (1 MB of 2 MB)');
  assert.equal(format('Failed: %s', 'boom'), 'Failed: boom');
  assert.equal(format('%2$s %1$s', 'a', 'b'), 'b a');
});

test('formatBytes picks a sensible unit', () => {
  assert.equal(formatBytes(10), '1 KB');
  assert.equal(formatBytes(5 * 1024 * 1024), '5.0 MB');
  assert.equal(formatBytes(3 * 1024 * 1024 * 1024), '3.00 GB');
});

test('withParams keeps the route token and adds parameters', () => {
  const url = withParams('https://x.example/typo3/ajax/status?token=abc', { uuid: 'u1' });
  assert.equal(new URL(url).searchParams.get('token'), 'abc');
  assert.equal(new URL(url).searchParams.get('uuid'), 'u1');
});

test('uploadParts uploads every part in order and collects the ETags', async () => {
  const calls = [];
  const progress = [];
  const parts = await uploadParts(file(25), session(3), {
    putPart: async (url, blob, { onProgress }) => {
      calls.push([url, blob.size]);
      onProgress(blob.size);
      return `"etag-${calls.length}"`;
    },
    onProgress: (bytes) => progress.push(bytes),
  });

  assert.deepEqual(calls, [['https://s.example/p1', 10], ['https://s.example/p2', 10], ['https://s.example/p3', 5]]);
  assert.deepEqual(parts, [
    { partNumber: 1, etag: '"etag-1"' }, { partNumber: 2, etag: '"etag-2"' }, { partNumber: 3, etag: '"etag-3"' },
  ]);
  assert.equal(progress.at(-1), 25);
});

test('uploadParts retries a failing part with backoff and reports it', async () => {
  let attempts = 0;
  const retries = [];
  const parts = await uploadParts(file(10), session(1), {
    backoffMs: 1,
    putPart: async () => {
      attempts += 1;
      if (attempts < 3) {
        throw new Error('network');
      }
      return '"ok"';
    },
    onRetry: (part, attempt, max) => retries.push([part, attempt, max]),
  });

  assert.equal(attempts, 3);
  assert.deepEqual(retries, [[1, 2, 3], [1, 3, 3]]);
  assert.deepEqual(parts, [{ partNumber: 1, etag: '"ok"' }]);
});

test('uploadParts gives up after three attempts', async () => {
  let attempts = 0;
  await assert.rejects(
    uploadParts(file(10), session(1), { backoffMs: 1, putPart: async () => { attempts += 1; throw new Error('HTTP 500'); } }),
    /HTTP 500/,
  );
  assert.equal(attempts, 3);
});

const httpError = (status) => Object.assign(new Error(`HTTP ${status}`), { status });

test('a 4xx part response other than 408 and 429 is not retried and keeps its status', async () => {
  for (const status of [400, 403, 404]) {
    let attempts = 0;
    await assert.rejects(
      uploadParts(file(10), session(1), { backoffMs: 1, putPart: async () => { attempts += 1; throw httpError(status); } }),
      new RegExp(`HTTP ${status}`),
    );
    assert.equal(attempts, 1, `HTTP ${status}`);
  }
});

test('408, 429 and 5xx part responses are retried', async () => {
  for (const status of [408, 429, 503]) {
    let attempts = 0;
    await assert.rejects(
      uploadParts(file(10), session(1), { backoffMs: 1, putPart: async () => { attempts += 1; throw httpError(status); } }),
      new RegExp(`HTTP ${status}`),
    );
    assert.equal(attempts, 3, `HTTP ${status}`);
  }
});

test('a missing ETag is a configuration problem and is not retried', async () => {
  let attempts = 0;
  await assert.rejects(
    uploadParts(file(10), session(1), { labels: { noEtag: 'expose ETag' }, backoffMs: 1, putPart: async () => { attempts += 1; return ''; } }),
    /expose ETag/,
  );
  assert.equal(attempts, 1);
});

test('cancelling stops the upload before the next part', async () => {
  const controller = new AbortController();
  let calls = 0;
  await assert.rejects(
    uploadParts(file(30), session(3), {
      signal: controller.signal,
      putPart: async () => {
        calls += 1;
        controller.abort();
        return '"e"';
      },
    }),
    UploadAbort,
  );
  assert.equal(calls, 1);
});

test('cancelling during the retry backoff aborts immediately', async () => {
  const controller = new AbortController();
  const started = Date.now();
  await assert.rejects(
    uploadParts(file(10), session(1), {
      signal: controller.signal,
      backoffMs: 60000,
      putPart: async () => { setTimeout(() => controller.abort(), 5); throw new Error('network'); },
    }),
    UploadAbort,
  );
  assert.ok(Date.now() - started < 2000);
});

test('pollVideo returns once the video is ready and tolerates failed polls', async () => {
  const states = [new Error('blip'), { status: 'processing' }, { status: 'ready', ready: true }];
  const seen = [];
  const video = await pollVideo('https://x.example/status?token=t', 'u1', (v) => v.status === 'ready', {
    delays: [0, 0],
    request: async (method, url) => {
      seen.push(new URL(url).searchParams.get('uuid'));
      const next = states.shift();
      if (next instanceof Error) {
        throw next;
      }
      return next;
    },
  });

  assert.equal(video.status, 'ready');
  assert.deepEqual(seen, ['u1', 'u1', 'u1']);
});

test('pollVideo surfaces the failure reason of a failed video', async () => {
  const video = await pollVideo('https://x.example/s', 'u1', (v) => v.status === 'failed', {
    delays: [0, 0],
    request: async () => ({ status: 'failed', error: 'Unsupported codec' }),
  });

  assert.equal(video.error, 'Unsupported codec');
});

test('pollVideo times out', async () => {
  await assert.rejects(
    pollVideo('https://x.example/s', 'u1', () => false, { delays: [1, 1], maxMs: 20, request: async () => ({ status: 'processing' }) }),
    /timeout/,
  );
});

test('pollVideo stops when cancelled', async () => {
  const controller = new AbortController();
  setTimeout(() => controller.abort(), 5);
  await assert.rejects(
    pollVideo('https://x.example/s', 'u1', () => false, { signal: controller.signal, delays: [60000, 60000], request: async () => ({}) }),
    UploadAbort,
  );
});

const poster = (customStatus, source = 'thumbnail', posterUrl = 'u1') => ({ poster: { customStatus, source }, posterUrl });

test('a new poster is done once it is ready and active', () => {
  const check = createPosterWatcher({ customStatus: 'none' });
  assert.equal(check(poster('processing'), 0), 'wait');
  assert.equal(check(poster('ready', 'thumbnail'), 1), 'wait');
  assert.equal(check(poster('ready', 'custom'), 2), 'done');
});

test('a ready but never activated poster is selected once after five polls', () => {
  const check = createPosterWatcher({ customStatus: 'none' });
  check(poster('processing'), 0);
  const verdicts = [1, 2, 3, 4, 5, 6, 7].map((attempt) => check(poster('ready', 'thumbnail'), attempt));
  assert.deepEqual(verdicts, ['wait', 'wait', 'wait', 'wait', 'select', 'wait', 'wait']);
});

test('an earlier ready poster does not end the wait before the new upload was processed', () => {
  const check = createPosterWatcher({ customStatus: 'ready', posterUrl: 'u1' });
  assert.equal(check(poster('ready', 'custom', 'u1'), 0), 'wait');
  assert.equal(check(poster('ready', 'custom', 'u1'), 1), 'wait');
  assert.equal(check(poster('processing', 'custom', 'u1'), 2), 'wait');
  assert.equal(check(poster('ready', 'custom', 'u1'), 3), 'done');
});

test('a changed poster URL counts as processed', () => {
  const check = createPosterWatcher({ customStatus: 'ready', posterUrl: 'u1' });
  assert.equal(check(poster('ready', 'custom', 'u2'), 0), 'done');
});

test('processing that was missed between two polls ends after the grace period', () => {
  const check = createPosterWatcher({ customStatus: 'ready', posterUrl: 'u1' });
  assert.equal(check(poster('ready', 'custom', 'u1'), 2), 'wait');
  assert.equal(check(poster('ready', 'custom', 'u1'), 3), 'done');
});

test('a failed poster is reported', () => {
  const check = createPosterWatcher({ customStatus: 'none' });
  assert.equal(check(poster('failed'), 0), 'failed');
});

const node = (name) => ({ name, replaced: null, replaceWith(other) { this.replaced = other; } });
const doc = (list) => ({ querySelector: (selector) => (selector === '[data-vo-list]' ? list : null) });

test('refreshList swaps the fresh list into the page', async () => {
  const current = node('old');
  const fresh = node('new');
  const replaced = await refreshList('https://x.example/list', doc(current), { fetchText: async () => '<html>', parse: () => doc(fresh) });

  assert.equal(replaced, true);
  assert.equal(current.replaced, fresh);
});

test('refreshList leaves the page alone when either side has no list', async () => {
  const current = node('old');
  assert.equal(await refreshList('u', doc(current), { fetchText: async () => '', parse: () => doc(null) }), false);
  assert.equal(await refreshList('u', doc(null), { fetchText: async () => '', parse: () => doc(node('new')) }), false);
  assert.equal(current.replaced, null);
});

test('putBlob rejects with the HTTP status, which stops uploadParts from retrying a 403', async () => {
  const listeners = {};
  globalThis.XMLHttpRequest = class {
    upload = { addEventListener() {} };
    status = 403;
    open() {}
    setRequestHeader() {}
    addEventListener(name, fn) { listeners[name] = fn; }
    getResponseHeader() { return null; }
    send() { listeners.load(); }
  };
  try {
    await assert.rejects(putBlob('https://s.example/p1', { size: 1 }), (error) => error.status === 403 && /HTTP 403/.test(error.message));
    let attempts = 0;
    await assert.rejects(
      uploadParts(file(10), session(1), { backoffMs: 1, putPart: (...args) => { attempts += 1; return putBlob(...args); } }),
      /HTTP 403/,
    );
    assert.equal(attempts, 1);
  } finally {
    delete globalThis.XMLHttpRequest;
  }
});

const formWith = ({ dataset = {}, submit = { cls: [], text: '' }, forceChecked = false } = {}) => ({
  dataset,
  querySelector: (selector) => {
    if (selector === 'button[type="submit"]') {
      return { textContent: submit.text, classList: { contains: (c) => submit.cls.includes(c) } };
    }
    if (selector === 'input[name="force"]:checked') {
      return forceChecked ? {} : null;
    }
    return null;
  },
});

test('confirmDialog names the button after the action and marks deletes as destructive', () => {
  const dialog = confirmDialog(formWith({
    dataset: { voConfirm: 'Delete it?', voConfirmTitle: 'Please confirm' },
    submit: { cls: ['btn', 'btn-danger'], text: '\n   Delete library \n' },
  }), 'Abbrechen');
  assert.deepEqual(dialog, { title: 'Please confirm', content: 'Delete it?', confirmLabel: 'Delete library', cancelLabel: 'Abbrechen', danger: true });
});

test('confirmDialog treats a form marked data-vo-confirm-danger as destructive (dropdown items)', () => {
  const dialog = confirmDialog(formWith({
    dataset: { voConfirm: 'Delete?', voConfirmDanger: '' },
    submit: { cls: ['dropdown-item', 'text-danger'], text: ' Delete video ' },
  }), 'Cancel');
  assert.equal(dialog.danger, true);
  assert.equal(dialog.confirmLabel, 'Delete video');
});

test('confirmDialog uses the forced text for a forced reprocess and stays a warning', () => {
  const dialog = confirmDialog(formWith({
    dataset: { voConfirm: 'Reprocess?', voConfirmForce: 'Reprocess ALL?' },
    submit: { cls: ['btn-warning'], text: 'Reprocess' },
    forceChecked: true,
  }));
  assert.equal(dialog.content, 'Reprocess ALL?');
  assert.equal(dialog.danger, false);
  assert.equal(dialog.cancelLabel, 'Cancel');
  assert.equal(confirmDialog(formWith({ dataset: { voConfirm: 'x' } })).confirmLabel, 'OK');
});

test('confirmButtons focus Cancel for destructive actions and run the action only on confirm', () => {
  let hidden = 0;
  let ran = 0;
  const modal = { hideModal: () => { hidden += 1; } };
  const [cancel, confirm] = confirmButtons({ cancelLabel: 'Abbrechen', confirmLabel: 'Löschen', danger: true }, () => modal, () => { ran += 1; });
  assert.deepEqual([cancel.text, cancel.active, confirm.text, confirm.active, confirm.btnClass], ['Abbrechen', true, 'Löschen', false, 'btn-danger']);
  cancel.trigger();
  assert.deepEqual([hidden, ran], [1, 0]);
  confirm.trigger();
  assert.deepEqual([hidden, ran], [2, 1]);

  const [, warn] = confirmButtons({ cancelLabel: 'c', confirmLabel: 'w', danger: false }, () => modal, () => {});
  assert.deepEqual([warn.active, warn.btnClass], [true, 'btn-warning']);
});

test('backendCancelLabel reads the label of the top frame when the iframe has none', () => {
  assert.equal(backendCancelLabel({ TYPO3: { lang: { 'button.cancel': 'Abbrechen' } } }), 'Abbrechen');
  assert.equal(backendCancelLabel({ top: { TYPO3: { lang: { 'button.cancel': 'Annuler' } } } }), 'Annuler');
  assert.equal(backendCancelLabel({}), 'Cancel');
  assert.equal(backendCancelLabel({ get top() { throw new Error('cross-origin'); } }), 'Cancel');
});
