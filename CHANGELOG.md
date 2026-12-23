# Changelog

All notable changes to this package. Format: [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), versioning: [SemVer](https://semver.org/).

## [Unreleased]

## [2.4.5] - 2026-12-23

### Added
- `UPGRADE.md`: what existing installations have to do, per version ([#45](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/45))

### Changed
- Library form: a library that uses all resolutions can be narrowed with resolutions the plan does not include still selected, the API accepts them now ([#46](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/46))

## [2.4.4] - 2026-12-23

### Upgrade
- Removing a codec or resolution of a library in the module now asks first, because the API deletes those files from all videos of the library at once; check editor groups with "Manage libraries and videos" ([#43](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/43))

### Changed
- README rewritten, reference documentation moved to [docs/](https://github.com/ScaleCommerce/videooptimizer-typo3/tree/main/docs), new extension description ([#44](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/44))

### Fixed
- Library form: codecs and resolutions are only sent when changed, and options added elsewhere meanwhile are kept, judged by the current state instead of cached data ([#43](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/43))
- Library form: removing codecs or resolutions asks on a confirmation page first, naming them as the form does, and the hints say that the files are deleted ([#43](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/43))
- Library form: a library with several codecs lost all but one when a codec was chosen ([#43](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/43))
- Library form: a library that uses all resolutions showed none as selected ([#43](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/43))
- Library form: narrowing a library that uses all resolutions names resolutions the plan does not include instead of failing with an API error ([#43](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/43))

## [2.4.3] - 2026-12-17

### Added
- Extension icon `Resources/Public/Icons/Extension.svg` for the TYPO3 Extension Repository (TER) and the Extensions module ([#41](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/41)).
- Support address support@scale.sc in `ext_emconf.php` and `composer.json` ([#41](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/41)).
- README: installation, upgrade and removal without Composer (classic mode, TER) ([#41](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/41)).

### Changed
- `ext_emconf.php` description aligned with `composer.json`, both name the eight content elements ([#41](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/41)).
- `composer.json` `support.docs` points to the documentation instead of the API host ([#41](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/41)).
- README: the highlights name all eight content elements; the grid shows 12 videos by default, not at most ([#41](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/41)).

## [2.4.2] - 2026-12-11

### Changed
- URL import: the API's refusal of a YouTube link is shown as information with a text that explains why it cannot be imported and what to do instead, no longer as an error ([#39](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/39)).
- Video list and video detail: the "Thumbnail" action is now "Change preview image" and is offered only for ready videos to users who may manage videos ([#40](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/40)).
- Preview image page: each frame shows a loading state until its image has arrived and a "could not be loaded" state when it fails; frames are shown whole (portrait and square ones no longer cropped) ([#40](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/40)).

## [2.4.1] - 2026-12-01

### Upgrade
- Sites that override `Hero.html` or `Partials/NativeVideo.html` must render the pause/play button only when `{playbackToggle}` (hero) or `{surface.playbackToggle}` (native player) is set, otherwise the site setting `videooptimizer.playbackToggle` has no effect for them ([#38](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/38)).

### Added
- Site setting `videooptimizer.playbackToggle` (default on) and the HTML attribute `data-vo-no-toggle` on a video or any ancestor to leave out the pause/play button of hero background videos and autoplaying native players when the theme provides its own (WCAG 2.2.2) ([#38](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/38)).
- Theme controls that pause a video set `data-vo-user-paused` on the `<video>` or `<iframe>`; the extension then never starts it by itself (autoplay, play while scrolling) until it is played again ([#38](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/38)).

### Changed
- An autoplaying hosted hero without a pause/play button keeps showing its poster with reduced motion or data saver instead of starting the video ([#38](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/38)).

## [2.4.0] - 2026-11-29

### Upgrade
- Content element forms: the fields of the *Player options* tab are grouped in palettes (`voMode`, `voPlayback`, `voScroll`, `voStart`, `voFormat`, hero `voHeroText|voHeroCta|voHeroLook`, `voCta`, `voSelection`); site packages that position own fields with `after:vo_subtitle_lang`, `after:vo_autoplay` or similar must use the palette name or the new order. The five hero/split/single fields were moved from `addToAllTCAtypes()` into the record type definitions ([#35](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/35)).
- Content element forms: *play while scrolling* and *mini player* are hidden unless the presentation is *direct*, the focal point unless the format is not *original*, the hero button label when the button is off; stored values stay and the frontend output is unchanged ([#35](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/35)).
- New columns `vo_item_count` and `vo_tag_filter` (Video Grid / List): run **System → Maintenance → Analyze Database Structure** (or `extension:setup`); existing elements keep their 12 / 24 videos without a tag filter ([#35](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/35)).
- Backend module: the actions `rename`, `setTags` and `setMetadata` are replaced by `video` (details page) and `updateVideo` (one form), `editLibrary` is new (Modules.php); the `manage` permission covers them. Template overrides of the module must follow the new templates and partials `Partials/Module/*` ([#35](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/35)).

### Added
- Module: DocHeader buttons for *Create a new library*, *Upload* and *Import from URL*; library and video row actions in a dropdown; edit library and video details on their own page with Save in the DocHeader ([#35](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/35)).
- Module: one banner with a link to the extension configuration when the token is missing or rejected, on every page; create, edit, upload and delete forms are not shown without the matching permission ([#35](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/35)).
- Video Grid / List: *Number of videos* (1-48) and *Only videos with these tags* ([#35](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/35)).
- Playwright end-to-end tests with a fake API (module in en/de, flows, upload, rejected token, editor, frontend players, axe-core, dark mode), `just e2e` in the dev environment, GitHub Actions job and an optional nightly live smoke (secret `VO_E2E_TOKEN`) ([#36](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/36)).
- Test mode of the API client: `VO_E2E_API_BASE` is honoured only in the application context `Testing` or `Development/E2E`, only for loopback hosts and `host.docker.internal`; production behaviour is unchanged ([#36](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/36)).
- `videooptimizer:demo --update-video` points the existing samples at the current demo video, `--purge-e2e` removes test elements (Development context only) ([#36](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/36)).

### Changed
- Module: resolutions are chosen with checkboxes, the upload shows a Bootstrap progress bar, no gap above the page title ([#35](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/35)).
- Content element forms: player options in palettes, toggles for the on/off options, options hidden when they do not apply ([#35](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/35)).
- German and English texts: no "(s)" plurals in the module ([#35](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/35)).

### Fixed
- Module: a video without a title can still get tags and metadata saved ([#35](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/35)).
- Module: the video details page offers the thumbnail link only for media-managed libraries ([#35](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/35)).
- Module: green status badges meet the WCAG AA contrast ([#35](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/35)).
- Module: what you typed into a form (library, upload, URL import, metadata, subtitles) is still there after a validation or API error, kept in the backend session for one redirect ([#34](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/34)).

## [2.3.1] - 2026-11-29

### Upgrade
- The backend icons (module, content elements) now carry explicit colors (violet `#8347EA`); browsers cache backend icons in `localStorage` (`t3-icon_videooptimizer-*`), so editors see the old black icons until they clear the site data or log in from a fresh profile ([#30](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/30)).
- Video Hero: existing heroes show their header as headline (header layout "Hidden" keeps the video title) and the eyebrow has no default text any more; elements that relied on the "VideoOptimizer" eyebrow must set one ([#33](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/33)).
- Idle native players (`deferLoad`) set `preload="none"` and attach hls.js only on the first play (starting at the position set before, e.g. by a chapter click); scripts that read `video.__voHls.media` before playback find it unset ([#33](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/33)).
- Processing placeholders (`Partials/Card.html`, `Partials/Processing.html`) no longer render a poster image; overridden partials keep working ([#33](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/33)).
- Extension configuration: category `basic` with labels from the language files (`LLL:` keys `extconf.*`, TYPO3 14 shows them in English); the setting names are unchanged ([#33](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/33)).
- New module action `createSubtitleLanguage` (Modules.php); the `manage` permission covers it ([#32](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/32)).

### Added
- Module: add a subtitle language (code + label) on the subtitles page, so subtitles can be uploaded in an organization without languages ([#32](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/32)).
- Module: translated hint where to enter the token when it is missing or rejected (401) ([#33](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/33)).

### Changed
- Module: content elements and the module use explicit violet icons; the module icon is the VO tile ([#30](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/30)).
- Module: confirm dialogs name the action instead of "OK" and use the danger color for deletes ([#33](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/33)).
- Hero: the element header is the headline (header layout "Hidden" keeps the video title); no default eyebrow ([#33](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/33)).
- Extension configuration labels come from the language files (TYPO3 14 renders them in English) ([#33](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/33)).

### Fixed
- Module: forms, summaries and the thumbnail page are readable in the dark color scheme ([#30](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/30)).
- Module: creating a library waits up to 45 s; after a timeout or a 502/503/504 the cached lists are flushed and a warning asks to check the list before retrying, instead of a network error that led to duplicates ([#31](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/31)).
- Grid/list cards and the hero placeholder of a processing video no longer render a broken image ([#33](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/33)).
- Module: the current thumbnail is re-fetched after "set as thumbnail" (cache buster) ([#33](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/33)).
- Module: the upload form is cleared after a browser upload (no double upload) ([#33](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/33)).
- Module: no empty "resolutions" fragment in the video summary; German terms "Kodierung"/"Kodierqualität" used consistently ([#33](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/33)).
- Library tiles show the full name as tooltip ([#33](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/33)).
- Idle native players no longer show the browser's loading spinner over the poster and load no MP4 data before playback; a position set before the first play is kept ([#33](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/33)).

### Known issues
- Form input is lost after a validation error in the backend module ([#34](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/34)).

## [2.3.0] - 2026-11-29

### Upgrade
- Build pagination links of the video list with `f:link.action` (cHash); a cursor without a valid cHash now shows page 1.

### Security
- Video list: a cursor without a valid cHash shows page 1 instead of calling the API and poisoning the page cache ([#29](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/29)).

## [2.2.1] - 2026-11-29

### Upgrade
- Scene buttons of "Video Chapters" no longer carry an `aria-label` (the visible text is the name); custom chapters templates that print `{scene.aria}` must drop it, the `aria` key is gone from `Scenes::build()` ([#26](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/26)).
- Native `<video>` elements are named with `aria-label` (video title) instead of `title`; the "cannot be played" notice is a `<span class="vo-native__notice" role="status">` inside the player (was `::after` of `.vo-native--unavailable` with `data-vo-unavailable`): custom CSS/templates that targeted the old markup must follow ([#24](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/24)).

### Fixed
- Video browser: tiles show the full title (or the UUID) as tooltip; the title is clamped to two lines ([#28](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/28)).
- Chapter scene buttons: the accessible name is the visible text (time, then label, e.g. "0:10 Intro") instead of "Intro · 0:10" (WCAG 2.5.3) ([#26](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/26)).
- Hosted mini player: tabbing onto the iframe (a blur right after a key press) no longer counts as started playback; clicks and touch taps still do ([#25](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/25)).
- The `<video>` built by the facade/lightbox click has an accessible name (`aria-label`, the video title), like the directly rendered one; the "cannot be played" notice is text in a `role="status"` element and announced ([#24](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/24)).
- Backend upload: a part PUT that the storage answers with a 4xx other than 408/429 (e.g. an expired presigned URL) is no longer retried; the error shows the HTTP status ([#27](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/27)).

### Changed
- CI runs the GitHub actions and the JavaScript toolchain on Node.js 24 ([#23](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/23)).

## [2.2.0] - 2026-11-28

### Upgrade
- Frontend CSP of the site: if you replaced the extension's CSP mutations, allow `img-src https://api.videooptimizer.eu`; `Js/chapters.js` and `Js/mini-player.js` are new sub-modules of `Js/videooptimizer.js` (copy them along when you serve the JavaScript yourself).
- Run `extension:setup` (or System > Maintenance > Analyze Database Structure) for the new `tt_content` columns (`vo_eyebrow`, `vo_caption`, `vo_split_side`, `vo_cta_label`, `vo_cta_link`, `vo_scene_count`, `vo_scene_titles`, `vo_format`, `vo_focus_x`, `vo_focus_y`, `vo_scroll_play`, `vo_mini_player`), then `cache:flush`. New columns get 50 (focal point) and 5 (scenes) as default through `ext_tables.sql`. Re-run `extension:setup` if the Install Tool's database analyzer still lists the new columns.

### Changed
- Autoplaying native players (hero, single, ...) now pause once less than 25 % of them is visible (was: only when completely out of view) ([#21](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/21)).
- The video list shows ready videos only and fills a page from up to three API calls (each asks only for the missing number), so it is never empty while older ready videos exist and never exceeds the page size; the cursor stays exact ([#18](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/18)).
- The list cursor from the URL is validated strictly (base64 charset, at most 200 characters); an invalid one shows the first page ([#18](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/18)).
- During an API outage elements say "temporarily unavailable" instead of "not found" (visible to developers and backend users) ([#18](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/18)).

### Added
- Floating mini player (single, split, spotlight, chapters; direct presentation): after the visitor started playback (any play, unmute or seek that the plugin did not make itself, which includes the native control bar, or a press on a scene button; never autoplay or play while scrolling) and the player scrolls out of view it is pinned bottom right (320 px, from 600 px viewport width) with a close button (Escape works too, focus returns to the player); it steps aside while a lightbox is open; native closing pauses, hosted closing stops the iframe and restores it on return; a placeholder keeps the page height and nothing is moved in the DOM; with play while scrolling the video is pinned instead of paused once the visitor took over ([#22](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/22)).
- Play while scrolling (single, split, spotlight, chapters; native player shown directly): starts muted at 50 % visible, pauses below it, a pause by the visitor sticks, hls.js attaches only then; not with reduced motion or data saver ([#21](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/21)).
- Format option (original, 16:9, 9:16, 1:1, 4:5, 21:9) with focal point on single, split and spotlight: the surface takes the ratio and the video/poster fills it (`object-fit: cover`, `object-position`; hosted `fit=cover`); 9:16 and 4:5 are capped at 420 px wide; with a format the player sits in a `.vo-media` wrapper ([#20](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/20)).
- Split, spotlight and chapters follow the header palette of the record: header type (100 hides it), header link, sub header and position, like the core Header partials ([#18](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/18)).
- Content element "Video Chapters": the player with a row of scene previews (3-10 of the video's ten thumbnails, start times from the exact duration, optional titles); a click jumps to the scene and plays, native and hosted ([#19](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/19)).
- Frontend CSP: `img-src https://api.videooptimizer.eu` for the scene previews, which the API redirects to `*.cdn.videooptimizer.eu` ([#19](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/19)).
- Content elements "Video Split" (video next to eyebrow, headline, rich text and button, left or right) and "Video Spotlight" (centered video with eyebrow, headline and caption) ([#18](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/18)).

## [2.1.0] - 2026-11-28

### Upgrade
- Run `extension:setup` (or System > Maintenance > Analyze Database Structure) for the new `tt_content` columns `vo_player_mode` and `vo_presentation`, then `cache:flush`. Existing elements keep the hosted player, shown directly.
- `Js/videooptimizer.js` is an ES module now: custom templates that load it must add `type="module"` (`<f:asset.script ... type="module" />`).
- The 2.0.0 rule `@media (prefers-reduced-motion) { .vo-hero__media { display: none } }` is gone. Overridden `Hero.html` templates must switch the hosted iframe to `data-vo-src` plus a `<noscript>` iframe, add the `data-vo-toggle` button and load `Js/videooptimizer.js` as a module with `data-vo-version="{assetVersion}"` ([#17](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/17)).

### Changed
- Hosted heroes and the hosted facade/lightbox now also call `GET /embed` (poster `srcset`, cached with the video) ([#16](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/16)).
- The hosted hero iframe is loaded by `Js/videooptimizer.js` (a `<noscript>` iframe plays without JavaScript); with reduced motion it loads only after play ([#17](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/17)).
- Theme `controls: false` only applies to directly shown, muted autoplaying videos (not to facade, lightbox or cards), `interactive: false` only to directly shown autoplaying players ([#14](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/14)).

### Added
- Accessibility: pause/play button on every autoplaying native player (hero and single/detail) and on the hosted hero (swaps the iframe for the poster); prefers-reduced-motion and data saver keep them still; lightbox `<dialog>` closes with Escape and starts on the close button, the page behind is inert; ([#17](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/17)).
- Responsive posters: `posterSrcset` as `srcset` + `sizes` on the hero and facade poster; the hero preloads its poster with `fetchpriority="high"` ([#16](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/16)).
- JSON-LD `uploadDate` from the embed config when it was loaded for the element, else `created_at` ([#16](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/16)).
- Subtitle tracks of the video as `<track>` elements (language, label, kind; `default` from the API or the element's subtitle language) with `crossorigin="anonymous"` on the native player ([#15](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/15)).
- Player theme from `GET /embed` applied to the native player: control bar, autoplay (muted), loop, preload (`auto` capped at `metadata`) and accent color as `--vo-accent`; options set on the element win ([#14](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/14)).
- Native player per content element (`<video>`, hls.js light loaded only when needed, native HLS on Safari, MP4 fallback that keeps position and playing state) next to the hosted iframe ([#13](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/13)).
- Presentation of single/detail elements: direct, click-to-play facade or lightbox; grid, list and the hero button open the native player in the lightbox ([#13](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/13)).
- Native hero: background `<video>` that plays only while visible ([#13](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/13)).
- Frontend CSP mutations (effective with the site's frontend CSP): `img-src`/`media-src`/`connect-src` `https://*.cdn.videooptimizer.eu`, `img-src https://poster.videooptimizer.eu`, `media-src blob:`, `frame-src https://*.videooptimizer.eu` ([#13](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/13)).
- hls.js light 1.7.4 bundled as `Js/vendor/hls.light-1.7.4.min.js` (Apache-2.0, license in `Js/vendor/`); a failed load logs a console warning and falls back to MP4 ([#13](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/13)).
- Grid/list cards load their embed configs in parallel (max 8); after a transport error, 429 or 5xx the rest of the request and the next minute fall back to the hosted player; such a page is cached for 60 s at most ([#13](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/13)).

## [2.0.0] - 2026-11-27

### Upgrade
- Run `cache:flush` after updating (new backend AJAX routes, wider backend CSP).
- Browser uploads PUT to the platform's object storage; the backend CSP now allows `connect-src https://object-storage.scale.sc`. For a self-hosted platform set the extension configuration `storageOrigin` to its storage origin, then `cache:flush`.

### Added
- Browser upload of videos in the module: presigned multipart straight to storage with progress, retry and cancel; the server-side form stays as fallback ([#10](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/10)).
- Status polling after upload until `ready` or `failed`, showing the API's `error` ([#10](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/10)).
- Custom poster: upload an image, pick one from the TYPO3 file list, remove it ([#10](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/10)).
- Extension configuration `storageOrigin` (default `https://object-storage.scale.sc`) ([#10](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/10)).
- Subtitle download (WebVTT) in the module ([#8](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/8)).
- Metadata editing of existing videos in the module ([#9](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/9)).
- GitHub Actions: PHP syntax, XLF parity, PHPStan and PHPUnit on PHP 8.4/8.5, JavaScript syntax and tests ([#12](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/12)).
- Unit tests for the AJAX endpoints, webhook receiver, URL checks and the content element controllers ([#12](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/12)).

### Changed
- Module video lists load 60 videos per page with "Load more" (was: at most 20 pages of 100); loaded pages survive edits ([#11](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/11)).
- Module tag filter runs on the API: several tags match videos carrying all of them (was: any of them) ([#11](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/11)).
- While videos encode, the module polls only those videos and reloads the list once one has finished ([#11](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/11)).

### Security
- Presigned storage URLs are only accepted on the configured storage origin; changing AJAX routes need module access and the custom option ([#10](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/10)).

## [1.0.5] - 2026-11-27

### Fixed
- Library changes now reach pages and cached videos of single, hero and detail elements via `vo_library_<id>` tags ([#7](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/7)).

## [1.0.4] - 2026-11-27

### Added
- Library encoding quality (performance/quality) and forced reprocess ([#4](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/4)).
- Subtitle languages can be deleted ([#5](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/5)).
- Failure reason of failed videos and URL imports in the module, pickers and page previews ([#2](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/2)).

### Fixed
- Thumbnail picker lists the frames of a video ([#1](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/1)).
- Create-library form disables add-on encodings that are not unlocked ([#3](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/3)).
- Library edit form keeps active resolutions that are no longer offered and preselects only the library's own codec and resolutions ([#3](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/3)).
- URL import explains rejected video platform links such as YouTube ([#6](https://github.com/ScaleCommerce/videooptimizer-typo3/issues/6)).

## [1.0.3] - 2026-11-27

### Changed
- API requests send a `User-Agent` with extension, TYPO3 and PHP versions and site URL.

## [1.0.2] - 2026-11-24

### Fixed
- Content element wizard group is labelled "Video" instead of the raw key.

## [1.0.1] - 2026-11-24

### Removed
- Unused translation labels.

## [1.0.0] - 2026-11-24

Initial release for TYPO3 14.3 LTS and PHP 8.4/8.5.

### Added
- Content elements: Video Hero, Video Single, Video Grid, Video List, Video Detail (site set `scalecommerce/videooptimizer`).
- Visual library picker and video picker dialog.
- Per-element player options; hero options (text, button, overlay, height, alignment).
- Backend module (System → VideoOptimizer): libraries, upload, URL import, tags, thumbnails, subtitles.
- Page-module previews for all elements.
- schema.org `VideoObject`/`ItemList` JSON-LD (`videooptimizer.structuredData`).
- Signed webhook receiver and `videooptimizer:cache:refresh` command for cache invalidation.
- Extension configuration with environment-variable fallbacks (`VO_API_TOKEN`, `VO_CACHE_TTL`, `VO_DEMO_VIDEO_UUID`, `VO_WEBHOOK_SECRET`).
- Backend permissions: manage, upload/ingest, delete/reprocess.
- Stale API cache served for up to 24 h when the API is unreachable; placeholders for videos not ready.
- English and German translations.

### Security
- API token used server-side only, never sent to the browser.
- Media URLs restricted to `https://` on `videooptimizer.eu` hosts; IDs and language codes validated.
- Backend changes require POST, form token and permission; URL import rejects private/local hosts.
- Visitors never see API error details.
- Webhook: HMAC-SHA256 signature, 5-minute replay window, duplicate detection, 1 MiB body limit.
