[← README](../README.md)

# Configuration

## API token

Create a token (`vp_...`) in VideoOptimizer under Organization → API tokens. It needs `library:view` (the extension
lists videos across all libraries) and `video:create` to upload; add the create, edit and delete permissions for
what your team should do in TYPO3. Uploads, URL import, reprocessing and thumbnail changes require a library that is
managed by VideoOptimizer ("media managed"); delivery-only libraries can be browsed and embedded.

## Settings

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
| `videooptimizer.playbackToggle` | `true` | Pause/play button on the hero background video and on autoplaying native players, see [Pause/play button](theming.md#pauseplay-button-wcag-222). |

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

## Permissions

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

- **Manage libraries and videos** includes removing codecs or resolutions of a library, which deletes those files
  from all its videos (the module asks first).
- Module access alone allows **reading** (libraries, videos, thumbnails, subtitles); the three custom options
  only gate changes.
- The API token is organization-wide, so the custom options apply to **all** libraries and videos of the
  organization — there is no per-library permission.
- The library/video pickers in content elements are available to admins, users who may modify
  `tt_content`, and users with module access.
