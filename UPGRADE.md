# Upgrade notes

What existing installations have to do or check, newest version first. When you skip versions, follow every section above
your current version, starting with the oldest. Versions without a section need no action beyond the normal update. All
changes: [CHANGELOG](CHANGELOG.md).

## 2.4.4

- Removing a codec or resolution of a library in the module now asks first, because the API deletes those files from all videos of the library at once; check editor groups with "Manage libraries and videos" ([#43](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/43))

## 2.4.1

- Sites that override `Hero.html` or `Partials/NativeVideo.html` must render the pause/play button only when `{playbackToggle}` (hero) or `{surface.playbackToggle}` (native player) is set, otherwise the site setting `videooptimizer.playbackToggle` has no effect for them ([#38](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/38)).

## 2.4.0

- Content element forms: the fields of the *Player options* tab are grouped in palettes (`voMode`, `voPlayback`, `voScroll`, `voStart`, `voFormat`, hero `voHeroText|voHeroCta|voHeroLook`, `voCta`, `voSelection`); site packages that position own fields with `after:vo_subtitle_lang`, `after:vo_autoplay` or similar must use the palette name or the new order. The five hero/split/single fields were moved from `addToAllTCAtypes()` into the record type definitions ([#35](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/35)).
- Content element forms: *play while scrolling* and *mini player* are hidden unless the presentation is *direct*, the focal point unless the format is not *original*, the hero button label when the button is off; stored values stay and the frontend output is unchanged ([#35](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/35)).
- New columns `vo_item_count` and `vo_tag_filter` (Video Grid / List): run **System → Maintenance → Analyze Database Structure** (or `extension:setup`); existing elements keep their 12 / 24 videos without a tag filter ([#35](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/35)).
- Backend module: the actions `rename`, `setTags` and `setMetadata` are replaced by `video` (details page) and `updateVideo` (one form), `editLibrary` is new (Modules.php); the `manage` permission covers them. Template overrides of the module must follow the new templates and partials `Partials/Module/*` ([#35](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/35)).

## 2.3.1

- The backend icons (module, content elements) now carry explicit colors (violet `#8347EA`); browsers cache backend icons in `localStorage` (`t3-icon_videooptimizer-*`), so editors see the old black icons until they clear the site data or log in from a fresh profile ([#30](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/30)).
- Video Hero: existing heroes show their header as headline (header layout "Hidden" keeps the video title) and the eyebrow has no default text any more; elements that relied on the "VideoOptimizer" eyebrow must set one ([#33](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/33)).
- Idle native players (`deferLoad`) set `preload="none"` and attach hls.js only on the first play (starting at the position set before, e.g. by a chapter click); scripts that read `video.__voHls.media` before playback find it unset ([#33](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/33)).
- Processing placeholders (`Partials/Card.html`, `Partials/Processing.html`) no longer render a poster image; overridden partials keep working ([#33](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/33)).
- Extension configuration: category `basic` with labels from the language files (`LLL:` keys `extconf.*`, TYPO3 14 shows them in English); the setting names are unchanged ([#33](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/33)).
- New module action `createSubtitleLanguage` (Modules.php); the `manage` permission covers it ([#32](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/32)).

## 2.3.0

- Build pagination links of the video list with `f:link.action` (cHash); a cursor without a valid cHash now shows page 1.

## 2.2.1

- Scene buttons of "Video Chapters" no longer carry an `aria-label` (the visible text is the name); custom chapters templates that print `{scene.aria}` must drop it, the `aria` key is gone from `Scenes::build()` ([#26](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/26)).
- Native `<video>` elements are named with `aria-label` (video title) instead of `title`; the "cannot be played" notice is a `<span class="vo-native__notice" role="status">` inside the player (was `::after` of `.vo-native--unavailable` with `data-vo-unavailable`): custom CSS/templates that targeted the old markup must follow ([#24](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/24)).

## 2.2.0

- Frontend CSP of the site: if you replaced the extension's CSP mutations, allow `img-src https://api.videooptimizer.eu`; `Js/chapters.js` and `Js/mini-player.js` are new sub-modules of `Js/videooptimizer.js` (copy them along when you serve the JavaScript yourself).
- Run `extension:setup` (or System > Maintenance > Analyze Database Structure) for the new `tt_content` columns (`vo_eyebrow`, `vo_caption`, `vo_split_side`, `vo_cta_label`, `vo_cta_link`, `vo_scene_count`, `vo_scene_titles`, `vo_format`, `vo_focus_x`, `vo_focus_y`, `vo_scroll_play`, `vo_mini_player`), then `cache:flush`. New columns get 50 (focal point) and 5 (scenes) as default through `ext_tables.sql`. Re-run `extension:setup` if the Install Tool's database analyzer still lists the new columns.

## 2.1.0

- Run `extension:setup` (or System > Maintenance > Analyze Database Structure) for the new `tt_content` columns `vo_player_mode` and `vo_presentation`, then `cache:flush`. Existing elements keep the hosted player, shown directly.
- `Js/videooptimizer.js` is an ES module now: custom templates that load it must add `type="module"` (`<f:asset.script ... type="module" />`).
- The 2.0.0 rule `@media (prefers-reduced-motion) { .vo-hero__media { display: none } }` is gone. Overridden `Hero.html` templates must switch the hosted iframe to `data-vo-src` plus a `<noscript>` iframe, add the `data-vo-toggle` button and load `Js/videooptimizer.js` as a module with `data-vo-version="{assetVersion}"` ([#17](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/17)).

## 2.0.0

- Run `cache:flush` after updating (new backend AJAX routes, wider backend CSP).
- Browser uploads PUT to the platform's object storage; the backend CSP now allows `connect-src https://object-storage.scale.sc`. For a self-hosted platform set the extension configuration `storageOrigin` to its storage origin, then `cache:flush`.
