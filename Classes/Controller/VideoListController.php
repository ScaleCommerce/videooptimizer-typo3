<?php

declare(strict_types=1);

namespace ScaleCommerce\VideoOptimizer\Controller;

use Psr\Http\Message\ResponseInterface;
use ScaleCommerce\VideoOptimizer\Api\FailureKind;
use ScaleCommerce\VideoOptimizer\Api\ReadyPages;
use ScaleCommerce\VideoOptimizer\Api\VideoOptimizerException;
use ScaleCommerce\VideoOptimizer\Player\ElementOptions;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\HttpUtility;
use TYPO3\CMS\Frontend\Page\CacheHashCalculator;

class VideoListController extends AbstractVideoController
{
    private const PAGE_SIZE = 24;

    /**
     * The "cursor" request argument is only honoured when a cHash that covers it matches (links built with
     * f:link.action carry one), see usableCursor(): TYPO3 itself lets a missing cHash through by default and, depending
     * on the site's configuration, a wrong or non-covering one. Anything else (also a malformed cursor: charset,
     * up to 200 characters) shows the first page without an API call for the cursor. The cursor is only ever
     * passed to the list endpoint and never sets the service-wide embed fail-fast marker.
     */
    public function listAction(?string $cursor = null): ResponseInterface
    {
        $cursor = $this->usableCursor($cursor);

        $videos = [];
        $nextCursor = null;
        $errorCode = '';
        $errorDetail = '';

        try {
            $page = $this->loadPage($cursor);
            $videos = is_array($page['items'] ?? null) ? $page['items'] : [];
            $next = $page['nextCursor'] ?? null;
            $nextCursor = is_string($next) && preg_match(self::VALIDATION_CURSOR, $next) === 1 ? $next : null;
        } catch (VideoOptimizerException|\InvalidArgumentException $exception) {
            $errorCode = FailureKind::of($exception);
            $errorDetail = $exception->getMessage();
        }

        $shaped = $this->withNativeCards($this->shapeVideos($videos));
        $this->addVideoListStructuredData($shaped);
        $this->registerPageCache([], true, $errorCode !== '');

        $this->view->assign('videos', $shaped);
        $this->view->assign('count', count($shaped));
        $this->view->assign('cursor', $cursor);
        $this->view->assign('nextCursor', $nextCursor);
        $this->view->assign('error', $this->errorForTemplate(
            $errorCode !== '' ? $errorCode : ($shaped === [] ? $this->missingTokenCode() : ''),
            $errorDetail
        ));

        return $this->htmlResponse();
    }

    /**
     * Ready videos only; further API pages (at most three calls) fill a page that has few.
     *
     * @return array{items: list<array<string, mixed>>, nextCursor: ?string}
     */
    protected function loadPage(?string $cursor): array
    {
        $libraryId = $this->configuredLibraryId();
        $tags = ElementOptions::tagFilter($this->currentRecord());

        return ReadyPages::collect(
            fn (?string $at, int $limit): array => $this->client->listVideosPage($limit, $at, $libraryId !== '' ? $libraryId : null, $tags),
            ElementOptions::itemCount($this->currentRecord(), self::PAGE_SIZE),
            $cursor
        );
    }

    /**
     * The cursor to ask the API for: a well-formed one that is covered by a matching cHash, otherwise null (first page).
     * TYPO3 does not guarantee this: with enforceValidation off a missing cHash passes, with pageNotFoundOnCHashError
     * off any wrong cHash passes (uncached), and an excluded parameter is not part of the hash at all.
     */
    protected function usableCursor(mixed $cursor): ?string
    {
        if (!is_string($cursor) || preg_match(self::VALIDATION_CURSOR, $cursor) !== 1) {
            return null;
        }

        return $this->cursorIsCoveredByCacheHash() ? $cursor : null;
    }

    /** True when the cHash of the request matches the arguments and the cursor is part of what it covers. */
    protected function cursorIsCoveredByCacheHash(): bool
    {
        $routing = $this->request->getAttribute('routing');
        if (!$routing instanceof PageArguments) {
            return false;
        }
        $given = $routing->getArguments()['cHash'] ?? '';
        if (!is_string($given) || $given === '') {
            return false;
        }

        $arguments = $routing->getDynamicArguments();
        $withoutCursor = $this->withoutCursor($arguments);
        if ($withoutCursor === $arguments) {
            return false;
        }
        $calculator = $this->cacheHashCalculator();
        $hashOf = static fn (array $args): string => $calculator->generateForParameters(
            HttpUtility::buildQueryString($args + ['id' => $routing->getPageId()])
        );
        $calculated = $hashOf($arguments);
        // Equal hashes: the cursor is not covered (excluded parameter / whitelist), so the cHash proves nothing about it.
        if ($calculated === '' || $calculated === $hashOf($withoutCursor)) {
            return false;
        }
        if (hash_equals($calculated, $given)) {
            return true;
        }
        if (!empty($GLOBALS['TYPO3_CONF_VARS']['FE']['cacheHash']['fallbackToLegacyHash'])) {
            $relevant = $calculator->getRelevantParameters(HttpUtility::buildQueryString($arguments + ['id' => $routing->getPageId()]));

            return hash_equals($calculator->calculateLegacyCacheHash($relevant), $given);
        }

        return false;
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function withoutCursor(array $arguments): array
    {
        foreach ($arguments as $name => $value) {
            if (is_array($value) && array_key_exists('cursor', $value)) {
                unset($arguments[$name]['cursor']);
            }
        }

        return $arguments;
    }

    protected function cacheHashCalculator(): CacheHashCalculator
    {
        return GeneralUtility::makeInstance(CacheHashCalculator::class);
    }
}
