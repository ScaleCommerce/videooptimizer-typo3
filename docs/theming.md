[← README](../README.md)

# Theme integration

## Templates and styles

CSS and the player script (lightbox, facade, native player) are added by the element templates, only on pages that use
them: no build step, no TypoScript to include. Override templates by adding higher indexes to
`plugin.tx_videooptimizer.view` (`templateRootPaths`, `partialRootPaths`, `layoutRootPaths`) in your own site set.

With the site's frontend Content Security Policy enabled, the extension allows the VideoOptimizer hosts it needs:
images from `poster.videooptimizer.eu`, `*.cdn.videooptimizer.eu` and `api.videooptimizer.eu`, media and connections
to `*.cdn.videooptimizer.eu` (plus `blob:` media for hls.js) and frames from `*.videooptimizer.eu`.

## Pause/play button (WCAG 2.2.2)

The hero background video and native players that start by themselves get a pause/play button
(`.vo-toggle`), so visitors can stop moving content that plays longer than five seconds
(WCAG 2.2.2 Pause, Stop, Hide). Themes that bring their own control can opt out:

- **Per site:** `videooptimizer.playbackToggle: false` in the site settings. The button markup is then not
  rendered at all.
- **Per video or page area:** the HTML attribute `data-vo-no-toggle` on the `<video>` or `<iframe>` or on any
  enclosing element (e.g. a `<section>` or `<body>`) removes the button for every video inside, whatever the
  site setting says. The attribute works by its presence; its value is ignored.

Everything else stays as it is: reduced motion and data saver still keep the videos still (an autoplaying
hosted hero without the button then keeps showing its poster). The hosted hero iframe cannot be paused from
outside; a theme control can only remove it.

**Theme controls.** A theme control that pauses a video sets `data-vo-user-paused` on the `<video>` or
`<iframe>` (presence counts, the value is ignored). The extension then never starts that element by itself:
no autoplay when the source is attached, no play while scrolling, no resume when it scrolls back into view;
a hosted hero carrying it when the page loads keeps its poster. Playing the video again (through the
extension's button, or any `play` of an autoplaying native video) removes the attribute, and the automatic behaviour
applies again.

```js
video.pause();
video.setAttribute('data-vo-user-paused', '');
```

> **Accessibility:** without the button, the theme must provide another way to pause moving content that
> plays longer than five seconds (WCAG 2.2.2).

Overridden `Hero.html` or `Partials/NativeVideo.html` templates must render the button only when
`{playbackToggle}` (hero) or `{surface.playbackToggle}` (native player) is set, for the site setting to apply;
`data-vo-no-toggle` works with them as they are.

Flush the frontend caches after changing `videooptimizer.structuredData` or `videooptimizer.playbackToggle`:
pages already in the page cache keep their old markup until then.
