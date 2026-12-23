[← README](../README.md)

# Development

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
