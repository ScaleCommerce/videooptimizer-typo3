// Frontend of the VideoOptimizer content elements (ES module, loaded with type="module"):
// native player (hls.js loaded only when needed), click-to-play facade, lightbox dialog and the
// background video of the hero, chapters and the floating mini player. The hosted player stays a plain iframe.
// The sub-modules are imported with a version stamp the server computes from all module files
// (data-vo-version on this script's tag), so a browser cache that keeps JavaScript for a year, or a
// TYPO3 that rewrites the entry's file name, cannot pair a new entry with an old sub-module. Without
// the attribute the version query of the entry URL is used.
const stamp = document.querySelector('script[type="module"][data-vo-version]')?.getAttribute('data-vo-version') ?? '';
const version = /^[0-9a-f]{6,64}$/.test(stamp) ? '?v=' + stamp : new URL(import.meta.url).search;
const [
    {
        attachVideoSource,
        applyTracks,
        autoplayWhileVisible,
        bindHostedToggle,
        bindPlaybackToggle,
        destroyVideoSource,
        hostedHeroStarts,
        markUnavailable,
        motionReduced,
        nameVideo,
        observeVisibility,
        playbackToggleFor,
        userPaused,
    },
    { parseConfig, safeUrl },
    { initChapters },
    { bindMiniPlayer, keepsPlayingWhenHidden },
] = await Promise.all([
    import('./video-source.js' + version),
    import('./native-config.js' + version),
    import('./chapters.js' + version),
    import('./mini-player.js' + version),
]);

// Play while scrolling: start at this share of the player in view, pause below it.
const SCROLL_THRESHOLD = 0.5;

const IFRAME_ALLOW = 'autoplay; fullscreen; picture-in-picture';

let dialog = null;
let lastTrigger = null;

function applyStartTime(video, start) {
    if (start > 0) {
        video.addEventListener(
            'loadedmetadata',
            () => {
                video.currentTime = start;
            },
            { once: true }
        );
    }
}

/**
 * Configures a <video> and attaches its source. `click` = the visitor asked for playback (facade,
 * lightbox): playback starts at once and with sound, otherwise autoplay is muted and only while the
 * video is visible. Returns a function that tears everything down.
 */
function setUpVideo(video, wrap, cfg, { click = false, shouldPlay = () => false, still = false, skipAutoplay = () => false, onUnplayable = null } = {}) {
    video.controls = cfg.controls;
    video.loop = cfg.loop;
    video.muted = click ? false : cfg.muted || cfg.autoplay;
    video.autoplay = false;
    video.playsInline = true;
    video.preload = click ? 'auto' : cfg.preload;
    if (cfg.poster) {
        video.poster = cfg.poster;
    }
    nameVideo(video, cfg.title);
    if (!cfg.controls) {
        video.setAttribute('tabindex', '-1');
    }
    applyStartTime(video, cfg.start);
    applyTracks(video, cfg.tracks);

    let stopAutoplay = null;
    let gone = false;
    const attached = attachVideoSource(
        video,
        { hls: cfg.hls, mp4: cfg.mp4 },
        {
            autoplay: click,
            deferLoad: !click,
            shouldPlay,
            onUnplayable: () => (onUnplayable ?? (() => markUnavailable(wrap, video, cfg.unavailable)))(),
        }
    );
    // With reduced motion / data saver nothing starts by itself (`still`).
    if (!click && !still && cfg.autoplay) {
        attached.then(() => {
            if (!gone && !skipAutoplay()) {
                stopAutoplay = autoplayWhileVisible(
                    video,
                    wrap,
                    cfg.scroll ? SCROLL_THRESHOLD : undefined,
                    () => !keepsPlayingWhenHidden(wrap.closest('[data-vo-mini]'))
                );
            }
        });
    }

    const teardown = () => {
        gone = true;
        stopAutoplay?.();
        destroyVideoSource(video);
        video.pause();
        video.removeAttribute('src');
        video.load();
    };
    teardown.attached = attached;
    return teardown;
}

function buildNativePlayer(cfg) {
    const wrap = document.createElement('div');
    wrap.className = 'vo-native vo-native--fill' + (cfg.cover ? ' vo-native--cover' : '');
    const video = document.createElement('video');
    video.className = 'vo-native__video';
    if (cfg.accent) {
        wrap.style.setProperty('--vo-accent', cfg.accent);
    }
    wrap.appendChild(video);
    const teardown = setUpVideo(video, wrap, cfg, { click: true });
    return { element: wrap, video, teardown };
}

function buildIframe(src, title) {
    const iframe = document.createElement('iframe');
    iframe.className = 'vo-player';
    iframe.title = title || '';
    iframe.allow = IFRAME_ALLOW;
    iframe.setAttribute('allowfullscreen', '');
    iframe.src = src;
    return { element: iframe, video: null, teardown: () => iframe.removeAttribute('src') };
}

