<?php

declare(strict_types=1);

namespace ScaleCommerce\VideoOptimizer\Support;

use TYPO3\CMS\Core\Core\Environment;

/**
 * Test mode for the end-to-end tests (Tests/E2E): the server-side API client talks to a local fake API instead
 * of https://api.videooptimizer.eu. Nothing else changes: the media and storage allowlists, the CSP and the
 * browser scripts stay as they are (the tests map the production host names to the fake in the browser).
 *
 * Switched on only by the environment variable VO_E2E_API_BASE (not by a backend setting) AND only in the
 * application context "Testing" or the sub-context "Development/E2E" (plain Development is not enough: the real
 * API token is sent to the base URL), and only for a loopback host or host.docker.internal. A production or
 * ordinary development site can therefore never be pointed at another server. Without the variable nothing changes.
 */
final class E2eMode
{
    /** The fake API runs on this machine (or is reached from a container through host.docker.internal). */
    private const HOSTS = ['127.0.0.1', 'localhost', '[::1]', 'host.docker.internal'];

    public const CONTEXT = 'Development/E2E';

    /**
     * The API base URL (http or https, no credentials, query or fragment) when the test mode is on, else null.
     */
    public static function resolve(string $apiBase, bool $contextAllowed): ?string
    {
        $apiBase = rtrim(trim($apiBase), '/');
        if (!$contextAllowed || $apiBase === '') {
            return null;
        }
        $parts = parse_url($apiBase);
        if ($parts === false || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            || !in_array(strtolower((string)($parts['host'] ?? '')), self::HOSTS, true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || preg_match('/[\x00-\x20\x7f<>"\'\\\\]/', $apiBase) === 1
        ) {
            return null;
        }

        return $apiBase;
    }

    /** API base URL of the fake API, or null in normal operation. */
    public static function apiBase(): ?string
    {
        $apiBase = getenv('VO_E2E_API_BASE');
        if (!is_string($apiBase) || trim($apiBase) === '') {
            return null;
        }
        try {
            $context = Environment::getContext();
            $allowed = $context->isTesting() || (string)$context === self::CONTEXT;
        } catch (\Throwable) {
            $allowed = false;
        }

        return self::resolve($apiBase, $allowed);
    }
}
