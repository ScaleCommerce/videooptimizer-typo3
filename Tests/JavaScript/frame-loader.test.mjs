import assert from 'node:assert/strict';
import { test } from 'node:test';
import { applyState, frameState, watchFrame } from '../../Resources/Public/JavaScript/frame-loader.js';

const container = () => {
  const classes = new Set();
  const attributes = new Map();
  return {
    classes,
    attributes,
    classList: { toggle: (name, on) => (on ? classes.add(name) : classes.delete(name)) },
    setAttribute: (name, value) => attributes.set(name, value),
    removeAttribute: (name) => attributes.delete(name),
  };
};
const texts = { loading: 'Loading frame 3 …', failed: 'Could not be loaded' };

test('frameState tells loading, loaded and failed images apart (also for already complete ones)', () => {
  assert.equal(frameState({ complete: false, naturalWidth: 0 }), 'loading');
  assert.equal(frameState({ complete: true, naturalWidth: 320 }), 'loaded');
  assert.equal(frameState({ complete: true, naturalWidth: 0 }), 'failed');
});

test('loading sets aria-busy and the loading text', () => {
  const box = container();
  const message = { textContent: '' };
  applyState(box, 'loading', texts, message);
  assert.equal(box.attributes.get('aria-busy'), 'true');
  assert.ok(box.classes.has('vo-frame--loading'));
  assert.equal(message.textContent, texts.loading);
});

test('loaded clears busy state and text', () => {
  const box = container();
  const message = { textContent: 'x' };
  applyState(box, 'loading', texts, message);
  applyState(box, 'loaded', texts, message);
  assert.equal(box.attributes.has('aria-busy'), false);
  assert.equal(box.classes.size, 0);
  assert.equal(message.textContent, '');
});

test('failed shows the failure text and is no longer busy', () => {
  const box = container();
  const message = { textContent: '' };
  applyState(box, 'loading', texts, message);
  applyState(box, 'failed', texts, message);
  assert.equal(box.attributes.has('aria-busy'), false);
  assert.ok(box.classes.has('vo-frame--failed'));
  assert.equal(message.textContent, texts.failed);
});

const frame = (img) => {
  const box = container();
  const message = { className: '', textContent: '', attributes: new Map(), setAttribute(n, v) { this.attributes.set(n, v); } };
  const listeners = {};
  img.addEventListener = (type, fn) => { listeners[type] = fn; };
  box.dataset = { voLoadingText: 'Loading frame 2 …', voFailedText: 'Frame 2 could not be loaded' };
  box.querySelector = () => img;
  box.append = () => {};
  return { box, message, listeners, doc: { createElement: () => message } };
};

test('watchFrame shows loading, then reacts to load and error events', () => {
  const img = { complete: false, naturalWidth: 0 };
  const { box, message, listeners, doc } = frame(img);
  watchFrame(box, doc);
  assert.equal(box.attributes.get('aria-busy'), 'true');
  assert.equal(message.textContent, 'Loading frame 2 …');
  img.complete = true;
  img.naturalWidth = 100;
  listeners.load();
  assert.equal(box.attributes.has('aria-busy'), false);
  assert.equal(message.textContent, '');
  listeners.error();
  assert.equal(message.textContent, 'Frame 2 could not be loaded');
});

test('watchFrame handles images that are already complete or broken before the script runs', () => {
  const ok = frame({ complete: true, naturalWidth: 50 });
  watchFrame(ok.box, ok.doc);
  assert.equal(ok.box.attributes.has('aria-busy'), false);
  assert.equal(ok.box.classes.size, 0);
  const broken = frame({ complete: true, naturalWidth: 0 });
  watchFrame(broken.box, broken.doc);
  assert.ok(broken.box.classes.has('vo-frame--failed'));
  assert.equal(broken.message.textContent, 'Frame 2 could not be loaded');
});

test('watchFrame creates no live region', () => {
  const { box, message, doc } = frame({ complete: false, naturalWidth: 0 });
  watchFrame(box, doc);
  assert.equal(message.attributes.has('role'), false);
  assert.equal(message.attributes.has('aria-live'), false);
});
