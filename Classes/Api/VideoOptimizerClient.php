<?php

declare(strict_types=1);

namespace ScaleCommerce\VideoOptimizer\Api;

use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\LimitStream;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use ScaleCommerce\VideoOptimizer\Security\PublicHttpsUrl;
use ScaleCommerce\VideoOptimizer\Security\StorageOrigin;
use ScaleCommerce\VideoOptimizer\Support\E2eMode;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Http\ApplicationType;
use TYPO3\CMS\Core\Http\Client\GuzzleClientFactory;

final class VideoOptimizerClient implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    public const BASE_URL = 'https://api.videooptimizer.eu/api/v1';

    /** The API base URL: the production API, or the fake API in the E2E test mode (see E2eMode). */
    public static function baseUrl(): string
    {
        return E2eMode::apiBase() ?? self::BASE_URL;
    }
    private const PAGE_LIMIT = 100;
    private const MAX_PAGES = 20;
    private const RETRY_ATTEMPTS = 3;
    private const RETRY_BASE_DELAY_MS = 250;
    private const FRONTEND_RETRY_ATTEMPTS = 2;

    /** /embed is read while a page renders: short timeouts, no retry (see getEmbed()). */
    private const EMBED_REQUEST_OPTIONS = ['timeout' => 4, 'connect_timeout' => 2];
    private const EMBED_FAILFAST_SECONDS = 60;
    private const EMBED_PARALLEL = 8;
    /** Max total sleep between attempts in a frontend request (seconds). */
    private const FRONTEND_MAX_SLEEP = 1.0;
    private const BACKEND_MAX_RETRY_AFTER = 30.0;

    private const TIMEOUT_JSON = 8;
    /** Creating a library provisions storage and a CDN host and can take longer than a plain call. */
    private const TIMEOUT_CREATE = 45;
    private const CONNECT_TIMEOUT_JSON = 2;
    private const TIMEOUT_UPLOAD = 300;
    private const CONNECT_TIMEOUT_UPLOAD = 5;

    /** Hard cache lifetime; the configured TTL is only a soft TTL (stale-while-error). */
    private const CACHE_LIFETIME = 86400;
    private const DEFAULT_SOFT_TTL = 300;
    /** Lifetime of negative entries (remembered failures / empty results). */
    private const NEGATIVE_TTL = 30;
    private const MAX_ERROR_MESSAGE_LENGTH = 200;
    private const MAX_FAILURE_REASON_LENGTH = 300;

    /**
     * Files at or above this size use the presigned multipart flow
     * (only available for media-managed libraries); smaller files go
     * through the plain multipart endpoint.
     */
    private const PRESIGNED_THRESHOLD_BYTES = 100 * 1024 * 1024;

    private ?ClientInterface $httpClient = null;
    private ?FrontendInterface $cache = null;

    public function __construct(
        private readonly CacheManager $cacheManager,
        private readonly GuzzleClientFactory $guzzleClientFactory,
        private readonly ExtensionConfiguration $extensionConfiguration,
        private readonly UserAgent $userAgent,
    ) {
    }

    // ------------------------------------------------------------------
    // Configuration
    // ------------------------------------------------------------------

    public function hasToken(): bool
    {
        return $this->token() !== '';
    }

    /**
     * Demo video UUID: extension configuration first, then env VO_DEMO_VIDEO_UUID.
     */
    public function getDemoVideoUuid(): string
    {
        $value = $this->extConf('demoVideoUuid');
        if ($value === '') {
            $env = getenv('VO_DEMO_VIDEO_UUID');
            $value = is_string($env) ? trim($env) : '';
        }

        return $value;
    }

    /**
     * Webhook signing secret: extension configuration first, then env VO_WEBHOOK_SECRET.
     * Empty string = webhook receiver disabled.
     */
    public function getWebhookSecret(): string
    {
        $secret = $this->extConf('webhookSecret');
        if ($secret === '') {
            $env = getenv('VO_WEBHOOK_SECRET');
            $secret = is_string($env) ? trim($env) : '';
        }

        return $secret;
    }

    /**
     * Origin of the object storage behind the presigned upload URLs: extension configuration
     * `storageOrigin`, default https://object-storage.scale.sc (also used for the backend CSP).
     */
    public function getStorageOrigin(): string
    {
        return StorageOrigin::normalize($this->extConf('storageOrigin'));
    }

    private function extConf(string $key): string
    {
        try {
            $value = $this->extensionConfiguration->get('videooptimizer', $key);
        } catch (\Throwable) {
            return '';
        }

        return is_scalar($value) ? trim((string)$value) : '';
    }

    private function token(): string
    {
        $token = $this->extConf('apiToken');
        if ($token === '') {
            $env = getenv('VO_API_TOKEN');
            $token = is_string($env) ? trim($env) : '';
        }

        return $token;
    }

    private function softTtl(): int
    {
        $env = getenv('VO_CACHE_TTL');
        if (is_string($env) && ctype_digit(trim($env)) && (int)$env > 0) {
            return (int)$env;
        }
        $conf = $this->extConf('cacheTtl');
        if ($conf !== '' && ctype_digit($conf) && (int)$conf > 0) {
            return (int)$conf;
        }

        return self::DEFAULT_SOFT_TTL;
    }

    // ------------------------------------------------------------------
    // Input validation (every value that ends up in a URL path / query / cache key)
    // ------------------------------------------------------------------

    private function assertUuid(string $value, string $what = 'ID'): string
    {
        $value = trim($value);
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) !== 1) {
            throw new InvalidArgumentException(sprintf('Invalid %s.', $what));
        }

        return $value;
    }

    /** Library IDs are UUIDs in the API. */
    private function assertLibraryId(string $value): string
    {
        return $this->assertUuid($value, 'library ID');
    }

    private function assertLanguageCode(string $value): string
    {
        $value = trim($value);
        if (preg_match('/^[A-Za-z]{2,3}(-[A-Za-z0-9]{2,8})*$/', $value) !== 1 || strlen($value) > 35) {
            throw new InvalidArgumentException('Invalid language code.');
        }

        return $value;
    }

    // ------------------------------------------------------------------
    // Videos
    // ------------------------------------------------------------------

    /**
     * All videos of the organization, newest first.
     *
     * @param array<string, string> $metadataFilters key => value; up to 5, AND-combined
     * @return list<array<string, mixed>>
     */
    public function listAllVideos(array $metadataFilters = []): array
    {
        return $this->fetchList('videos', '/videos', $this->metadataQuery($metadataFilters));
    }

    /**
     * Videos restricted to one library (all videos when the id is empty).
     *
     * @param array<string, string> $metadataFilters key => value; up to 5, AND-combined
     * @return list<array<string, mixed>>
     */
    public function listVideosByLibrary(string $libraryId, array $metadataFilters = []): array
    {
        $libraryId = trim($libraryId);
        $filters = $this->metadataQuery($metadataFilters);
        if ($libraryId === '') {
            return $this->fetchList('videos', '/videos', $filters);
        }

        $libraryId = $this->assertLibraryId($libraryId);

        return $this->fetchList('vlib_' . $libraryId, '/videos', array_merge(['library_id' => $libraryId], $filters), ['vo_lists', 'vo_library_' . $libraryId]);
    }

    /**
     * Convert metadata filters into the API's `metadata[key]` query parameters.
     *
     * @param array<string, string> $filters key => value
     * @return array<string, string>
     */
    private function metadataQuery(array $filters): array
    {
        $result = [];
        foreach ($filters as $key => $value) {
            $key = trim((string)$key);
            $value = trim((string)$value);
            if ($key === '' || $value === '' || mb_strlen($key) > 40 || preg_match('/^[a-z0-9][a-z0-9_.-]{0,39}$/', $key) !== 1) {
                continue;
            }
            $result['metadata[' . $key . ']'] = $value;
            if (count($result) >= 5) {
                break;
            }
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function getVideo(string $uuid): array
    {
        $uuid = trim($uuid);
        if ($uuid === '') {
            return [];
        }
        $uuid = $this->assertUuid($uuid, 'video ID');

        return $this->remember('video:' . $uuid, ['vo_video_' . $uuid], function () use ($uuid): array {
            try {
                $body = $this->request('GET', '/videos/' . rawurlencode($uuid));
            } catch (ApiErrorException $exception) {
                if ($exception->getHttpStatus() === 404) {
                    return [];
                }
                throw $exception;
            }

            return is_array($body['data'] ?? null) ? $body['data'] : [];
        });
    }

    /**
     * Public player configuration of a video (`GET /embed/{uuid}`): theme, sources, poster, subtitle
     * tracks. Cached with the video's tag, so webhooks and edits refresh it. Empty array when unknown.
     *
     * @return array<string, mixed>
     */
    public function getEmbed(string $uuid): array
    {
        $uuid = trim($uuid);
        if ($uuid === '') {
            return [];
        }
        $uuid = $this->assertUuid($uuid, 'video ID');

        return $this->remember('embed:' . $uuid, ['vo_video_' . $uuid], function () use ($uuid): array {
            if ($this->embedFailFast()) {
                throw new NetworkException('VideoOptimizer embed requests are paused for a minute after an error.');
            }
            try {
                // Public endpoint, no retry: a page must not wait for a flaky API (callers fall back).
                $body = $this->request('GET', '/embed/' . rawurlencode($uuid), self::EMBED_REQUEST_OPTIONS, false);
            } catch (ApiErrorException $exception) {
                if ($exception->getHttpStatus() === 404) {
                    return [];
                }
                if ($exception->getHttpStatus() === 429 || $exception->getHttpStatus() >= 500) {
                    $this->markEmbedFailure('HTTP ' . $exception->getHttpStatus());
                }
                throw $exception;
            } catch (NetworkException $exception) {
                $this->markEmbedFailure($exception->getMessage());
                throw $exception;
            }

            return is_array($body['data'] ?? null) ? $body['data'] : [];
        });
    }

    /** True for a minute after a transport error, 429 or 5xx on /embed (service-wide, shared by all requests). */
    public function embedFailFast(): bool
    {
        try {
            return $this->getCache()->has($this->key('embed-failfast'));
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Pauses /embed for a minute. Logged once per pause, not once per skipped lookup.
     */
    private function markEmbedFailure(string $reason): void
    {
        if ($this->embedFailFast()) {
            return;
        }
        $this->getCache()->set($this->key('embed-failfast'), 1, [], self::EMBED_FAILFAST_SECONDS);
        $this->logger?->warning('VideoOptimizer /embed failed, pausing embed requests for a minute.', ['reason' => $reason]);
    }

    /**
     * Loads the embed configs that are not cached yet in parallel (at most 8 at a time) into the cache,
     * so that a grid of native players waits once instead of once per card. Stops at the first
     * transport error, 429 or 5xx (and pauses /embed for a minute); the later getEmbed() calls then
     * fail fast and the cards fall back to the hosted player.
     *
     * @param list<string> $uuids
     */
    public function prefetchEmbeds(array $uuids): void
    {
        if ($this->token() === '' || $this->embedFailFast()) {
            return;
        }
        $cache = $this->getCache();
        $pending = [];
        foreach (array_unique($uuids) as $uuid) {
            if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $uuid) !== 1) {
                continue;
            }
            $entry = $cache->get($this->key('embed:' . $uuid));
            $fresh = is_array($entry) && is_int($entry['fetchedAt'] ?? null) && (
                (array_key_exists('payload', $entry) && time() - $entry['fetchedAt'] < (is_int($entry['ttl'] ?? null) ? $entry['ttl'] : $this->softTtl()))
                || (is_array($entry['failure'] ?? null) && time() - $entry['fetchedAt'] < self::NEGATIVE_TTL)
            );
            if (!$fresh) {
                $pending[] = $uuid;
            }
        }

        $options = self::EMBED_REQUEST_OPTIONS + [
            'http_errors' => false,
            'allow_redirects' => false,
            'headers' => [
                'Accept' => 'application/json',
                'Authorization' => 'Bearer ' . $this->token(),
                'User-Agent' => $this->userAgent->get(),
            ],
        ];
        foreach (array_chunk($pending, self::EMBED_PARALLEL) as $chunk) {
            $promises = [];
            foreach ($chunk as $uuid) {
                $promises[$uuid] = $this->client()->requestAsync('GET', self::baseUrl() . '/embed/' . rawurlencode($uuid), $options);
            }
            $failed = '';
            foreach (\GuzzleHttp\Promise\Utils::settle($promises)->wait() as $uuid => $result) {
                $response = $result['value'] ?? null;
                if (!$response instanceof ResponseInterface) {
                    $reason = $result['reason'] ?? null;
                    $failed = $reason instanceof \Throwable ? $reason->getMessage() : 'transport error';
                    continue;
                }
                $status = $response->getStatusCode();
                $body = json_decode((string)$response->getBody(), true);
                if ($status === 429 || $status >= 500) {
                    $failed = 'HTTP ' . $status;
                } elseif ($status === 404 || ($status < 400 && is_array($body))) {
                    $payload = $status < 400 && is_array($body['data'] ?? null) ? $body['data'] : [];
                    $envelope = ['payload' => $payload, 'fetchedAt' => time(), 'tags' => ['vo_video_' . $uuid]];
                    if ($payload === []) {
                        $envelope['ttl'] = self::NEGATIVE_TTL;
                    }
                    $cache->set($this->key('embed:' . $uuid), $envelope, $envelope['tags'], self::CACHE_LIFETIME);
                }
            }
            if ($failed !== '') {
                $this->markEmbedFailure($failed);

                return;
            }
        }
    }

    /**
     * One video straight from the API, bypassing (and refreshing) the cache. For status polling
     * and read-modify-write edits. Empty array when the video does not exist.
     *
     * @return array<string, mixed>
     */
    public function getVideoFresh(string $uuid): array
    {
        $uuid = $this->assertUuid($uuid, 'video ID');
        try {
            $body = $this->request('GET', '/videos/' . rawurlencode($uuid));
        } catch (ApiErrorException $exception) {
            if ($exception->getHttpStatus() === 404) {
                return [];
            }
            throw $exception;
        }
        $video = is_array($body['data'] ?? null) ? $body['data'] : [];
        if ($video !== []) {
            $this->flushTags('vo_video_' . $uuid);
        }

        return $video;
    }

    /**
     * One page of videos (a single API request), optionally restricted to a library.
     *
     * @param list<string> $tags only videos carrying ALL of these tags
     * @param bool $fresh bypass the cache (backend module: current state of the first page)
     * @param int|null $cacheTtl lifetime in seconds of a cached page instead of the configured soft TTL
     * @return array{items: list<array<string, mixed>>, nextCursor: ?string}
     */
    public function listVideosPage(int $limit = 12, ?string $cursor = null, ?string $libraryId = null, array $tags = [], bool $fresh = false, ?int $cacheTtl = null): array
    {
        $limit = max(1, min(100, $limit));
        $query = ['limit' => $limit];
        $cacheTags = ['vo_lists'];

        $libraryId = trim((string)$libraryId);
        if ($libraryId !== '') {
            $libraryId = $this->assertLibraryId($libraryId);
            $query['library_id'] = $libraryId;
            $cacheTags[] = 'vo_library_' . $libraryId;
        }
        $tags = $this->normalizeTags($tags);
        if ($tags !== []) {
            $query['tags'] = implode(',', $tags);
        }
        $cursor = trim((string)$cursor);
        if ($cursor !== '') {
            if (preg_match('/^[A-Za-z0-9_=+\/.:-]{1,512}$/', $cursor) !== 1) {
                throw new InvalidArgumentException('Invalid pagination cursor.');
            }
            $query['cursor'] = $cursor;
        }

        $load = function () use ($query): array {
            $body = $this->request('GET', '/videos', ['query' => $query]);
            $items = [];
            foreach (is_array($body['data'] ?? null) ? $body['data'] : [] as $item) {
                if (is_array($item)) {
                    $items[] = $item;
                }
            }
            $pagination = is_array($body['pagination'] ?? null) ? $body['pagination'] : [];
            $next = trim((string)($pagination['next_cursor'] ?? ''));

            return [
                'items' => $items,
                'nextCursor' => (($pagination['has_more'] ?? false) === true && $next !== '') ? $next : null,
            ];
        };

        return $fresh ? $load() : $this->remember('page|' . md5(serialize($query)), $cacheTags, $load, $cacheTtl);
    }

    /**
     * Fetch the complete video list from the API, bypassing the soft TTL, and store it in the
     * cache. Unlike the cached readers this throws on API failure (no stale fallback), so callers
     * can tell "unchanged" from "unknown".
     *
     * @return list<array<string, mixed>>
     */
    public function refreshAllVideos(): array
    {
        $items = $this->loadList('/videos', []);
        $this->storeAllVideos($items);

        return $items;
    }

    /**
     * Store an already fetched complete video list as the fresh cache entry of listAllVideos().
     *
     * @param list<array<string, mixed>> $items
     */
    public function storeAllVideos(array $items): void
    {
        $tags = ['vo_lists'];
        $this->getCache()->set(
            $this->key('videos'),
            ['payload' => $items, 'fetchedAt' => time(), 'tags' => $tags],
            $tags,
            self::CACHE_LIFETIME
        );
    }

    // ------------------------------------------------------------------
    // Cache invalidation (webhook receiver / refresh command)
    // ------------------------------------------------------------------

    /**
     * Invalidate everything cached for one video (API cache and page cache).
     */
    public function flushVideo(string $uuid, ?string $libraryId = null): void
    {
        $tags = ['vo_video_' . $this->assertUuid($uuid, 'video ID'), 'vo_lists'];
        // Pages are flushed by video and lists only; the library tag stays on the API cache.
        $pageTags = $tags;
        $libraryId = trim((string)$libraryId);
        if ($libraryId !== '') {
            $tags[] = 'vo_library_' . $this->assertLibraryId($libraryId);
        }
        $this->flushTags(...$tags);
        $this->flushPageCacheTags($pageTags);
    }

    /**
     * Invalidate all cached video lists (API cache and page cache).
     */
    public function flushLists(): void
    {
        $this->flushTags('vo_lists');
        $this->flushPageCacheTags(['vo_lists']);
    }

    /**
     * Invalidate a library and the lists (API cache and page cache).
     */
    public function flushLibrary(string $libraryId): void
    {
        $libraryId = $this->assertLibraryId($libraryId);
        $tags = ['vo_libraries', 'vo_library_' . $libraryId, 'vo_lists'];
        $this->flushTags(...$tags);
        $this->flushPageCacheTags($tags);
    }

    /**
     * Invalidate the whole VideoOptimizer API cache and every page carrying VideoOptimizer tags.
     */
    public function flushAll(): void
    {
        try {
            $this->getCache()->flush();
        } catch (\Throwable $exception) {
            $this->logger?->warning('VideoOptimizer cache flush failed.', ['error' => $exception->getMessage()]);
        }
        // Page cache entries carry per-video/library tags that are not enumerable; flush the
        // known aggregate tags the frontend controllers always add.
        $this->flushPageCacheTags(['vo_lists', 'vo_libraries', 'vo_meta']);
    }

    /**
     * @param list<string> $tags
     */
    private function flushPageCacheTags(array $tags): void
    {
        try {
            $this->cacheManager->flushCachesInGroupByTags('pages', array_values(array_unique($tags)));
        } catch (\Throwable $exception) {
            $this->logger?->warning('VideoOptimizer page cache flush failed.', ['tags' => $tags, 'error' => $exception->getMessage()]);
        }
    }

    // ------------------------------------------------------------------
    // Libraries
    // ------------------------------------------------------------------

    /**
     * All libraries of the organization, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function listLibraries(): array
    {
        return $this->fetchList('libraries', '/libraries');
    }

    /**
     * One library by UUID; [] when it does not exist (404).
     *
     * @return array<string, mixed>
     */
    public function getLibrary(string $id): array
    {
        $id = trim($id);
        if ($id === '') {
            return [];
        }
        $id = $this->assertLibraryId($id);

        return $this->remember('library:' . $id, ['vo_library_' . $id, 'vo_libraries'], function () use ($id): array {
            try {
                $body = $this->request('GET', '/libraries/' . rawurlencode($id));
            } catch (ApiErrorException $exception) {
                if ($exception->getHttpStatus() === 404) {
                    return [];
                }
                throw $exception;
            }

            return is_array($body['data'] ?? null) ? $body['data'] : [];
        });
    }

    /**
     * The current state of a library, past the cache and without a stale fallback: saving codecs or
     * resolutions depends on it.
     *
     * @return array<string, mixed> empty when the library does not exist
     */
    public function getLibraryFresh(string $id): array
    {
        $id = $this->assertLibraryId($id);
        try {
            $body = $this->request('GET', '/libraries/' . rawurlencode($id));
        } catch (ApiErrorException $exception) {
            if ($exception->getHttpStatus() === 404) {
                return [];
            }
            throw $exception;
        }

        return is_array($body['data'] ?? null) ? $body['data'] : [];
    }

    /**
     * Create a library. `name` is required; the other keys are optional.
     *
     * @param array{name: string, description?: string, resolutions?: string, codec?: string, encoding_quality?: string} $data
     * @return array<string, mixed> the created library
     * @throws OutcomeUnknownException when the request timed out, the connection broke or a gateway answered 502/503/504 (the library may exist)
     */
    public function createLibrary(array $data): array
    {
        try {
            $body = $this->request('POST', '/libraries', ['json' => $data, 'timeout' => self::TIMEOUT_CREATE], retry: false);
        } catch (NetworkException | ApiErrorException $exception) {
            if ($exception instanceof ApiErrorException && !in_array($exception->getHttpStatus(), [502, 503, 504], true)) {
                throw $exception;
            }
            // The platform may have created the library although the answer did not arrive:
            // never serve the cached list that hides it, and tell the caller the outcome is unknown.
            $this->flushTags('vo_lists', 'vo_libraries');
            throw new OutcomeUnknownException($exception->getMessage(), $exception->getCode(), $exception);
        }
        $library = is_array($body['data'] ?? null) ? $body['data'] : [];

        if ($library !== []) {
            $this->flushTags('vo_lists');
        }

        return $library;
    }

    /**
     * Update name/description/codec/resolutions/encoding quality of a library.
     *
     * @param array{name?: string, description?: string, codec?: string, resolutions?: string, encoding_quality?: string} $data
     * @return array<string, mixed> the updated library
     */
    public function updateLibrary(string $id, array $data): array
    {
        $id = $this->assertLibraryId($id);
        $body = $this->request('PATCH', '/libraries/' . rawurlencode($id), ['json' => $data]);
        $library = is_array($body['data'] ?? null) ? $body['data'] : [];

        if ($library !== []) {
            // Only a changed ladder or quality re-encodes videos; a rename leaves pages valid.
            $reencodes = array_intersect_key($data, array_flip(['codec', 'resolutions', 'encoding_quality'])) !== [];
            $this->flushLibraryTags($id, $reencodes);
        }

        return $library;
    }

    public function deleteLibrary(string $id): void
    {
        $id = $this->assertLibraryId($id);
        $this->request('DELETE', '/libraries/' . rawurlencode($id));
        $this->flushLibraryTags($id);
    }

    /**
     * Re-queue encoding for the videos of the library. Finished renditions are kept unless
     * $force is set (needed after changing `encoding_quality`; the API limits this to 5 calls/hour).
     *
     * @return array<string, mixed>
     */
    public function reprocessLibrary(string $id, bool $force = false): array
    {
        $id = $this->assertLibraryId($id);
        $options = $force ? ['json' => ['force' => true]] : [];
        $body = $this->request('POST', '/libraries/' . rawurlencode($id) . '/reprocess', $options, retry: false);
        $this->flushLibraryTags($id);

        return is_array($body['data'] ?? null) ? $body['data'] : [];
    }

    // ------------------------------------------------------------------
    // Encodings / tags / subtitle languages (organization level)
    // ------------------------------------------------------------------

    /**
     * Codecs and resolutions the organization may enable.
     *
     * @return array{codecs: list<array{key: string, label: string, access: string, available: bool}>, resolutions: list<array{key: string, label: string, access: string, available: bool}>}
     */
    public function listEncodings(): array
    {
        return $this->remember('encodings', ['vo_meta'], fn(): array => $this->listEncodingsFresh());
    }

    /**
     * The catalog as it is now, past the cache and without a stale fallback: for a library without stored
     * resolutions it is what the library currently encodes.
     *
     * @return array{codecs: list<array{key: string, label: string, access: string, available: bool}>, resolutions: list<array{key: string, label: string, access: string, available: bool}>}
     */
    public function listEncodingsFresh(): array
    {
        // The endpoint returns {codecs, resolutions} directly — no data wrapper.
        $body = $this->request('GET', '/encodings');

        return [
            'codecs' => is_array($body['codecs'] ?? null) ? $body['codecs'] : [],
            'resolutions' => is_array($body['resolutions'] ?? null) ? $body['resolutions'] : [],
        ];
    }

    /**
     * Organization-wide tags with usage counts.
     *
     * @return list<array{name: string, video_count: int}>
     */
    public function listTags(): array
    {
        return $this->remember('tags', ['vo_lists'], function (): array {
            $body = $this->request('GET', '/tags');

            return is_array($body['data'] ?? null) ? array_values(array_filter($body['data'], 'is_array')) : [];
        });
    }

    /**
     * @return list<array{code: string, label: string, video_count: int}>
     */
    public function listSubtitleLanguages(): array
    {
        return $this->remember('sublangs', ['vo_sublangs'], function (): array {
            $body = $this->request('GET', '/subtitle-languages');

            return is_array($body['data'] ?? null) ? array_values(array_filter($body['data'], 'is_array')) : [];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function createSubtitleLanguage(string $code, ?string $label = null): array
    {
        $payload = ['code' => $this->assertLanguageCode($code)];
        $label = trim((string)$label);
        if ($label !== '') {
            // The API accepts at most 60 characters.
            $payload['label'] = mb_substr($label, 0, 60);
        }

        $body = $this->request('POST', '/subtitle-languages', ['json' => $payload], retry: false);
        $this->flushTags('vo_sublangs');

        return is_array($body['data'] ?? null) ? $body['data'] : [];
    }

    /**
     * Remove a subtitle language of the organization (409 `subtitle_language_in_use` while videos still have it).
     */
    public function deleteSubtitleLanguage(string $code): void
    {
        $code = $this->assertLanguageCode($code);
        $this->request('DELETE', '/subtitle-languages/' . rawurlencode($code), retry: false);
        $this->flushTags('vo_sublangs');
    }

    // ------------------------------------------------------------------
    // Video management
    // ------------------------------------------------------------------

    /**
     * Remote-URL ingest: the platform downloads a public https URL server-side.
     * Selfhosted (media-managed) libraries only.
     *
     * @param list<string> $tags
     * @param array<string, string> $metadata key => value (max 10 keys)
     * @return array{uuid: string, status: string}
     */
    public function ingestVideoFromUrl(string $libraryId, string $sourceUrl, ?string $title = null, array $tags = [], array $metadata = []): array
    {
        $payload = [
            'library_id' => $this->assertLibraryId($libraryId),
            'source_url' => trim($sourceUrl),
        ];
        if (trim((string)$title) !== '') {
            $payload['title'] = trim($title);
        }
        $tags = $this->normalizeTags($tags);
        if ($tags !== []) {
            $payload['tags'] = $tags;
        }
        $metadata = $this->normalizeMetadata($metadata);
        if ($metadata !== []) {
            $payload['metadata'] = $metadata;
        }

        $body = $this->request('POST', '/videos', ['json' => $payload], retry: false);
        $data = is_array($body['data'] ?? null) ? $body['data'] : [];
        if (!isset($data['uuid'])) {
            throw new ApiErrorException('VideoOptimizer ingest failed: unexpected API response.', 0);
        }

        $this->flushTags('vo_lists', 'vo_libraries');

        return ['uuid' => (string)$data['uuid'], 'status' => (string)($data['status'] ?? 'processing')];
    }

    /**
     * Update title and/or player options and/or tags and/or metadata of a video.
     * Tags replace the complete set; [] clears it.
     * Metadata is merged: keys sent are set; a null value removes that key;
     * metadata === null removes ALL keys.
     *
     * @param array{title?: string, option?: array<string, bool>, tags?: list<string>, metadata?: array<string, string|null>|null} $data
     * @return array<string, mixed> the updated video
     */
    public function updateVideo(string $uuid, array $data): array
    {
        $uuid = $this->assertUuid($uuid, 'video ID');
        $payload = [];
        if (isset($data['title'])) {
            $payload['title'] = (string)$data['title'];
        }
        if (isset($data['option']) && is_array($data['option'])) {
            $payload['option'] = array_intersect_key($data['option'], [
                'responsive' => true, 'autoplay' => true, 'preload' => true, 'loop' => true, 'muted' => true,
            ]);
        }
        if (array_key_exists('tags', $data) && is_array($data['tags'])) {
            $payload['tags'] = $this->normalizeTags($data['tags']);
        }
        if (array_key_exists('metadata', $data)) {
            if ($data['metadata'] === null) {
                $payload['metadata'] = null;
            } elseif (is_array($data['metadata'])) {
                $payload['metadata'] = $this->normalizeMetadata($data['metadata']);
            }
        }
        if ($payload === []) {
            return $this->getVideo($uuid);
        }

        $body = $this->request('PATCH', '/videos/' . rawurlencode($uuid), ['json' => $payload]);
        $video = is_array($body['data'] ?? null) ? $body['data'] : [];

        if ($video !== []) {
            $this->flushTags('vo_video_' . $uuid, 'vo_lists');
        }

        return $video;
    }

    public function deleteVideo(string $uuid): void
    {
        $uuid = $this->assertUuid($uuid, 'video ID');
        $this->request('DELETE', '/videos/' . rawurlencode($uuid));
        $this->flushTags('vo_video_' . $uuid, 'vo_lists', 'vo_libraries');
    }

    /**
     * Readable failure reason of a failed video (`error` string of `GET /videos/{uuid}`), '' when there is none.
     *
     * @param array<string, mixed> $video
     */
    public static function errorReason(array $video): string
    {
        $error = $video['error'] ?? null;
        if (!is_string($error)) {
            return '';
        }
        // No strip_tags (it would cut "file <2GB"): the output is always escaped by Fluid / textContent.
        $text = preg_replace('/[\x00-\x1F\x7F\s]+/u', ' ', $error) ?? '';

        return mb_substr(trim($text), 0, self::MAX_FAILURE_REASON_LENGTH);
    }

    /**
     * Auto-generated thumbnail frames of a ready video.
     *
     * @return list<array{index: int, url: string}>
     */
    public function listThumbnails(string $uuid): array
    {
        $uuid = $this->assertUuid($uuid, 'video ID');

        return $this->remember('thumbs2:' . $uuid, ['vo_video_' . $uuid], function () use ($uuid): array {
            try {
                $body = $this->request('GET', '/videos/' . rawurlencode($uuid) . '/thumbnails');
            } catch (ApiErrorException $exception) {
                if ($exception->getHttpStatus() === 404) {
                    return [];
                }
                throw $exception;
            }

            // Documented shape: {data: {thumbnails: [{index, url}]}}.
            $thumbnails = is_array($body['data'] ?? null) ? ($body['data']['thumbnails'] ?? null) : null;

            return is_array($thumbnails) ? array_values(array_filter($thumbnails, 'is_array')) : [];
        });
    }

    /**
     * Set the active thumbnail frame (0-9).
     *
     * @return array<string, mixed>
     */
    public function setThumbnail(string $uuid, int $index): array
    {
        $uuid = $this->assertUuid($uuid, 'video ID');
        $body = $this->request('POST', '/videos/' . rawurlencode($uuid) . '/thumbnail', [
            'json' => ['thumbnailIndex' => max(0, min(9, $index))],
        ], retry: false);

        $this->flushTags('vo_video_' . $uuid, 'vo_lists');

        return is_array($body['data'] ?? null) ? $body['data'] : [];
    }

    // ------------------------------------------------------------------
    // Custom poster (selfhosted libraries)
    // ------------------------------------------------------------------

    /** Image types the poster endpoints accept. */
    public const POSTER_CONTENT_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    /**
     * Start a custom poster upload: returns the object key and a presigned single-PUT URL.
     *
     * @return array{key: string, uploadUrl: string}
     */
    public function initiatePosterUpload(string $uuid, string $contentType, int $fileSize): array
    {
        $uuid = $this->assertUuid($uuid, 'video ID');
        if (!in_array($contentType, self::POSTER_CONTENT_TYPES, true)) {
            throw new InvalidArgumentException('Unsupported poster image type.');
        }
        if ($fileSize <= 0) {
            throw new InvalidArgumentException('Invalid poster file size.');
        }

        $body = $this->request('POST', '/videos/' . rawurlencode($uuid) . '/poster/initiate', [
            'json' => ['contentType' => $contentType, 'fileSize' => $fileSize],
        ], retry: false);
        $data = is_array($body['data'] ?? null) ? $body['data'] : [];
        if (!is_string($data['key'] ?? null) || !is_string($data['uploadUrl'] ?? null) || $data['key'] === '' || $data['uploadUrl'] === '') {
            throw new ApiErrorException('VideoOptimizer poster upload failed: unexpected API response.', 0);
        }

        return ['key' => $data['key'], 'uploadUrl' => $data['uploadUrl']];
    }

    /**
     * Confirm the poster upload; the API processes it and activates it by itself when done
     * (poll `poster.custom_status` of the video).
     */
    public function completePosterUpload(string $uuid, string $key): void
    {
        $uuid = $this->assertUuid($uuid, 'video ID');
        $key = trim($key);
        if ($key === '' || strlen($key) > 512 || preg_match('/[\x00-\x1F\x7F]/', $key) === 1) {
            throw new InvalidArgumentException('Invalid poster object key.');
        }

        $this->request('POST', '/videos/' . rawurlencode($uuid) . '/poster/complete', ['json' => ['key' => $key]], retry: false);
        $this->flushVideo($uuid);
    }

    /**
     * Switch the active poster between the processed custom upload and a thumbnail frame.
     *
     * @return array<string, mixed>
     */
    public function selectPoster(string $uuid, string $source, ?int $thumbnailIndex = null): array
    {
        $uuid = $this->assertUuid($uuid, 'video ID');
        if (!in_array($source, ['custom', 'thumbnail'], true)) {
            throw new InvalidArgumentException('Invalid poster source.');
        }
        $payload = ['source' => $source];
        if ($thumbnailIndex !== null) {
            $payload['thumbnailIndex'] = max(0, min(9, $thumbnailIndex));
        }

        $body = $this->request('POST', '/videos/' . rawurlencode($uuid) . '/poster/select', ['json' => $payload], retry: false);
        $this->flushVideo($uuid);

        return is_array($body['data'] ?? null) ? $body['data'] : [];
    }

    /** Remove the custom poster; the video falls back to its thumbnail frame. */
    public function deletePoster(string $uuid): void
    {
        $uuid = $this->assertUuid($uuid, 'video ID');
        $this->request('DELETE', '/videos/' . rawurlencode($uuid) . '/poster');
        $this->flushVideo($uuid);
    }

    /**
     * PUT a local file to a presigned storage URL (server-side poster upload from the file list).
     * Plain transfer: no API token, no redirects, only public https URLs.
     */
    public function putToPresignedUrl(string $url, string $filePath, string $contentType): void
    {
        if (!PublicHttpsUrl::isAllowed($url) || !StorageOrigin::allows($this->getStorageOrigin(), $url)) {
            throw new InvalidArgumentException('The storage URL is not allowed.');
        }
        $handle = is_file($filePath) ? fopen($filePath, 'rb') : false;
        if ($handle === false) {
            throw new ApiErrorException('VideoOptimizer upload failed: file not found or unreadable.', 0);
        }

        try {
            $response = $this->client()->request('PUT', $url, [
                'body' => Utils::streamFor($handle),
                'headers' => ['Content-Type' => $contentType, 'User-Agent' => $this->userAgent->get()],
                'http_errors' => false,
                'allow_redirects' => false,
                'timeout' => self::TIMEOUT_UPLOAD,
                'connect_timeout' => self::CONNECT_TIMEOUT_UPLOAD,
            ]);
        } catch (GuzzleException $exception) {
            $this->logger?->error('VideoOptimizer storage upload failed.', ['error' => $exception->getMessage()]);
            throw new NetworkException('VideoOptimizer storage upload failed (network error).', (int)$exception->getCode(), $exception);
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }

        if ($response->getStatusCode() >= 400) {
            throw new ApiErrorException(sprintf('VideoOptimizer storage upload failed (HTTP %d).', $response->getStatusCode()), $response->getStatusCode());
        }
    }

    // ------------------------------------------------------------------
    // Subtitles per video
    // ------------------------------------------------------------------

    /**
     * @return list<array<string, mixed>>
     */
    public function listSubtitles(string $uuid): array
    {
        $uuid = $this->assertUuid($uuid, 'video ID');

        return $this->remember('subs:' . $uuid, ['vo_video_' . $uuid], function () use ($uuid): array {
            try {
                $body = $this->request('GET', '/videos/' . rawurlencode($uuid) . '/subtitles');
            } catch (ApiErrorException $exception) {
                if ($exception->getHttpStatus() === 404) {
                    return [];
                }
                throw $exception;
            }

            return is_array($body['data'] ?? null) ? array_values(array_filter($body['data'], 'is_array')) : [];
        });
    }

    /**
     * Upload/replace the subtitle file for one language (SRT or WebVTT, max 2 MB).
     *
     * @return array<string, mixed>
     */
    public function uploadSubtitle(string $uuid, string $filePath, string $language, ?string $kind = null, bool $isDefault = false): array
    {
        $uuid = $this->assertUuid($uuid, 'video ID');
        $language = $this->assertLanguageCode($language);
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new ApiErrorException('VideoOptimizer subtitle upload failed: file not found or unreadable.', 0);
        }

        $handle = fopen($filePath, 'rb');
        if ($handle === false) {
            throw new ApiErrorException('VideoOptimizer subtitle upload failed: could not open file.', 0);
        }

        $fields = [
            ['name' => 'language', 'contents' => $language],
            ['name' => 'is_default', 'contents' => $isDefault ? 'true' : 'false'],
        ];
        if ($kind !== null && in_array($kind, ['subtitles', 'captions'], true)) {
            $fields[] = ['name' => 'kind', 'contents' => $kind];
        }

        try {
            $body = $this->request('POST', '/videos/' . rawurlencode($uuid) . '/subtitles', [
                'multipart' => array_merge($fields, [[
                    'name' => 'file',
                    'contents' => Utils::streamFor($handle),
                    'filename' => $this->safeFilename(basename($filePath), 'subtitle.vtt'),
                ]]),
            ], retry: false, upload: true);
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }

        $this->flushTags('vo_video_' . $uuid, 'vo_sublangs');

        return is_array($body['data'] ?? null) ? $body['data'] : [];
    }

    /**
     * The stored WebVTT file of one language (SRT uploads come back converted).
     */
    public function downloadSubtitle(string $uuid, string $language): string
    {
        $uuid = $this->assertUuid($uuid, 'video ID');
        $language = $this->assertLanguageCode($language);
        $body = $this->request('GET', '/videos/' . rawurlencode($uuid) . '/subtitles/' . rawurlencode($language), ['vo_raw' => true]);

        return (string)($body['raw'] ?? '');
    }

    public function deleteSubtitle(string $uuid, string $language): void
    {
        $uuid = $this->assertUuid($uuid, 'video ID');
        $language = $this->assertLanguageCode($language);
        $this->request('DELETE', '/videos/' . rawurlencode($uuid) . '/subtitles/' . rawurlencode($language));
        $this->flushTags('vo_video_' . $uuid, 'vo_sublangs');
    }

    // ------------------------------------------------------------------
    // Savings
    // ------------------------------------------------------------------

    /**
     * Savings compared to serving the original files.
     *
     * @param string|null $from optional first UTC day of the range (YYYY-MM-DD)
     * @param string|null $to optional last UTC day of the range (inclusive, YYYY-MM-DD)
     * @param string|null $libraryId restrict to one library
     * @param string|null $videoUuid restrict to one video
     * @return array<string, mixed> raw savings payload ({traffic_available, compression, range, all_time})
     */
    public function getSavings(?string $from = null, ?string $to = null, ?string $libraryId = null, ?string $videoUuid = null): array
    {
        $query = [];
        $from = trim((string)$from);
        $to = trim((string)$to);
        if ($from !== '') {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) !== 1) {
                throw new ApiErrorException('VideoOptimizer savings error: "from" must be YYYY-MM-DD.', 0);
            }
            $query['from'] = $from;
        }
        if ($to !== '') {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) !== 1) {
                throw new ApiErrorException('VideoOptimizer savings error: "to" must be YYYY-MM-DD.', 0);
            }
            $query['to'] = $to;
        }
        $libraryId = trim((string)$libraryId);
        if ($libraryId !== '') {
            $query['library_id'] = $this->assertLibraryId($libraryId);
        }
        $videoUuid = trim((string)$videoUuid);
        if ($videoUuid !== '') {
            $query['video_uuid'] = $this->assertUuid($videoUuid, 'video ID');
        }

        $path = '/savings';
        if ($query !== []) {
            $path .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }
        $body = $this->request('GET', $path);

        return is_array($body['data'] ?? null) ? $body['data'] : [];
    }

    // ------------------------------------------------------------------
    // Uploads
    // ------------------------------------------------------------------

    /**
     * Upload a local file into a library and queue encoding.
     *
     * Uses the presigned multipart flow for large files in media-managed
     * libraries (avoids buffering the whole file through one request);
     * everything else goes through the plain multipart endpoint.
     *
     * @param list<string> $tags
     * @param array<string, string> $metadata key => value (max 10 keys)
     * @return array{uuid: string, status: string}
     */
    public function uploadVideo(string $libraryId, string $filePath, string $filename, ?string $title = null, array $tags = [], array $metadata = []): array
    {
        $libraryId = $this->assertLibraryId($libraryId);
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new ApiErrorException('VideoOptimizer upload failed: file not found or unreadable.', 0);
        }

        $size = (int)filesize($filePath);
        if ($size <= 0) {
            throw new ApiErrorException('VideoOptimizer upload failed: file is empty.', 0);
        }

        $tags = $this->normalizeTags($tags);
        $metadata = $this->normalizeMetadata($metadata);
        $library = $this->getLibrary($libraryId);
        if ($library !== [] && ($library['media_managed'] ?? false) === true && $size >= self::PRESIGNED_THRESHOLD_BYTES) {
            return $this->uploadPresigned($libraryId, $filePath, $filename, $title, $size, $tags, $metadata);
        }

        return $this->uploadMultipart($libraryId, $filePath, $filename, $title, $tags, $metadata);
    }

    /**
     * Begin a presigned multipart upload (selfhosted/media-managed libraries only).
     *
     * @return array<string, mixed> session with uuid, key, uploadId, partSize and parts[]
     */
    public function initiateUpload(string $libraryId, string $filename, string $contentType, int $fileSize): array
    {
        $body = $this->request('POST', '/videos/upload/initiate', ['json' => [
            'libraryId' => $this->assertLibraryId($libraryId),
            'filename' => $this->safeFilename($filename, 'upload.mp4'),
            'contentType' => $contentType,
            'fileSize' => $fileSize,
        ]], retry: false, upload: true);

        return is_array($body['data'] ?? null) ? $body['data'] : [];
    }

    /**
     * Finalize a presigned multipart upload (idempotent, safe to retry).
     *
     * @param array<string, mixed> $session the initiate response data
     * @param list<array{partNumber: int, etag: string}> $parts
     * @param list<string> $tags
     * @param array<string, string|null> $metadata
     * @return array<string, mixed>
     */
    public function completeUpload(string $libraryId, array $session, ?string $title, array $parts, array $tags = [], array $metadata = []): array
    {
        $payload = [
            'libraryId' => $this->assertLibraryId($libraryId),
            'uuid' => (string)($session['uuid'] ?? ''),
            'key' => (string)($session['key'] ?? ''),
            'uploadId' => (string)($session['uploadId'] ?? ''),
            'parts' => $parts,
        ];
        if (is_string($title) && trim($title) !== '') {
            $payload['title'] = trim($title);
        }
        $tags = $this->normalizeTags($tags);
        if ($tags !== []) {
            $payload['tags'] = $tags;
        }
        // In a create payload there is no removal sentinel; drop nulls.
        $metadata = array_filter($this->normalizeMetadata($metadata), fn($value) => $value !== null);
        if ($metadata !== []) {
            $payload['metadata'] = $metadata;
        }

        $body = $this->request('POST', '/videos/upload/complete', ['json' => $payload], upload: true);
        $this->flushTags('vo_lists', 'vo_libraries');

        return is_array($body['data'] ?? null) ? $body['data'] : [];
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    /**
     * @param list<string> $tags
     * @param array<string, string> $metadata
     * @return array{uuid: string, status: string}
     */
    private function uploadMultipart(string $libraryId, string $filePath, string $filename, ?string $title, array $tags, array $metadata = []): array
    {
        $headers = ['x-library-id' => $libraryId];
        // Raw non-ASCII header bytes get misread by the API; send plain-ASCII titles in the
        // header and set any other title via PATCH (JSON, UTF-8) after the upload.
        $patchTitle = null;
        $cleanTitle = $title !== null ? trim((string)preg_replace('/[\x00-\x1F\x7F]/u', ' ', $title)) : '';
        if ($cleanTitle !== '') {
            if (preg_match('/^[\x20-\x7E]+$/', $cleanTitle) === 1) {
                $headers['x-title'] = substr($cleanTitle, 0, 200);
            } else {
                $patchTitle = mb_substr($cleanTitle, 0, 200);
            }
        }
        if ($tags !== []) {
            $headers['x-tags'] = implode(',', array_map('rawurlencode', $tags));
        }

        $handle = fopen($filePath, 'rb');
        if ($handle === false) {
            throw new ApiErrorException('VideoOptimizer upload failed: could not open file.', 0);
        }

        try {
            $body = $this->request('POST', '/videos', [
                'headers' => $headers,
                'multipart' => [[
                    'name' => 'file',
                    'contents' => Utils::streamFor($handle),
                    'filename' => $this->safeFilename($filename, 'upload.mp4'),
                ]],
            ], retry: false, upload: true);
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }

        $data = is_array($body['data'] ?? null) ? $body['data'] : [];
        if (!isset($data['uuid'])) {
            throw new ApiErrorException('VideoOptimizer upload failed: unexpected API response.', 0);
        }

        $uuid = (string)$data['uuid'];

        // The multipart variant has no metadata field; set it via PATCH after the upload.
        $metadata = $this->normalizeMetadata($metadata);
        $metadata = array_filter($metadata, fn($value) => $value !== null);
        $patch = [];
        if ($metadata !== []) {
            $patch['metadata'] = $metadata;
        }
        if ($patchTitle !== null) {
            $patch['title'] = $patchTitle;
        }
        if ($patch !== []) {
            try {
                $this->updateVideo($uuid, $patch);
            } catch (ApiErrorException $exception) {
                $this->flushTags('vo_lists', 'vo_libraries');
                throw new ApiErrorException(
                    'VideoOptimizer upload succeeded (video ' . substr($uuid, 0, 8) . '…) but title/metadata could not be set: ' . $exception->getMessage(),
                    (int)$exception->getCode(),
                    $exception
                );
            }
        }

        $this->flushTags('vo_lists', 'vo_libraries');

        return ['uuid' => $uuid, 'status' => (string)($data['status'] ?? 'processing')];
    }

    /**
     * @param list<string> $tags
     * @param array<string, string> $metadata
     * @return array{uuid: string, status: string}
     */
    private function uploadPresigned(string $libraryId, string $filePath, string $filename, ?string $title, int $size, array $tags, array $metadata = []): array
    {
        $session = $this->initiateUpload($libraryId, $filename, $this->guessContentType($filename), $size);
        if (!isset($session['uuid'], $session['key'], $session['uploadId']) || !is_array($session['parts'] ?? null)) {
            throw new ApiErrorException('VideoOptimizer upload failed: unexpected initiate response.', 0);
        }

        $partSize = (int)($session['partSize'] ?? 0);
        if ($partSize <= 0) {
            throw new ApiErrorException('VideoOptimizer upload failed: missing part size in initiate response.', 0);
        }

        $parts = [];
        foreach ($session['parts'] as $part) {
            $partNumber = (int)($part['partNumber'] ?? 0);
            $url = (string)($part['url'] ?? '');
            if ($partNumber <= 0 || $url === '' || strtolower((string)parse_url($url, PHP_URL_SCHEME)) !== 'https') {
                throw new ApiErrorException('VideoOptimizer upload failed: malformed part in initiate response.', 0);
            }

            $offset = ($partNumber - 1) * $partSize;
            $length = min($partSize, $size - $offset);
            $etag = $this->putPart($url, $filePath, $offset, $length);
            $parts[] = ['partNumber' => $partNumber, 'etag' => $etag];
        }

        $data = $this->completeUpload($libraryId, $session, $title, $parts, $tags, $metadata);
        $uuid = (string)($data['uuid'] ?? $session['uuid']);

        $this->flushTags('vo_lists', 'vo_libraries');

        return [
            'uuid' => $uuid,
            'status' => ($data['success'] ?? false) === true ? 'processing' : 'unknown',
        ];
    }

    private function putPart(string $url, string $filePath, int $offset, int $length): string
    {
        $handle = fopen($filePath, 'rb');
        if ($handle === false) {
            throw new ApiErrorException('VideoOptimizer upload failed: could not open file.', 0);
        }

        try {
            $stream = Utils::streamFor($handle);
            $chunk = new LimitStream($stream, $length, $offset);
            $response = $this->client()->request('PUT', $url, [
                'body' => $chunk,
                'http_errors' => false,
                'allow_redirects' => false,
                'timeout' => self::TIMEOUT_UPLOAD,
                'connect_timeout' => self::CONNECT_TIMEOUT_UPLOAD,
            ]);
        } catch (GuzzleException $exception) {
            throw new NetworkException(
                'VideoOptimizer upload failed while sending a file part: ' . $exception->getMessage(),
                (int)$exception->getCode(),
                $exception
            );
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }

        $status = $response->getStatusCode();
        if ($status >= 400) {
            throw new ApiErrorException(
                sprintf('VideoOptimizer upload failed while sending a file part (HTTP %d).', $status),
                $status
            );
        }

        $etag = trim((string)$response->getHeaderLine('ETag'), '"');
        if ($etag === '') {
            throw new ApiErrorException('VideoOptimizer upload failed: no ETag returned for a file part.', 0);
        }

        return $etag;
    }

    private function guessContentType(string $filename): string
    {
        return match (strtolower(pathinfo($filename, PATHINFO_EXTENSION))) {
            'mp4' => 'video/mp4',
            'm4v' => 'video/x-m4v',
            'mov' => 'video/quicktime',
            'webm' => 'video/webm',
            'mkv' => 'video/x-matroska',
            'avi' => 'video/x-msvideo',
            default => 'application/octet-stream',
        };
    }

    /**
     * Cursor-paginated list fetch with caching and de-duplication.
     *
     * @param array<string, scalar> $query
     * @param list<string> $tags
     * @return list<array<string, mixed>>
     */
    private function fetchList(string $keySuffix, string $path, array $query = [], array $tags = ['vo_lists']): array
    {
        $suffix = $query === [] ? $keySuffix : $keySuffix . '|' . md5(serialize($query));

        return $this->remember($suffix, $tags, fn (): array => $this->loadList($path, $query));
    }

    /**
     * Uncached cursor-paginated list load.
     *
     * @param array<string, scalar> $query
     * @return list<array<string, mixed>>
     */
    private function loadList(string $path, array $query): array
    {
        $items = [];
        $seen = [];
        $cursor = null;
        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $pageQuery = $query + ['limit' => self::PAGE_LIMIT];
            if ($cursor !== null) {
                $pageQuery['cursor'] = $cursor;
            }

            $body = $this->request('GET', $path, ['query' => $pageQuery]);
            $data = is_array($body['data'] ?? null) ? $body['data'] : [];
            foreach ($data as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $id = (string)($item['uuid'] ?? $item['id'] ?? '');
                if ($id !== '') {
                    if (isset($seen[$id])) {
                        continue;
                    }
                    $seen[$id] = true;
                }
                $items[] = $item;
            }

            $pagination = is_array($body['pagination'] ?? null) ? $body['pagination'] : [];
            if (($pagination['has_more'] ?? false) !== true || trim((string)($pagination['next_cursor'] ?? '')) === '') {
                break;
            }
            $cursor = (string)$pagination['next_cursor'];
        }

        return $items;
    }

    /**
     * Stale-while-error cache wrapper.
     *
     * Entries live for CACHE_LIFETIME; the configured TTL is a soft TTL. A stale entry is
     * served when the refresh fails (and re-armed for NEGATIVE_TTL so the API is not
     * hammered during an outage). Without any copy, the failure itself is remembered
     * for NEGATIVE_TTL seconds.
     *
     * @param list<string> $tags
     * @param callable(): mixed $loader
     */
    private function remember(string $suffix, array $tags, callable $loader, ?int $ttl = null): mixed
    {
        $cache = $this->getCache();
        $key = $this->key($suffix);
        $now = time();
        $entry = $cache->get($key);
        $stale = null;

        if (is_array($entry) && isset($entry['fetchedAt']) && is_int($entry['fetchedAt'])) {
            if (array_key_exists('payload', $entry)) {
                $ttl = isset($entry['ttl']) && is_int($entry['ttl']) ? $entry['ttl'] : $this->softTtl();
                if ($now - $entry['fetchedAt'] < $ttl) {
                    return $entry['payload'];
                }
                $stale = $entry;
            } elseif (is_array($entry['failure'] ?? null) && $now - $entry['fetchedAt'] < self::NEGATIVE_TTL) {
                throw $this->rebuildFailure($entry['failure']);
            }
        }

        try {
            $payload = $loader();
        } catch (InvalidArgumentException $exception) {
            throw $exception;
        } catch (VideoOptimizerException $exception) {
            if ($stale !== null) {
                $this->logger?->warning('VideoOptimizer API unavailable, serving stale cache entry.', [
                    'key' => $suffix,
                    'error' => $exception->getMessage(),
                ]);
                $stale['fetchedAt'] = $now;
                $stale['ttl'] = self::NEGATIVE_TTL;
                $cache->set($key, $stale, $stale['tags'] ?? $tags, self::CACHE_LIFETIME);

                return $stale['payload'];
            }
            if ($this->hasToken()) {
                $cache->set($key, [
                    'fetchedAt' => $now,
                    'failure' => [
                        'network' => $exception instanceof NetworkException,
                        'status' => $exception instanceof ApiErrorException ? $exception->getHttpStatus() : 0,
                        'message' => $exception->getMessage(),
                        'code' => $exception instanceof ApiErrorException ? $exception->getApiCode() : null,
                    ],
                ], [], self::NEGATIVE_TTL);
            }
            throw $exception;
        }

        // A video entry also belongs to its library, so library flushes drop it too.
        if (str_starts_with($suffix, 'video:') && is_array($payload)
            && is_string($payload['library_id'] ?? null)
            && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $payload['library_id']) === 1
        ) {
            $tags[] = 'vo_library_' . $payload['library_id'];
        }

        $envelope = ['payload' => $payload, 'fetchedAt' => $now, 'tags' => $tags];
        if ($ttl !== null) {
            $envelope['ttl'] = $ttl;
        }
        if ($payload === []) {
            // Empty results (e.g. unknown IDs) are only remembered briefly.
            $envelope['ttl'] = self::NEGATIVE_TTL;
        }
        $cache->set($key, $envelope, $tags, self::CACHE_LIFETIME);

        return $payload;
    }

    /**
     * @param array<string, mixed> $failure
     */
    private function rebuildFailure(array $failure): VideoOptimizerException
    {
        $message = (string)($failure['message'] ?? 'VideoOptimizer API request failed.');

        return ($failure['network'] ?? false) === true
            ? new NetworkException($message)
            : new ApiErrorException($message, (int)($failure['status'] ?? 0), null, is_string($failure['code'] ?? null) ? $failure['code'] : null);
    }

    /**
     * API cache and page cache of a library's videos and lists (pages carry vo_library_<id>).
     */
    private function flushLibraryTags(string $id, bool $pages = true): void
    {
        $tags = ['vo_library_' . $id, 'vo_lists'];
        $this->flushTags(...$tags);
        if ($pages) {
            $this->flushPageCacheTags($tags);
        }
    }

    private function flushTags(string ...$tags): void
    {
        foreach (array_unique($tags) as $tag) {
            try {
                $this->getCache()->flushByTag($tag);
            } catch (\Throwable $exception) {
                $this->logger?->warning('VideoOptimizer cache flush failed.', ['tag' => $tag, 'error' => $exception->getMessage()]);
            }
        }
    }

    /**
     * basename + strip quotes, control characters and path separators for multipart filenames.
     */
    private function safeFilename(string $filename, string $fallback): string
    {
        $name = basename(str_replace('\\', '/', $filename));
        $name = preg_replace('/[\x00-\x1F\x7F"\\\\\/]/u', '', $name) ?? '';
        $name = trim($name);

        return $name !== '' ? mb_substr($name, 0, 200) : $fallback;
    }

    /**
     * Trim, de-duplicate (case-insensitive) and limit tags to the API rules.
     *
     * @param list<string> $tags
     * @return list<string>
     */
    private function normalizeTags(array $tags): array
    {
        $result = [];
        $seen = [];
        foreach ($tags as $tag) {
            $name = trim((string)$tag);
            if ($name === '' || mb_strlen($name) > 50 || str_contains($name, ',')) {
                continue;
            }
            $needle = strtolower($name);
            if (isset($seen[$needle])) {
                continue;
            }
            $seen[$needle] = true;
            $result[] = $name;
            if (count($result) === 20) {
                break;
            }
        }

        return $result;
    }

    /**
     * Trim, validate and cap metadata key/value pairs to the API rules.
     * A null value is kept as a removal sentinel (only valid in PATCH payloads).
     * Invalid keys/values are dropped silently; count is capped at 10.
     *
     * @param array<string, string|null> $metadata
     * @return array<string, string|null>
     */
    private function normalizeMetadata(array $metadata, int $maxKeys = 10): array
    {
        $result = [];
        $sets = 0;
        foreach ($metadata as $key => $value) {
            $key = trim((string)$key);
            if ($key === '' || mb_strlen($key) > 40 || preg_match('/^[a-z0-9][a-z0-9_.-]{0,39}$/', $key) !== 1) {
                continue;
            }
            if ($value === null) {
                $result[$key] = null;
                continue;
            }
            $value = trim((string)$value);
            if ($value === '' || mb_strlen($value) > 64) {
                continue;
            }
            $value = preg_replace('/[\x00-\x1F\x7F]/u', '', $value) ?? '';
            if ($value === '') {
                continue;
            }
            // The API limit counts the keys being set; removals (null) do not count.
            if ($sets >= $maxKeys) {
                continue;
            }
            $result[$key] = $value;
            $sets++;
        }

        return $result;
    }

    private function client(): ClientInterface
    {
        if ($this->httpClient === null) {
            $this->httpClient = $this->guzzleClientFactory->getClient();
        }

        return $this->httpClient;
    }

    private function isFrontendRequest(): bool
    {
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        if (!$request instanceof ServerRequestInterface) {
            return false;
        }
        try {
            return ApplicationType::fromRequest($request)->isFrontend();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Perform an API request with retry/backoff for transient failures.
     *
     * Retries: transport errors and HTTP 5xx/429 (never for non-idempotent calls, see $retry).
     * In frontend requests at most 2 attempts are made and the total sleep is capped at 1 s,
     * so a flaky API cannot stall page rendering (callers fall back to stale cache).
     *
     * @param array<string, mixed> $options Guzzle request options (query/json/multipart/headers)
     * @param bool $upload use the long timeout profile (file transfers)
     * @return array<string, mixed> decoded JSON body
     */
    private function request(string $method, string $path, array $options = [], bool $retry = true, bool $upload = false): array
    {
        $token = $this->token();
        if ($token === '') {
            throw new VideoOptimizerException('VideoOptimizer API token is not configured.');
        }

        // Raw mode: the endpoint answers with a file (e.g. WebVTT), not JSON.
        $raw = ($options['vo_raw'] ?? false) === true;
        unset($options['vo_raw']);
        $options['headers'] = ['Accept' => $raw ? '*/*' : 'application/json'] + ($options['headers'] ?? []);
        $options['headers']['Authorization'] = 'Bearer ' . $token;
        // Overrides TYPO3's default `User-Agent: TYPO3` ($GLOBALS['TYPO3_CONF_VARS']['HTTP']['headers']).
        $options['headers']['User-Agent'] = $this->userAgent->get();
        $options += [
            'http_errors' => false,
            'allow_redirects' => false,
            'timeout' => $upload ? self::TIMEOUT_UPLOAD : self::TIMEOUT_JSON,
            'connect_timeout' => $upload ? self::CONNECT_TIMEOUT_UPLOAD : self::CONNECT_TIMEOUT_JSON,
        ];

        $frontend = $this->isFrontendRequest();
        $maxAttempts = $frontend ? self::FRONTEND_RETRY_ATTEMPTS : self::RETRY_ATTEMPTS;
        $slept = 0.0;

        $lastException = null;
        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                $response = $this->client()->request($method, self::baseUrl() . $path, $options);
            } catch (GuzzleException $exception) {
                $lastException = $exception;
                if ($retry && $attempt < $maxAttempts && $this->sleepBeforeRetry($attempt, '', $frontend, $slept)) {
                    continue;
                }
                $this->logger?->error('VideoOptimizer API transport error.', [
                    'method' => $method,
                    'path' => $path,
                    'error' => $exception->getMessage(),
                ]);
                throw new NetworkException(
                    'VideoOptimizer API request failed (network error).',
                    (int)$exception->getCode(),
                    $exception
                );
            }

            $status = $response->getStatusCode();
            $rawBody = (string)$response->getBody();
            $body = json_decode($rawBody, true);

            if ($status < 400 && $raw) {
                return ['raw' => $rawBody];
            }
            if ($status < 400 && is_array($body)) {
                return $body;
            }

            if ($retry && ($status >= 500 || $status === 429) && $attempt < $maxAttempts
                && $this->sleepBeforeRetry($attempt, $response->getHeaderLine('Retry-After'), $frontend, $slept)
            ) {
                continue;
            }

            $this->logger?->log(
                $status === 404 ? 'debug' : ($status >= 500 ? 'error' : 'warning'),
                'VideoOptimizer API error response.',
                ['method' => $method, 'path' => $path, 'status' => $status, 'body' => mb_substr($rawBody, 0, 4000)]
            );

            $message = sprintf(
                'VideoOptimizer API error (HTTP %d): %s',
                $status,
                $this->extractErrorMessage($rawBody, $body)
            );
            if ($status === 429) {
                $rateLimitParts = [];
                $retryAfter = trim($response->getHeaderLine('Retry-After'));
                $limit = trim($response->getHeaderLine('X-RateLimit-Limit'));
                $remaining = trim($response->getHeaderLine('X-RateLimit-Remaining'));
                if ($retryAfter !== '') {
                    $rateLimitParts[] = 'Retry-After: ' . $this->cleanText($retryAfter, 20) . 's';
                }
                if ($limit !== '') {
                    $rateLimitParts[] = 'limit: ' . $this->cleanText($limit, 20);
                }
                if ($remaining !== '') {
                    $rateLimitParts[] = 'remaining: ' . $this->cleanText($remaining, 20);
                }
                if ($rateLimitParts !== []) {
                    $message .= ' [' . implode(', ', $rateLimitParts) . ']';
                }
            }

            throw new ApiErrorException($message, $status, null, $this->extractErrorCode($body));
        }

        throw new NetworkException(
            'VideoOptimizer API request failed after retries.',
            0,
            $lastException instanceof \Throwable ? $lastException : null
        );
    }

    /**
     * Short, tag-free message from a decoded error body (never the raw body).
     *
     * @param mixed $decoded
     */
    private function extractErrorMessage(string $raw, mixed $decoded): string
    {
        $text = '';
        if (is_array($decoded)) {
            $error = $decoded['error'] ?? null;
            if (is_array($error) && is_string($error['message'] ?? null)) {
                $text = $error['message'];
            } elseif (is_string($decoded['message'] ?? null)) {
                $text = $decoded['message'];
            } elseif (is_string($error)) {
                $text = $error;
            }
        }
        $text = $this->cleanText($text, self::MAX_ERROR_MESSAGE_LENGTH);
        if ($text !== '') {
            return $text;
        }

        return trim($raw) === '' ? 'empty response' : 'unexpected response';
    }

    /**
     * Machine-readable error code (`data.code`, e.g. `source_url_video_platform`) or null.
     */
    private function extractErrorCode(mixed $decoded): ?string
    {
        $code = is_array($decoded) && is_array($decoded['data'] ?? null) ? ($decoded['data']['code'] ?? null) : null;

        return is_string($code) && preg_match('/^[a-z0-9_.-]{1,64}$/i', $code) === 1 ? $code : null;
    }

    private function cleanText(string $text, int $maxLength): string
    {
        $text = strip_tags($text);
        $text = preg_replace('/[\x00-\x1F\x7F\s]+/u', ' ', $text) ?? '';
        $text = trim($text);

        return mb_strlen($text) > $maxLength ? mb_substr($text, 0, $maxLength - 1) . '…' : $text;
    }

    /**
     * Sleep before the next attempt.
     *
     * @return bool false when the retry must be abandoned (frontend budget exceeded)
     */
    private function sleepBeforeRetry(int $attempt, string $retryAfterHeader, bool $frontend, float &$slept): bool
    {
        $delay = (self::RETRY_BASE_DELAY_MS * (2 ** ($attempt - 1))) / 1000;
        $retryAfter = trim($retryAfterHeader);
        if ($retryAfter !== '' && is_numeric($retryAfter) && (float)$retryAfter > 0) {
            // Honor the server's Retry-After (capped) over our computed backoff.
            $delay = min((float)$retryAfter, self::BACKEND_MAX_RETRY_AFTER);
        }

        if ($frontend) {
            if ($slept + $delay > self::FRONTEND_MAX_SLEEP) {
                return false;
            }
        }

        $slept += $delay;
        usleep((int)round($delay * 1_000_000));

        return true;
    }

    private function getCache(): FrontendInterface
    {
        if ($this->cache === null) {
            $this->cache = $this->cacheManager->getCache('videooptimizer');
        }

        return $this->cache;
    }

    /**
     * Scope cache keys to the configured API token (HMAC with the install's encryption key,
     * so the token cannot be derived from cache keys) so different organizations never collide.
     */
    private function key(string $suffix): string
    {
        $token = $this->token();
        $secret = (string)($GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] ?? '');
        $fingerprint = $token !== ''
            ? substr(hash_hmac('sha256', $token, $secret), 0, 12)
            : 'noauth';

        // Cache entry identifiers only allow [a-zA-Z0-9_%\-&]; normalize everything else.
        $raw = 'vo_' . $fingerprint . ':' . $suffix;

        return substr(preg_replace('/[^a-zA-Z0-9_%\-&]/', '_', $raw) ?? $raw, 0, 250);
    }
}