/** Player for a trigger: native when it carries a usable config, else the hosted iframe. */
function buildPlayer(trigger, embedAttribute = 'data-vo-embed') {
    const cfg = parseConfig(trigger.getAttribute('data-vo-native'));
    if (cfg) {
        return buildNativePlayer(cfg);
    }
    const src = safeUrl(trigger.getAttribute(embedAttribute) || '');
    return src ? buildIframe(src, trigger.getAttribute('data-vo-title') || '') : null;
}

// ---------------------------------------------------------------------------------------------
// Lightbox
// ---------------------------------------------------------------------------------------------

let teardownPlayer = null;
let inertElements = [];

// Escape closes the lightbox wherever the focus is inside this document (close button, native
// controls). Focus inside a cross-origin iframe never reaches the page: browsers give the iframe
// the keyboard there, so the close button and the backdrop remain the way out.
function onKeydown(event) {
    if (event.key === 'Escape' && dialog) {
        event.preventDefault();
        event.stopPropagation();
        closeLightbox();
    }
}

// showModal() already makes the page inert in current browsers; this covers the rest explicitly
// (and screen readers that ignore the top layer).
function inertPage(except) {
    inertElements = [...document.body.children].filter(
        (element) => element !== except && !element.hasAttribute('inert') && !['SCRIPT', 'STYLE', 'LINK'].includes(element.tagName)
    );
    inertElements.forEach((element) => element.setAttribute('inert', ''));
}

function restorePage() {
    inertElements.forEach((element) => element.removeAttribute('inert'));
    inertElements = [];
}

function closeLightbox() {
    if (!dialog) {
        return;
    }
    const current = dialog;
    dialog = null;
    teardownPlayer?.();
    teardownPlayer = null;
    document.removeEventListener('keydown', onKeydown, true);
    restorePage();
    if (current.open) {
        current.close();
    }
    current.remove();
    if (lastTrigger && typeof lastTrigger.focus === 'function' && document.contains(lastTrigger)) {
        lastTrigger.focus();
    }
    lastTrigger = null;
}

function openLightbox(player, title, closeLabel, trigger) {
    closeLightbox();
    lastTrigger = trigger;

    const el = document.createElement('dialog');
    el.className = 'vo-lightbox';
    if (title) {
        el.setAttribute('aria-label', title);
    }
    const frame = document.createElement('div');
    frame.className = 'vo-lightbox__frame';
    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'vo-lightbox__close';
    closeBtn.setAttribute('data-vo-close', '');
    closeBtn.setAttribute('aria-label', closeLabel || 'Close');
    closeBtn.textContent = '×';
    frame.appendChild(closeBtn);
    frame.appendChild(player.element);
    el.appendChild(frame);

    // Native close (ESC key) and backdrop clicks.
    el.addEventListener('close', () => {
        if (dialog === el) {
            closeLightbox();
        }
    });
    el.addEventListener('click', (event) => {
        if (event.target === el) {
            closeLightbox();
        }
    });

    document.body.appendChild(el);
    dialog = el;
    teardownPlayer = player.teardown;
    inertPage(el);
    document.addEventListener('keydown', onKeydown, true);
    // The floating mini player steps aside while the lightbox is open.
    document.dispatchEvent(new CustomEvent('vo:lightbox-open'));
    el.showModal();
    // Focus starts on the close button, not inside an iframe, so Escape works right away.
    closeBtn.focus();
}

// ---------------------------------------------------------------------------------------------
// Click handling
// ---------------------------------------------------------------------------------------------

document.addEventListener('click', (event) => {
    const target = event.target;
    if (!target || !target.closest) {
        return;
    }

    if (target.closest('[data-vo-close]')) {
        event.preventDefault();
        closeLightbox();
        return;
    }

    // Click-to-play surface of single/detail: poster with play button.
    const surface = target.closest('[data-vo-surface]');
    if (surface && target.closest('[data-vo-play]')) {
        const mode = surface.getAttribute('data-vo-surface');
        const player = buildPlayer(surface);
        if (!player) {
            return;
        }
        event.preventDefault();
        if (mode === 'lightbox' && typeof HTMLDialogElement !== 'undefined') {
            openLightbox(
                player,
                surface.getAttribute('data-vo-title') || '',
                surface.getAttribute('data-vo-close-label') || '',
                target.closest('[data-vo-play]')
            );
            return;
        }
        surface.replaceChildren(player.element);
        surface.classList.add('vo-surface--playing');
        const focusable = player.video ?? player.element;
        // A <video> without controls is not focusable on its own.
        if (focusable.tagName === 'VIDEO' && !focusable.controls) {
            focusable.setAttribute('tabindex', '-1');
        }
        focusable.focus({ preventScroll: true });
        return;
    }

    // Cards, list rows and hero button that open the lightbox.
    const trigger = target.closest('[data-vo-lightbox]');
    if (!trigger || typeof HTMLDialogElement === 'undefined') {
        return;
    }
    const player = buildPlayer(trigger);
    if (!player) {
        // Not an allowed player URL: let the link behave normally.
        return;
    }
    event.preventDefault();
    openLightbox(
        player,
        trigger.getAttribute('data-vo-title') || '',
        trigger.getAttribute('data-vo-close-label') || '',
        trigger
    );
});

