<div align="center">

# VideoOptimizer for TYPO3

**Videos that start fast, look sharp and set no cookies. Managed where you manage your website.**

[![Latest Version](https://img.shields.io/packagist/v/scalecommerce/videooptimizer-typo3.svg)](https://packagist.org/packages/scalecommerce/videooptimizer-typo3)
[![PHP](https://img.shields.io/badge/php-8.4%20%7C%208.5-777bb4.svg?logo=php&logoColor=white)](https://www.php.net/)
[![TYPO3](https://img.shields.io/badge/TYPO3-14.3%20LTS-f49700.svg?logo=typo3&logoColor=white)](https://typo3.org/)
[![License: MIT](https://img.shields.io/badge/license-MIT-green.svg)](LICENSE)

[**Start your free 30-day trial**](https://videooptimizer.eu/en/integrations/typo3) (no credit card) · [Pricing](https://videooptimizer.eu/en/pricing) · [Documentation](#documentation) · [Report a bug](https://github.com/ScaleCommerce/videooptimizer-typo3/issues)

![Library tiles and the selected video in a content element of the TYPO3 backend](https://raw.githubusercontent.com/ScaleCommerce/videooptimizer-typo3/main/docs/screenshots/library-picker.jpg)

<sub>Pick a library as a thumbnail tile, then a video from it. (Only some libraries shown; the "All libraries" preview is blurred because it contains people.)</sub>

</div>

Video shows what a photo cannot: how something moves, sounds, fits and works. But an MP4 in the file list is one heavy
file for every device, and a YouTube embed brings Google, its logo and other people's videos onto your website.

[VideoOptimizer](https://videooptimizer.eu/) takes your original, encodes it in several qualities and delivers it through
a CDN. This extension brings it into TYPO3: upload a video, pick it in a content element, publish.

## Why not just an MP4 or YouTube?

| | MP4 in the file list | YouTube embed | **VideoOptimizer** |
|---|---|---|---|
| Quality adapts to device and connection | No, one file for everyone | Yes | **Yes, 360p up to 4K** |
| Traffic | Comes from your web server or its storage | YouTube | **CDN, not your web server** |
| Encoding, preview images | You do it by hand | Automatic | **Automatic, own preview image possible** |
| Cookies and tracking | None | Playback sends data to Google; visitor consent is usually required | **No cookies, no ad network** |
| Ads and suggested videos | None | Possible | **None** |
| Look | Your website | YouTube logo and controls | **Your website, your accent colour** |
| Subtitles | Not in TYPO3's media rendering | Yes | **Yes** |
| Hosting | Your server | Google | **In the EU, by a German company** |

**Compared with an MP4:** a phone on mobile data gets a small version, a large screen a sharp one, and the player
switches while playing. A campaign with many viewers does not load your web server.

**Compared with YouTube:** visitors stay on your website. No ad before your video, no competitor suggested after it, and
no YouTube consent overlay where the video should be. [More on the comparison](https://videooptimizer.eu/en/compare/youtube-alternative).

## Privacy: no cookies, made for the GDPR

- **No cookies.** Neither the extension nor either of the two players sets one.
- **Hosted player by default.** It keeps a few technical entries in the browser, no cookies. Choose the **native player**
  on an element and nothing from VideoOptimizer is stored; the hero button that opens a new tab and a fallback during
  API outages still use the hosted player.
- **No third parties in the player:** no advertising network, no external trackers. Videos come from
  `videooptimizer.eu` hosts only.
- **Hosted in the EU**, contract with ScaleCommerce GmbH in Berlin, data processing agreement (DPA/AVV) available.
- **Your API token stays on the server** and never reaches a browser.

What exactly is transmitted, and how to check it yourself: [Privacy and data protection](https://github.com/ScaleCommerce/videooptimizer-typo3/blob/main/docs/privacy.md).

## What you get

**Eight content elements.** Video hero, single video, video next to text, spotlight, video with clickable chapters,
grid, list and detail. Single and detail videos are shown directly, behind a preview image or in a lightbox.

**A visual picker for editors.** Libraries as thumbnail tiles, videos with title search, and a preview of every element
in Content → Layout.

**Everything in the backend.** A module to manage libraries and videos: upload from the browser or import from a URL,
choose the preview image from suggested frames or the TYPO3 file list, add subtitles, tags and metadata. With
permissions per editor group, in English and German.

**Light on your pages.** Styles and player script only on pages with a video, hls.js only when the native player needs
it, page cache tags per video and signed webhooks to refresh exactly the affected pages.

**Good for search engines.** Videos are described as schema.org `VideoObject`, so search engines know title, preview
image and duration.

**Accessible.** Keyboard operation, subtitles, a pause button for moving videos, and the hero and native players do not
start by themselves for visitors who prefer reduced motion.

<div align="center">

![The video picker dialog with library dropdown, title search, "ready only" toggle and thumbnail grid](https://raw.githubusercontent.com/ScaleCommerce/videooptimizer-typo3/main/docs/screenshots/video-browser.jpg)

<sub>The video picker: filter by library, search by title, see duration and processing status.</sub>

![Content → Layout with previews of the hero, single and grid elements](https://raw.githubusercontent.com/ScaleCommerce/videooptimizer-typo3/main/docs/screenshots/page-module-preview.jpg)

<sub>Previews in Content → Layout: poster, title, duration and library.</sub>

</div>

## Quick start

You need TYPO3 14.3 LTS (Composer mode or classic mode), PHP 8.4 or 8.5, the system extension `fluid_styled_content`
(installed as a dependency) and a VideoOptimizer account
([free 30-day trial](https://videooptimizer.eu/en/integrations/typo3)).

1. **Install the extension**
   ```bash
   composer require scalecommerce/videooptimizer-typo3
   vendor/bin/typo3 extension:setup
   ```
   Without Composer, see [Installation without Composer](#installation-without-composer-classic-mode).
2. **Connect your account.** Create an API token (`vp_...`) in VideoOptimizer and save it under **System → Settings →
   Extension Configuration → videooptimizer** (*API token*), or set the environment variable `VO_API_TOKEN`. It needs
   `library:view` to list videos and `video:create` to upload them; add the create, edit and delete permissions for what
   your team should do in TYPO3.
3. **Add the site set.** **Sites → Setup**, edit your site, tab *General*, field *Sets for this Site*: add
   **VideoOptimizer content elements** and save. Or in `config/sites/<site>/config.yaml`:
   ```yaml
   dependencies:
     - scalecommerce/videooptimizer
   ```
4. **Upload a video** under **System → VideoOptimizer**.
5. **Show it:** in **Content → Layout**, click *Create new content*, choose an element from the **Video** group, pick a
   library and a video, save.

### Installation without Composer (classic mode)

**System → Extensions**, module action *Get Extensions*, search for `videooptimizer` and import it. Or download
`videooptimizer_<version>.zip` from the [GitHub releases](https://github.com/ScaleCommerce/videooptimizer-typo3/releases)
(the attached asset, not GitHub's *Source code* archive) and use *Upload Extension*; keep the file name, TYPO3 reads the
extension key and version from it. The extension is activated and its database columns are created right away. The
console is `typo3/sysext/core/bin/typo3`. If the upload reports that the extension is not available, see
[Troubleshooting](https://github.com/ScaleCommerce/videooptimizer-typo3/blob/main/docs/troubleshooting.md).

## Documentation

| Topic | Content |
|---|---|
| [Working with videos](https://github.com/ScaleCommerce/videooptimizer-typo3/blob/main/docs/usage.md) | Content elements, player options, backend module, search engines |
| [Configuration](https://github.com/ScaleCommerce/videooptimizer-typo3/blob/main/docs/configuration.md) | API token, all settings, cache backend, permissions |
| [Privacy and data protection](https://github.com/ScaleCommerce/videooptimizer-typo3/blob/main/docs/privacy.md) | Players, cookies, storage, connections, data sent by the server |
| [Operations](https://github.com/ScaleCommerce/videooptimizer-typo3/blob/main/docs/operations.md) | Webhook, refresh command, caching, how it works |
| [Theme integration](https://github.com/ScaleCommerce/videooptimizer-typo3/blob/main/docs/theming.md) | Templates, frontend CSP, pause button |
| [Troubleshooting](https://github.com/ScaleCommerce/videooptimizer-typo3/blob/main/docs/troubleshooting.md) | Symptoms, causes, fixes |
| [Development](https://github.com/ScaleCommerce/videooptimizer-typo3/blob/main/docs/development.md) | Tests and demo content |

VideoOptimizer itself: [documentation](https://videooptimizer.eu/en/docs) · [API](https://api.videooptimizer.eu/)

## Update and uninstall

```bash
composer update scalecommerce/videooptimizer-typo3
vendor/bin/typo3 extension:setup
vendor/bin/typo3 cache:flush
```

Classic mode: **System → Extensions** → *Upload Extension* with the new `videooptimizer_<version>.zip` and *Overwrite*
checked (or *Get Extensions* → *Update now*, then the update icon in *Installed Extensions*), then **System →
Maintenance** → *Analyze Database Structure* and *Flush TYPO3 and PHP Cache*.

Read the "Upgrade" lines of the [CHANGELOG](CHANGELOG.md) first.

To uninstall:

1. Remove the VideoOptimizer content elements from your pages.
2. Remove the site set **VideoOptimizer content elements** from every site (**Sites → Setup**, field *Sets for this
   Site*, or the `dependencies` in `config/sites/<site>/config.yaml`), so no reference to a missing set remains.
3. Remove the package with `composer remove scalecommerce/videooptimizer-typo3` and `vendor/bin/typo3 cache:flush`.
   Classic mode: deactivate the extension in **System → Extensions**, then delete it there.

The `vo_*` columns of `tt_content` stay in the database until you remove them via **System → Maintenance → Analyze
Database Structure**. Your videos stay in your VideoOptimizer account.

## Contributing

Issues and pull requests are welcome at
[github.com/ScaleCommerce/videooptimizer-typo3](https://github.com/ScaleCommerce/videooptimizer-typo3/issues).

## License

[MIT](LICENSE), © [ScaleCommerce GmbH](https://scale.sc/), the company behind VideoOptimizer. Ships
[hls.js](https://github.com/video-dev/hls.js) (Apache License 2.0), see
[hls.js.LICENSE.txt](Resources/Public/Js/vendor/hls.js.LICENSE.txt).
