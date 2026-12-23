[← README](../README.md)

# Privacy and data protection

VideoOptimizer is made for websites that have to follow the GDPR: hosting in the EU, a German contracting party
(ScaleCommerce GmbH, Berlin), no advertising network and no third-party trackers. A data processing agreement (DPA/AVV)
is available from VideoOptimizer support.

## Which player a visitor gets

Each content element has a **Player** option. The **hosted player** (an iframe from `videooptimizer.eu`) is the
default; the **native player** (a `<video>` element with hls.js, served by your site) is chosen per element.

The hosted player is used even where the native player is selected:

- when the extension cannot load the video's player configuration (for example during an API outage) or it lists no
  playable file, also for single cards of a grid or list;
- the hero button with the action *open player in a new tab*, which is the default: it links to the hosted player.
  Choose lightbox, link or no button to avoid it;
- links of grid, list and hero buttons without JavaScript, or in a browser without `<dialog>` support.

## What happens in the visitor's browser

| | Native player | Hosted player (default) |
|---|---|---|
| Cookies | none | none |
| Browser storage | nothing from VideoOptimizer | technical entries of the player inside its iframe (`nuxt-color-mode`, `vo_tab_id`, `vue-router:scroll`) |
| Connections | `*.videooptimizer.eu` for preview images, subtitles and video files | `*.videooptimizer.eu` for player, preview images and video files |
| Third parties such as ad networks | none | none |

*Measured on the VideoOptimizer service in Chrome in December 2026. The extension's own frontend scripts write no
cookie, `localStorage` or `sessionStorage`. You can check your pages in the developer tools of your browser
(Application and Network).*

## Before a visitor presses play

| Element setting | What is requested |
|---|---|
| Hosted player, shown directly | The player in its iframe, when it comes near the visible area |
| Native player, shown directly | Preview image, the metadata of the video file (not if the video's player theme sets preload to none), the HLS playlist and default subtitles |
| Facade, lightbox, grid, list | Preview images only |
| Video hero, hosted player (default) | The player in its iframe, without a click, including its browser storage entries; an autoplaying background video loads with it |
| Autoplay, play while scrolling, native hero background video | The video itself, without a click |

With reduced motion or data saver the hero background video and native players do not start by themselves; a hosted
hero with a pause/play button then loads its player only when the visitor presses play.

Like every image or video from a CDN, a request transmits the visitor's IP address and browser details to the delivery
network. Name VideoOptimizer in your privacy policy. Cookies that TYPO3 or other extensions set are not affected.

If you want nothing to be stored, select the **native player** on every element and do not use the hero button that
opens a new tab. This cannot rule it out completely: during an API outage, or for a video without a playable file, the
extension falls back to the hosted player, which then stores its entries.

## What the TYPO3 server sends

API requests with your token. Every request identifies the installation with a `User-Agent` such as
`VideoOptimizer-TYPO3/2.4.3 (TYPO3 14.3.12; PHP 8.4.10; +https://www.example.com)`: extension, TYPO3 and PHP version
and the base URL of the site. VideoOptimizer uses it to show which versions an organization runs. No visitor data is
part of it.

## API token

The token stays on the server and never reaches a browser. For uploads from the backend the editor's browser only
receives short-lived presigned URLs of the object storage (`storageOrigin`).

*This page describes the technology and is not legal advice.*
