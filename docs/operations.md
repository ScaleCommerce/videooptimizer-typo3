[← README](../README.md)

# Operations

## Keeping pages up to date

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

## How it works

The API token is read from the extension configuration (or the environment) and used only on the server:
the frontend controllers, the backend module, the pickers' AJAX endpoints and the webhook receiver all
call the VideoOptimizer REST API through TYPO3's HTTP client (so proxy and TLS settings apply). The
browser only receives video metadata and `https://*.videooptimizer.eu` media URLs; every ID that ends up
in an API path is validated first.

Every API request identifies the installation with a `User-Agent` header, so your organization's
VideoOptimizer admins can see which extension versions are in use:
`VideoOptimizer-TYPO3/<version> (TYPO3 14.3.12; PHP 8.5.1; +https://www.example.com)` — extension, TYPO3 and
PHP version plus the base URL of the site (or, on the command line, of the first configured site). No
visitor data is part of it.

API responses are cached per token in the `videooptimizer` cache with a soft TTL. When a refresh fails,
the last good copy is served for up to 24 hours and the failure itself is cached for 30 seconds, so an
API outage never blocks page rendering (frontend timeouts are 2 s to connect, 8 s overall, with at most
one retry). Rendered pages carry cache tags per video (`vo_video_<uuid>`) and for lists (`vo_lists`), which
the webhook and the refresh command use to flush exactly the affected pages.