// ---------------------------------------------------------------------------------------------
// Native players in the page: directly shown elements and the hero background
// ---------------------------------------------------------------------------------------------

/**
 * A native player that starts by itself (autoplay): reduced motion / data saver keep it still (poster,
 * the visitor starts it), and the pause/play button (WCAG 2.2.2) is wired to it. Without a button
 * (site setting off, or data-vo-no-toggle) the player behaves the same, only nothing is wired.
 */
function setUpAutoplaying(video, wrap, cfg, button, onUnplayable = null) {
    // A theme control that paused the video (data-vo-user-paused) keeps it paused: autoplayWhileVisible
    // does not start it, and the button starts in the play state.
    const still = motionReduced();
    let toggle = null;
    const teardown = setUpVideo(video, wrap, cfg, {
        still,
        // A click on the button before the source is ready is honoured once it is ...
        shouldPlay: () => toggle?.shouldPlay() ?? false,
        // ... and a pause before the attach is not overridden by autoplay.
        skipAutoplay: () => toggle?.wantsPause() ?? false,
        onUnplayable,
    });
    if (button) {
        toggle = bindPlaybackToggle(
            video,
            button,
            teardown.attached,
            {
                play: button.getAttribute('data-vo-label-play') || 'Play video',
                pause: button.getAttribute('data-vo-label-pause') || 'Pause video',
            },
            cfg.autoplay && !still && !userPaused(video)
        );
    }
    return teardown;
}

function initDirect(wrap) {
    const cfg = parseConfig(wrap.getAttribute('data-vo-native'));
    const video = wrap.querySelector('video');
    if (!cfg || !video || wrap.hasAttribute('data-vo-ready')) {
        return;
    }
    wrap.setAttribute('data-vo-ready', '');
    const button = playbackToggleFor(video, wrap.querySelector('[data-vo-toggle]'));
    let state = null;
    const setUp = () => (state ??= cfg.autoplay ? setUpAutoplaying(video, wrap, cfg, button) : setUpVideo(video, wrap, cfg));
    // Other modules (chapters) attach the source on demand through this.
    wrap.__voStart = setUp;
    // The source is attached shortly before the player scrolls into view, so hls.js is only
    // downloaded when a player is (nearly) visible; play while scrolling waits until it is half in view.
    let stop = null;
    stop = observeVisibility(
        wrap,
        (visible) => {
            if (visible) {
                stop?.();
                setUp();
            }
        },
        cfg.scroll ? '0px' : '300px',
        cfg.scroll ? SCROLL_THRESHOLD : 0
    );
}

function initHero(video) {
    const cfg = parseConfig(video.getAttribute('data-vo-native'));
    if (!cfg || video.hasAttribute('data-vo-ready')) {
        return;
    }
    video.setAttribute('data-vo-ready', '');
    cfg.controls = false;
    const section = video.closest('.vo-hero');
    const button = playbackToggleFor(video, section?.querySelector('[data-vo-toggle]'));
    setUpAutoplaying(video, section ?? video, cfg, button, () => {
        video.removeAttribute('src');
        button?.setAttribute('hidden', '');
    });
}

// Hosted hero: the iframe is only loaded here (reduced motion / data saver: not before the visitor
// presses play, so no autoplay video is fetched first). The button swaps it for the poster; without a
// button an autoplaying hero keeps showing the poster under reduced motion.
function initHostedHero(frame) {
    const src = safeUrl(frame.getAttribute('data-vo-src') || '');
    if (!src || !frame.parentNode) {
        return;
    }
    const button = playbackToggleFor(frame, frame.closest('.vo-hero')?.querySelector('[data-vo-toggle]'));
    bindHostedToggle(
        frame,
        button,
        src,
        {
            play: button?.getAttribute('data-vo-label-play') || 'Play background video',
            pause: button?.getAttribute('data-vo-label-pause') || 'Pause background video',
        },
        hostedHeroStarts(src, !!button, motionReduced(), userPaused(frame))
    );
}

// Floating mini player of single/split/spotlight/chapters (direct presentation).
function initMini(media) {
    if (media.hasAttribute('data-vo-mini-ready')) {
        return;
    }
    media.setAttribute('data-vo-mini-ready', '');
    const video = media.querySelector('.vo-native video');
    const frame = media.querySelector('iframe.vo-player');
    const src = frame ? safeUrl(frame.getAttribute('src') || '') : '';
    bindMiniPlayer(media, { video, frame: src ? frame : null, hostedSrc: src });
}

function init() {
    // First: the mini player wraps the video's play()/muted/currentTime before the players set up.
    document.querySelectorAll('.vo-media[data-vo-mini]').forEach(initMini);
    document.querySelectorAll('.vo-native[data-vo-native]').forEach(initDirect);
    document.querySelectorAll('video[data-vo-hero]').forEach(initHero);
    document.querySelectorAll('iframe[data-vo-src]').forEach(initHostedHero);
    document.querySelectorAll('[data-vo-chapters]').forEach((root) => initChapters(root, safeUrl));
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}
