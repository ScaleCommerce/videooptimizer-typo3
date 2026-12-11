/**
 * Loading and error state for the frame images of the thumbnail picker (no TYPO3 imports, unit-tested
 * with `node --test`).
 *
 * <div data-vo-frame data-vo-loading-text="Loading frame 3 …" data-vo-failed-text="Could not be loaded"><img ...></div>
 *
 * While an image loads, its container gets the class `vo-frame--loading` and `aria-busy="true"`; a failed
 * image gets `vo-frame--failed` and a visible message. Images that are already complete are handled at once.
 * The images must not use loading="lazy": Chrome reports a deferred image as complete with naturalWidth 0,
 * which would read as failed until it is scrolled into view.
 */

/** 'loaded' | 'failed' | 'loading' for an <img>-like object (complete + naturalWidth tell loaded from broken). */
export const frameState = (img) => {
  if (!img.complete) {
    return 'loading';
  }
  return img.naturalWidth > 0 ? 'loaded' : 'failed';
};

/**
 * Apply a state to a frame container. `message` is a plain element (deliberately no live region: a page
 * has many frames and each would announce itself); it is visually hidden while loading, visible on failure.
 */
export const applyState = (container, state, texts, message) => {
  container.classList.toggle('vo-frame--loading', state === 'loading');
  container.classList.toggle('vo-frame--failed', state === 'failed');
  if (state === 'loading') {
    container.setAttribute('aria-busy', 'true');
  } else {
    container.removeAttribute('aria-busy');
  }
  if (message) {
    message.textContent = state === 'loading' ? texts.loading : (state === 'failed' ? texts.failed : '');
  }
};

export const watchFrame = (container, doc = document) => {
  const img = container.querySelector('img');
  if (!img) {
    return;
  }
  const texts = { loading: container.dataset.voLoadingText || '', failed: container.dataset.voFailedText || '' };
  const message = doc.createElement('div');
  message.className = 'vo-frame__message small';
  container.append(message);
  const update = () => applyState(container, frameState(img), texts, message);
  img.addEventListener('load', update);
  img.addEventListener('error', () => applyState(container, 'failed', texts, message));
  update();
};

export const watchFrames = (root = document) => {
  root.querySelectorAll('[data-vo-frame]').forEach((container) => watchFrame(container, root.ownerDocument || root));
};

if (typeof document !== 'undefined') {
  watchFrames(document);
}
