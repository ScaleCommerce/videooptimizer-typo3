<div align="center">

# 🎬 VideoOptimizer for TYPO3

**Pick, upload and manage CDN-delivered videos — right inside the TYPO3 backend.**

[![Latest Version](https://img.shields.io/packagist/v/scalecommerce/videooptimizer-typo3.svg)](https://packagist.org/packages/scalecommerce/videooptimizer-typo3)
[![PHP](https://img.shields.io/badge/php-8.4%20%7C%208.5-777bb4.svg?logo=php&logoColor=white)](https://www.php.net/)
[![TYPO3](https://img.shields.io/badge/TYPO3-14.3%20LTS-f49700.svg?logo=typo3&logoColor=white)](https://typo3.org/)
[![License: MIT](https://img.shields.io/badge/license-MIT-green.svg)](LICENSE)

[Product](https://videooptimizer.eu/) · [API & docs](https://api.videooptimizer.eu/) · [Report a bug](https://github.com/ScaleCommerce/videooptimizer-typo3/issues)

</div>

---

Give your editors adaptive, CDN-streamed video without ever leaving TYPO3. This extension adds **ready-to-use
content elements** (hero, single video, video next to text, spotlight, video with chapters, grid, list, detail), a **visual library and video
picker**, a **backend module** to manage libraries, videos, thumbnails and subtitles, and **previews in the
page layout** — while the organization's API token stays on the server. Editors just pick a video and
publish.

> Built and maintained by **[ScaleCommerce GmbH](https://scale.sc/)**, the team behind
> [VideoOptimizer](https://videooptimizer.eu/). Part of the `scalecommerce/videooptimizer-<platform>`
> plugin family.

<div align="center">

![Library tiles and the selected video in a content element of the TYPO3 backend](https://raw.githubusercontent.com/ScaleCommerce/videooptimizer-typo3/main/docs/screenshots/library-picker.jpg)

<sub>Pick a library as a thumbnail tile, then a video from it. <i>(Only some libraries shown; the "All libraries" preview is blurred because it contains people.)</i></sub>

</div>

## ✨ Highlights

- 🧱 **Eight content elements** — `Video Hero` (full-bleed background video), `Video Single`, `Video Split`,
  `Video Spotlight`, `Video Chapters`, `Video Grid`, `Video List` (paginated) and `Video Detail`, in the
  **Video** group of the new-content-element wizard.
- 🗂️ **Visual pickers** — libraries as thumbnail tiles (with filter and keyboard support), videos in a
  dialog with thumbnail grid, title search and a "ready only" toggle. Library and video stay in sync.
- 🎛️ **Per-element player options** — autoplay, loop, muted, controls, start time, cover fit, subtitle
  language; hero options for eyebrow, subtitle, button (new tab / lightbox / link / none), overlay,
  height and alignment.
- 🛠️ **Backend module** — create, edit, reprocess and delete libraries; upload videos or import them
  from a public `https://` URL; rename, tag and delete videos; pick thumbnails; upload subtitles
  (`.vtt`/`.srt`). Native TYPO3 look, English and German.
- 👀 **Previews in the page layout** (Content → Layout) — every element shows its poster, title, duration,
  library and the options that differ from the defaults.
- 🔎 **SEO built in** — schema.org `VideoObject` / `ItemList` structured data (JSON-LD), one entry per
  video, switchable per site.
- ⚡ **Fast and resilient** — API responses cached with stale-while-error, page-cache tags per video,
  short frontend timeouts; signed **webhooks** (or a schedulable command) refresh exactly the affected
  pages when a video changes.
- 🔐 **Token never touches the browser** — stored in the extension configuration or an environment
  variable; every API call is made server-side.

<details>
<summary><b>Why deliver video through VideoOptimizer's CDN?</b></summary>

Compared to serving `.mp4` files from your own TYPO3 installation or embedding YouTube/Vimeo:

- **Fast, global playback** — cached on edge servers near each viewer, so streams start quickly with
  minimal buffering, worldwide.
- **Adaptive bitrate (HLS)** — every upload is transcoded into a resolution ladder; the player serves the
  right quality for each connection and device.
- **Traffic stays off your server** — the CDN absorbs campaign peaks, and you avoid origin bandwidth
  costs on every view.
- **Your brand, no ads** — no foreign logos, no "up next" suggestions pulling visitors away.
- **Privacy-friendly** — streamed from an EU-based CDN without ad tracking (see
  [Privacy](#-privacy)).
- **Effortless for editors** — upload once; posters, thumbnails and renditions are generated
  automatically.

</details>

<div align="center">

![The video picker dialog with library dropdown, title search, "ready only" toggle and thumbnail grid](https://raw.githubusercontent.com/ScaleCommerce/videooptimizer-typo3/main/docs/screenshots/video-browser.jpg)

<sub>The video picker: filter by library, search by title, see duration and processing status at a glance.</sub>

</div>

## Requirements

| | |
|---|---|
| TYPO3 | 14.3 LTS, Composer mode or classic mode (TER) |
| PHP | 8.4 or 8.5 |
| Extensions | `fluid_styled_content` (installed as a dependency; the site set builds on it) |
| A VideoOptimizer account | grab an API token (`vp_…`) at [videooptimizer.eu](https://videooptimizer.eu/) → Organization → API tokens |

The token needs the `library:view` permission (the extension lists videos across all libraries). Uploads,
URL import, reprocessing and thumbnail changes require a library that is managed by VideoOptimizer
("media managed"); delivery-only libraries can be browsed and embedded.

## 🚀 Quick start

1. **Install**
   ```bash
   composer require scalecommerce/videooptimizer-typo3
   vendor/bin/typo3 extension:setup
   ```
   Without Composer (classic mode): **System → Extensions**, module action *Get Extensions*, search for
   `videooptimizer` and import it — or download `videooptimizer_<version>.zip` from the
   [GitHub releases](https://github.com/ScaleCommerce/videooptimizer-typo3/releases) (the attached
   asset, not GitHub's *Source code* archive) and use *Upload Extension* (keep the file name, TYPO3 reads
   the extension key and version from it). The
   extension is activated and its database columns are created right away.
2. **Add your token.** **System → Settings → Extension Configuration → videooptimizer** → *API token* —
   or set the environment variable `VO_API_TOKEN` (see [Configuration](#configuration)).
3. **Add the site set.** **Sites → Setup**, edit your site, tab *General*, field *Sets for this Site*: add
   **VideoOptimizer content elements** (`scalecommerce/videooptimizer`) and save. Or in
   `config/sites/<site>/config.yaml`:
   ```yaml
   dependencies:
     - scalecommerce/videooptimizer
   ```
4. **Place a video.** In **Content → Layout**, click *Create new content*, choose an element from the
   **Video** group, pick a library and a video, save.
5. **Manage videos.** Open **System → VideoOptimizer** to create libraries, upload videos and maintain
   thumbnails and subtitles.

CSS and the player script (lightbox, facade, native player) are added automatically by the element templates (only on pages that
use them) — no build step, no TypoScript to include.

<div align="center">

![Content → Layout with previews of the hero, single and grid elements](https://raw.githubusercontent.com/ScaleCommerce/videooptimizer-typo3/main/docs/screenshots/page-module-preview.jpg)

<sub>Previews in Content → Layout: poster, title, duration and library at a glance.</sub>

</div>

## Configuration

**Extension configuration** (System → Settings → Extension Configuration → videooptimizer):

| Setting | Environment variable | Description |
|---|---|---|
| `apiToken` | `VO_API_TOKEN` | Your VideoOptimizer API token (`vp_…`). The extension configuration wins; the environment variable is the fallback. |
| `cacheTtl` | `VO_CACHE_TTL` | Soft TTL in seconds for cached API responses (default `300`). Stale copies are still served for up to 24 h if the API is unreachable. **Here the environment variable wins.** |
| `demoVideoUuid` | `VO_DEMO_VIDEO_UUID` | Fallback video for elements without a selected video. Leave both empty in production. |
| `webhookSecret` | `VO_WEBHOOK_SECRET` | Signing secret of the VideoOptimizer webhook. Empty = webhook receiver disabled. |
| `storageOrigin` | – | Origin of the object storage behind the presigned upload URLs (default `https://object-storage.scale.sc`). Browser uploads PUT there and the backend CSP allows it in `connect-src`; only change it for a self-hosted platform. |

> **Production tip:** values from the extension configuration are stored in `config/system/settings.php`.
> For the API token and the webhook secret, prefer the environment variables (`VO_API_TOKEN`,
> `VO_WEBHOOK_SECRET`) so they stay out of files that end up in backups or version control.

**Site setting** (site set `scalecommerce/videooptimizer`):

| Setting | Default | Description |
|---|---|---|
| `videooptimizer.structuredData` | `true` | Output schema.org JSON-LD for the video elements. |
| `videooptimizer.playbackToggle` | `true` | Pause/play button on the hero background video and on autoplaying native players, see [Pause/play button](#pauseplay-button-wcag-222). |

**Cache backend.** API responses live in the `videooptimizer` cache (database backend by default). The
extension only sets it if you haven't, so you can switch to Redis/Valkey in `config/system/additional.php`:

```php
$GLOBALS['TYPO3_CONF_VARS']['SYS']['caching']['cacheConfigurations']['videooptimizer'] = [
    'frontend' => \TYPO3\CMS\Core\Cache\Frontend\VariableFrontend::class,
    'backend' => \TYPO3\CMS\Core\Cache\Backend\RedisBackend::class,
    'options' => ['defaultLifetime' => 86400 /* , Redis connection options */],
    'groups' => ['all'],
];
```

Keep a tag-capable backend — cache invalidation works with tags.

### Permissions

Admins can do everything. For editors, edit their backend user group (`be_groups` record, e.g. via the
*Backend Users* module):

| Tab → field | Grant | Allows |
|---|---|---|
| Module Permissions → *Allowed modules* | **VideoOptimizer** | Open the backend module (read-only without the options below) |
| Module Permissions → *Custom module options* → VideoOptimizer module | **Manage libraries and videos** | Create/edit libraries, rename, tag and edit metadata of videos, thumbnails and custom posters, subtitles |
| | **Upload and ingest videos** | File upload (browser and server) and URL import |
| | **Delete and reprocess** | Delete libraries, videos and subtitles; reprocess a library |
| Record Permissions → *Table permissions* | modify `tt_content` | Use the content elements |
| Record Permissions → *Explicitly allow field values* | the eight VideoOptimizer types (only if the group restricts content types) | Insert the content elements |

Every change in the module is a `POST` with a form token; the module never exposes the API token.

Good to know:

- Module access alone allows **reading** (libraries, videos, thumbnails, subtitles); the three custom options
  only gate changes.
- The API token is organization-wide, so the custom options apply to **all** libraries and videos of the
  organization — there is no per-library permission.
- The library/video pickers in content elements are available to admins, users who may modify
  `tt_content`, and users with module access.

## Usage

### Content elements

| Element | What it renders | Video source |
|---|---|---|
| **Video Hero** | Full-bleed section with a muted, looping background video, poster, eyebrow, title, subtitle and a button | one video |
| **Video Single** | A responsive player with title | one video |
| **Video Split** | The video next to eyebrow, headline, rich text and an optional button; the video can sit left or right | one video |
| **Video Spotlight** | One prominent, centered video with eyebrow, headline and caption | one video |
| **Video Chapters** | The player with a row of scene previews (3-10, optional titles) below; a click jumps to the scene and plays | one video |
| **Video Grid** | A grid of videos (12 by default); click opens a lightbox | a library or all libraries |
| **Video List** | A paginated list (24 per page) with duration and views | a library or all libraries |
| **Video Detail** | Player plus metadata (duration, resolution, views, date) | one video |

- **Library → video.** Pick a library tile first; the video picker then opens with that library. Picking a
  video selects its library tile. Without a video, the element falls back to the configured demo video.
- **Player options** tab, grouped in rows (player and presentation, playback, scrolling, start and subtitles, format):
  player (*hosted* iframe — the default — or *native* `<video>`), presentation
  of single/detail (*direct* — the default —, *facade* with poster and play button, or *lightbox*),
  autoplay (muted), loop, muted, controls, start position, cover fit, subtitle language. Options that do not apply are hidden:
  *play while scrolling* and the *mini player* unless the presentation is direct, the focal point for the original format. The native player
  takes the video's player theme (control bar, autoplay, loop, accent color; preload is capped at `metadata`, so no video data is fetched before playback) and loads hls.js only when needed (bundled hls.js light, Apache-2.0, see
  `Resources/Public/Js/vendor/hls.js.LICENSE.txt`), uses native HLS on Safari and falls back to MP4. The lightbox is a modal `<dialog>` (Escape closes it unless the focus sits inside a cross-origin iframe; close button and backdrop always work); the native hero has a pause button and does not autoplay with reduced motion.
  With the site's frontend CSP enabled the extension allows `*.cdn.videooptimizer.eu` and
  `poster.videooptimizer.eu` for media, images and connections.
- **Format** (single, split, spotlight): *original* (default) or 16:9, 9:16, 1:1, 4:5, 21:9. The player area takes the ratio and the video and poster fill it (cropped); the focal point X/Y in percent decides which part stays visible (native player and poster; the hosted player centers). 9:16 and 4:5 are at most 420 px wide. In a lightbox only the poster takes the format.
- **Play while scrolling** (single, split, spotlight, chapters; native player shown directly): the video starts muted when at least half of it is visible and pauses when it scrolls out of view; a pause by the visitor sticks. Reduced motion and data saver keep it still.
- **Floating mini player** (single, split, spotlight, chapters; direct presentation): once the *visitor* started playback (any play, unmute or seek that the plugin did not make itself, which includes the native control bar, or a press on a scene button; never autoplay or play while scrolling) and the player scrolls out of view it is pinned bottom right (from 600 px viewport width) with a close button; scrolling back or closing unpins it, and it steps aside while a lightbox is open. A hosted player is detected as started when the visitor clicks into it or a scene. Combined with *play while scrolling* the player is pinned instead of paused once the visitor took over.
- **Hero** tab: eyebrow, subtitle override, button label and action (*open player in a new tab* — the
  default —, lightbox, link to a page/URL, or no button), overlay strength, height (compact / default /
  full screen) and text alignment.
- Videos that are still processing (or failed) render a neutral placeholder instead of a broken player.
- **Video Grid / List selection**: *Number of videos* (1-48; empty or 0 keeps the default of 12 for the grid and 24 per page for the list) and *Only videos with these tags* (comma-separated; a video must carry all of them).
- **Video List pagination** uses the parameter `tx_videooptimizer_videolist[cursor]`, protected by TYPO3's
  cHash: only links generated by TYPO3 (`f:link.action`) open another page. The plugin checks the cHash itself and
  ignores a cursor whose cHash is missing, wrong or does not cover the cursor, then it shows page 1 without an extra
  API call and without a crafted page in the page cache. This holds whatever the site's
  `FE.cacheHash.enforceValidation`, `pageNotFoundOnCHashError`, `excludedParameters` or `cachedParametersWhiteList`
  say (TYPO3 by default only answers a wrong cHash with a 404). Build own pagination links with `f:link.action`.

<div align="center">

![Hero content element on the demo page](https://raw.githubusercontent.com/ScaleCommerce/videooptimizer-typo3/main/docs/screenshots/frontend-hero.jpg)

<sub>The hero element on the demo page (shown with its poster; the background video plays muted behind the text).</sub>

</div>

### Backend module

**System → VideoOptimizer** lists your libraries with video count, codec, resolutions and media management:

- **+ Create a new library** (DocHeader) opens the form; per library the **Actions** menu offers edit (its own page with Save in the DocHeader),
  **reprocess** (also forced) and delete. Without the matching permission the actions are not shown.
- Open a library to **upload** a video file or **import** one from a public `https://` URL (DocHeader buttons; with title,
  tags and metadata). Libraries are paged (60 videos, **Load more**); the **tag filter** shows videos that
  carry *all* entered tags. The **Details** page of a video has one form (title, tags, **metadata** — `key: value` per line,
  up to 10 keys; removing a line deletes the key; invalid lines are reported and nothing is saved) with one Save in the DocHeader;
  videos can be deleted from the row menu or the details page.
- What you typed stays in the form after a validation or API error (kept in the backend session for one redirect).
- A missing or rejected API token shows one banner with a link to the extension configuration (for system maintainers).
- **Browser upload**: the file goes straight from your browser to the platform's object storage in parts
  (progress, automatic retry, cancel), then the module polls the encoding status and shows the failure reason
  if the platform rejects the video. The API token never reaches the browser: the module only gets presigned
  storage URLs through authenticated backend AJAX routes. If the browser cannot reach the storage, use
  **Upload via server instead** (the classic form upload, limited by PHP's upload limits).
- **Thumbnail** page: pick one of the auto-generated frames as poster, or set a **custom poster**: upload a
  JPEG/PNG/WebP image (up to 20 MB), choose one from the TYPO3 file list (only your own file mounts), or
  remove the custom poster. The platform processes the image and activates it automatically.
- **Subtitles**: upload or replace `.vtt`/`.srt` tracks per language, **download** the stored WebVTT file,
  delete tracks.

Destructive actions ask for confirmation in a TYPO3 dialog. While videos are encoding, the module checks
just those videos and reloads the list once one has finished (but not while you're typing).

<div align="center">

![Backend module listing VideoOptimizer libraries with codec, resolutions and media management](https://raw.githubusercontent.com/ScaleCommerce/videooptimizer-typo3/main/docs/screenshots/backend-module.jpg)

<sub>The backend module in TYPO3's native module layout. <i>(Internal test libraries hidden for the screenshot.)</i></sub>

</div>

### Keeping pages up to date

Pages that show videos are cached by TYPO3 like any other page. To refresh them when a video changes
(new title, new poster, finished encoding):

- **Webhook (recommended).** In the VideoOptimizer app, create a webhook under **Organization → Webhooks**
  with the URL `https://<your-site>/videooptimizer/webhook` and put its secret into `webhookSecret`.
  `video.*` events then flush the cached API data and exactly the pages tagged with that video.
- **Polling fallback.** Run the console command periodically — via cron, or with `typo3/cms-scheduler` and its
  task for console commands:
  ```bash
  vendor/bin/typo3 videooptimizer:cache:refresh           # flush pages of changed/removed videos
  vendor/bin/typo3 videooptimizer:cache:refresh --dry-run # only report
  vendor/bin/typo3 videooptimizer:cache:refresh --warm    # also pre-fetch every video
  ```
  Classic mode: `typo3/sysext/core/bin/typo3` instead of `vendor/bin/typo3`.
- Without either, pages refresh on their own: their cache lifetime is capped at `max(cacheTtl, 900 s)`.

### Structured data (SEO)

Hero, single and detail elements output a schema.org `VideoObject` (name, description, thumbnail, upload
date, ISO 8601 duration, embed URL); grid and list output an `ItemList` of the videos shown. A video that
appears several times on a page is described once. Turn it off per site with
`videooptimizer.structuredData: false`.

### Pause/play button (WCAG 2.2.2)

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

## Troubleshooting

| Symptom | Cause | Fix |
|---|---|---|
| Elements show nothing on the website | API error, token missing/invalid, or video not found. Visitors never see error details. | Log into the backend (or use the Development context) and reload: the element then shows the reason. Check `var/log/` (classic mode: `typo3temp/var/log/`) for `VideoOptimizer` warnings. |
| Element shows "No VideoOptimizer API token configured." (to backend users) | No token in the extension configuration or `VO_API_TOKEN` | Set the token (see [Configuration](#configuration)). |
| Content elements render nothing at all / no styling | The site set is not added to the site | Add **VideoOptimizer content elements** to the site's sets. |
| Library tiles or the video picker show a warning | The API was unreachable or rejected the token when the form loaded | Check the token and its `library:view` permission; the stored selection is kept. |
| Editors can open the module but can't upload or delete | Missing custom module options | Grant the VideoOptimizer options in the editor group (see [Permissions](#permissions)). |
| Browser upload fails right at the start ("network error") or the progress never moves | The browser cannot reach the object storage: the backend CSP does not allow it (`storageOrigin` differs from the storage host of your platform), or a proxy/ad blocker blocks it | Check the browser console for a CSP or CORS message; set `storageOrigin` to the storage host (`cache:flush` afterwards) or use **Upload via server instead**. |
| Browser upload fails with "The storage did not return an ETag" | The storage's CORS settings do not expose the `ETag` header | Platform side: expose `ETag` in the bucket CORS configuration (the platform's storage does). |
| Upload via server fails for large files | PHP or web-server upload limits | Raise `upload_max_filesize` / `post_max_size` (and e.g. nginx `client_max_body_size`); the module accepts up to 5 GiB. |
| Webhook answers **503** | No `webhookSecret` configured | Set the secret. |
| Webhook answers **401** | Wrong secret, or the delivery is older than 5 minutes (clock skew) | Copy the secret again; check the server time. |
| Classic mode: *Upload Extension* reports "Extension videooptimizer is not available" | A TYPO3 14.3 Extension Manager issue: in an installation without any other extension in `typo3conf/ext/`, the uploaded extension is not found right after unpacking and the upload is rolled back | Unpack the ZIP into `typo3conf/ext/videooptimizer/` and activate the extension in **System → Extensions** (or `typo3/sysext/core/bin/typo3 extension:activate videooptimizer`). Uploads work once another local extension, e.g. your site package, exists. |
| A changed video shows up late | No webhook and no refresh command | Set up the webhook or `videooptimizer:cache:refresh`; or flush the caches. |

## Upgrading

```bash
composer update scalecommerce/videooptimizer-typo3
vendor/bin/typo3 extension:setup
vendor/bin/typo3 cache:flush
```

Classic mode: **System → Extensions** → *Upload Extension* with the new `videooptimizer_<version>.zip`
and *Overwrite* checked (or *Get Extensions* → *Update now*, then the update icon in *Installed
Extensions*), then **System → Maintenance** →
*Analyze Database Structure* and *Flush TYPO3 and PHP Cache*.

> **Check the [CHANGELOG](CHANGELOG.md)** before upgrading — it lists every notable change and any manual
> follow-up.

## Uninstalling

1. Remove the VideoOptimizer content elements from your pages.
2. Remove the site set **VideoOptimizer content elements** from every site (**Sites → Setup**, field
   *Sets for this Site*, or the `dependencies` in `config/sites/<site>/config.yaml`), so the site
   configuration keeps no reference to a set that no longer exists.
3. Remove the package:
   ```bash
   composer remove scalecommerce/videooptimizer-typo3
   vendor/bin/typo3 cache:flush
   ```
   Classic mode: deactivate the extension in **System → Extensions**, then delete it there.

The `vo_*` columns of `tt_content` stay in the database until you remove them via **System → Maintenance →
Analyze Database Structure**.

## 🔐 How it works

The API token is read from the extension configuration (or the environment) and used only on the server:
the frontend controllers, the backend module, the pickers' AJAX endpoints and the webhook receiver all
call the VideoOptimizer REST API through TYPO3's HTTP client (so proxy and TLS settings apply). The
browser only receives video metadata and `https://*.videooptimizer.eu` media URLs; every ID that ends up
in an API path is validated first.

Every API request identifies the installation with a `User-Agent` header, so your organization's
VideoOptimizer admins can see which extension versions are in use:
`VideoOptimizer-TYPO3/1.0.3 (TYPO3 14.3.12; PHP 8.5.1; +https://www.example.com)` — extension, TYPO3 and
PHP version plus the base URL of the site (or, on the command line, of the first configured site). No
visitor data is part of it.

API responses are cached per token in the `videooptimizer` cache with a soft TTL. When a refresh fails,
the last good copy is served for up to 24 hours and the failure itself is cached for 30 seconds, so an
API outage never blocks page rendering (frontend timeouts are 2 s to connect, 8 s overall, with at most
one retry). Rendered pages carry cache tags per video (`vo_video_<uuid>`) and for lists (`vo_lists`), which
the webhook and the refresh command use to flush exactly the affected pages.

## 🔒 Privacy

The extension sets no cookies. The hosted player embedded on your pages sets no cookies and loads no
analytics either (checked in November 2026; it only stores a light/dark display preference in
`localStorage`). As with any embedded media, the visitor's IP address reaches the VideoOptimizer CDN —
mention VideoOptimizer in your privacy policy and conclude a data processing agreement.

## Development

Code style: PSR-12, strict types; backend JavaScript is plain ES modules (no build step), styles are plain
CSS. The extension ships an optional demo site set (`scalecommerce/videooptimizer-demo`) and the console
command `videooptimizer:demo` (Development context only), which place all eight elements on the root page.

Unit tests: `composer install && vendor/bin/phpunit` inside the extension directory; JavaScript unit tests:
`node --test Tests/JavaScript/*.test.mjs`; static analysis: `vendor/bin/phpstan analyse`.

End-to-end tests (Playwright, `Tests/E2E`, not part of the release package) run against a TYPO3 instance and a local
fake of the VideoOptimizer API (`Tests/E2E/fake-api`, synthetic fixtures, storage stub, tiny HLS/MP4): module
smoke in English and German, library/video flows, upload with progress, a rejected token, editor insert and save,
the frontend players (facade, lightbox, chapters, mini player), axe-core and dark-mode screenshots.
The fake API is used only when the environment variable `VO_E2E_API_BASE` is set **and** TYPO3 runs in the
application context `Testing` or `Development/E2E` (plain Development is not enough), with a loopback host or `host.docker.internal` (`Classes/Support/E2eMode.php`); the browser maps the production host names to the fake
(`--host-resolver-rules`), so all URL allowlists stay as they are.

- Dev environment: `just e2e` (in the dev project; restarts the php container in test mode and restores it afterwards).
- Anywhere else: build an instance with `Tests/E2E/ci/setup-instance.sh <dir> <extension dir>`, start the fake API
  (`node fake-api/server.mjs`) and the instance (`ci/start-instance.sh <dir>` with `VO_E2E_API_BASE=http://127.0.0.1:9411/api/v1`,
  `VO_API_TOKEN=x`, `VO_CACHE_TTL=1`, `VO_DEMO_VIDEO_UUID=aaaaaaaa-0001-4000-8000-000000000001`), then `npx playwright test` in `Tests/E2E`
  (variables: `E2E_BASE_URL`, `E2E_FAKE_API`, `E2E_CLI` = command of the TYPO3 console, `E2E_BE_PASSWORD`).
- GitHub Actions (`.github/workflows/e2e.yml`) runs the specs on pushes to `main`, `feat/**`, `fix/**`, on pull requests and on demand.
  The **live smoke** (nightly and on demand) runs only if the repository secret `VO_E2E_TOKEN` exists (Settings → Secrets and
  variables → Actions → New repository secret, an API token with library and upload rights): it creates a temporary
  library "Plugin QA <date> typo3 e2e" with the 360p rung, uploads a 640x360 test video, waits until it is ready and
  deletes the library (leftovers older than one hour are removed first). Without the secret the job is skipped.

## Contributing

Issues and pull requests are welcome at
[github.com/ScaleCommerce/videooptimizer-typo3](https://github.com/ScaleCommerce/videooptimizer-typo3).

## License

Released under the [MIT License](LICENSE), © ScaleCommerce GmbH.
