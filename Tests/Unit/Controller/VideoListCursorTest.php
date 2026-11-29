<?php

declare(strict_types=1);

namespace ScaleCommerce\VideoOptimizer\Tests\Unit\Controller;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use ScaleCommerce\VideoOptimizer\Api\VideoOptimizerClient;
use ScaleCommerce\VideoOptimizer\Controller\VideoListController;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Utility\HttpUtility;
use TYPO3\CMS\Extbase\Mvc\RequestInterface;
use TYPO3\CMS\Fluid\View\FluidViewAdapter;
use TYPO3\CMS\Frontend\Page\CacheHashCalculator;
use TYPO3\CMS\Frontend\Page\CacheHashConfiguration;

/**
 * TYPO3 lets a request without cHash through by default (FE.cacheHash.enforceValidation is off), and with
 * pageNotFoundOnCHashError off or the cursor excluded from the hash even a wrong or foreign cHash. The list action
 * must then never ask the API for the crafted cursor and never poison the page cache: it falls back to page 1.
 */
final class VideoListCursorTest extends TestCase
{
    private const NS = 'tx_videooptimizer_videolist';

    /** @var array<string, mixed> */
    private array $globalsBackup;

    protected function setUp(): void
    {
        $this->globalsBackup = $GLOBALS['TYPO3_CONF_VARS'] ?? [];
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] = 'unit-test-key';
        $GLOBALS['TYPO3_CONF_VARS']['FE']['cacheHash']['fallbackToLegacyHash'] = false;
    }

    protected function tearDown(): void
    {
        $GLOBALS['TYPO3_CONF_VARS'] = $this->globalsBackup;
    }

    /** @param array<string, mixed> $hashConfiguration */
    private function calculator(array $hashConfiguration = []): CacheHashCalculator
    {
        return new CacheHashCalculator(new CacheHashConfiguration($hashConfiguration), new HashService());
    }

    /** The cHash a link built with f:link.action would carry. */
    private function validHash(string $cursor, ?CacheHashCalculator $calculator = null): string
    {
        $args = [self::NS => ['action' => 'list', 'controller' => 'VideoList', 'cursor' => $cursor]];

        return ($calculator ?? $this->calculator())->generateForParameters(HttpUtility::buildQueryString($args + ['id' => 7]));
    }

    /** @param array<string, mixed> $dynamic */
    private function controller(array $dynamic, ?CacheHashCalculator $calculator = null): object
    {
        $routing = new PageArguments(7, '0', [], [], $dynamic);
        $request = $this->createStub(RequestInterface::class);
        $request->method('getAttribute')->willReturnCallback(
            static fn(string $name): mixed => $name === 'routing' ? $routing : null
        );
        $calculator ??= $this->calculator();
        $controller = new class ((new \ReflectionClass(VideoOptimizerClient::class))->newInstanceWithoutConstructor(), $calculator) extends VideoListController {
            /** @var list<?string> */
            public array $requested = [];

            public function __construct(VideoOptimizerClient $client, private readonly CacheHashCalculator $calc)
            {
                parent::__construct($client);
            }

            protected function cacheHashCalculator(): CacheHashCalculator
            {
                return $this->calc;
            }

            protected function loadPage(?string $cursor): array
            {
                $this->requested[] = $cursor;

                return ['items' => [], 'nextCursor' => null];
            }

            protected function withNativeCards(array $videos): array
            {
                return $videos;
            }

            protected function shapeVideos(array $videos): array
            {
                return $videos;
            }

            protected function addVideoListStructuredData(array $videos): void
            {
            }

            protected function registerPageCache(array $videoUuids, bool $isList, bool $failed = false, array $libraryIds = []): void
            {
            }

            protected function errorForTemplate(string $code, string $detail = ''): ?array
            {
                return null;
            }

            protected function missingTokenCode(): string
            {
                return '';
            }

            protected function htmlResponse(?string $html = null): ResponseInterface
            {
                return new \TYPO3\CMS\Core\Http\Response();
            }

            public function cursorFor(mixed $cursor): ?string
            {
                return $this->usableCursor($cursor);
            }
        };
        (new \ReflectionProperty($controller, 'request'))->setValue($controller, $request);

        return $controller;
    }

    /** @return array<string, mixed> */
    private function args(string $cursor, mixed $cHash): array
    {
        return [self::NS => ['action' => 'list', 'controller' => 'VideoList', 'cursor' => $cursor], 'cHash' => $cHash];
    }

    #[Test]
    public function cursorWithoutCacheHashIsIgnored(): void
    {
        self::assertNull($this->controller([self::NS => ['cursor' => 'QWJjZGVm']])->cursorFor('QWJjZGVm'));
    }

    #[Test]
    public function emptyAndArrayCacheHashAreIgnored(): void
    {
        self::assertNull($this->controller($this->args('QWJjZGVm', ''))->cursorFor('QWJjZGVm'));
        self::assertNull($this->controller($this->args('QWJjZGVm', ['x']))->cursorFor('QWJjZGVm'));
    }

    #[Test]
    public function wrongCacheHashIsRejectedByThePluginToo(): void
    {
        // pageNotFoundOnCHashError=false: the core lets this through uncached.
        self::assertNull($this->controller($this->args('QWJjZGVm', 'x'))->cursorFor('QWJjZGVm'));
    }

    #[Test]
    public function cacheHashOfAnotherLinkIsRejected(): void
    {
        self::assertNull($this->controller($this->args('QWJjZGVm', $this->validHash('b3RoZXI')))->cursorFor('QWJjZGVm'));
    }

    #[Test]
    public function validCacheHashIsAccepted(): void
    {
        self::assertSame('QWJjZGVm', $this->controller($this->args('QWJjZGVm', $this->validHash('QWJjZGVm')))->cursorFor('QWJjZGVm'));
    }

    #[Test]
    public function cursorOutsideTheHashIsIgnored(): void
    {
        // The cursor is an excluded parameter: a valid hash of another link would "cover" any cursor.
        $calculator = $this->calculator(['excludedParameters' => [self::NS . '[cursor]']]);
        $hash = $this->validHash('b3RoZXI', $calculator);

        self::assertNull($this->controller($this->args('QWJjZGVm', $hash), $calculator)->cursorFor('QWJjZGVm'));
    }

    /** @return iterable<string, array{mixed}> */
    public static function malformedCursors(): iterable
    {
        yield 'bad charset' => ['a b<script>'];
        yield 'too long' => [str_repeat('a', 201)];
        yield 'empty' => [''];
        yield 'null' => [null];
        yield 'array' => [['x']];
    }

    #[Test]
    #[DataProvider('malformedCursors')]
    public function malformedCursorIsIgnoredEvenWithValidCacheHash(mixed $cursor): void
    {
        self::assertNull($this->controller($this->args('QWJjZGVm', $this->validHash('QWJjZGVm')))->cursorFor($cursor));
    }

    #[Test]
    public function listActionAsksTheApiForPageOneWhenTheCursorIsNotUsable(): void
    {
        $controller = $this->controller($this->args('QWJjZGVm', 'x'));
        $this->attachView($controller);
        $controller->listAction('QWJjZGVm');

        self::assertSame([null], $controller->requested);
    }

    #[Test]
    public function listActionPassesAValidatedCursorOn(): void
    {
        $controller = $this->controller($this->args('QWJjZGVm', $this->validHash('QWJjZGVm')));
        $this->attachView($controller);
        $controller->listAction('QWJjZGVm');

        self::assertSame(['QWJjZGVm'], $controller->requested);
    }

    private function attachView(object $controller): void
    {
        (new \ReflectionProperty($controller, 'view'))->setValue($controller, $this->createStub(FluidViewAdapter::class));
    }
}
