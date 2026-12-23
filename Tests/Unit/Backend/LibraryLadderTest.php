<?php

declare(strict_types=1);

namespace ScaleCommerce\VideoOptimizer\Tests\Unit\Backend;

use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ScaleCommerce\VideoOptimizer\Api\VideoOptimizerException;
use ScaleCommerce\VideoOptimizer\Backend\Input\LibraryLadder;
use ScaleCommerce\VideoOptimizer\Tests\Unit\Support\BuildsClient;

final class LibraryLadderTest extends TestCase
{
    use BuildsClient;

    private const ID = '11111111-1111-4111-8111-111111111111';

    private function library(string $codec, ?string $resolutions): Response
    {
        return self::json(['data' => ['id' => self::ID, 'codec' => $codec, 'resolutions' => $resolutions]]);
    }

    private function catalog(): Response
    {
        return self::json([
            'codecs' => [['key' => 'h264'], ['key' => 'h265'], ['key' => 'av1']],
            'resolutions' => [['key' => '360p'], ['key' => '720p'], ['key' => '1080p']],
        ]);
    }

    /**
     * @param list<Response> $responses
     * @param list<string>|null $loadedCodecs
     * @param list<string> $codecs
     * @param list<string>|null $loadedResolutions
     * @param list<string> $resolutions
     */
    private function prepare(array $responses, ?array $loadedCodecs, array $codecs, ?array $loadedResolutions, array $resolutions): LibraryLadder
    {
        return LibraryLadder::prepare(
            $this->client($responses),
            self::ID,
            ['codecs' => $loadedCodecs, 'resolutions' => $loadedResolutions],
            ['codecs' => $codecs, 'resolutions' => $resolutions],
        );
    }

    #[Test]
    public function unchangedListsAreNotSentAndNothingIsRead(): void
    {
        $ladder = $this->prepare([], ['h264', 'h265'], ['h265', 'h264'], ['720p'], ['720p']);

        self::assertSame([], $ladder->payload);
        self::assertSame([], $ladder->removed);
        self::assertSame([], $this->history);
    }

    #[Test]
    public function eachFieldIsSentOnItsOwn(): void
    {
        $ladder = $this->prepare([$this->library('h264', '360p,720p'), $this->catalog()], ['h264'], ['h264'], ['360p', '720p'], ['360p', '720p', '1080p']);

        self::assertSame(['resolutions' => '360p,720p,1080p'], $ladder->payload);
        self::assertSame([], $ladder->removed);

        $ladder = $this->prepare([$this->library('h264', '360p'), $this->catalog()], ['h264'], ['h264', 'h265'], ['360p'], ['360p']);

        self::assertSame(['codec' => 'h264,h265'], $ladder->payload);
    }

    #[Test]
    public function aFormWithoutLoadedStateNeverSendsTheList(): void
    {
        self::assertSame([], $this->prepare([], null, ['h265'], null, ['360p'])->payload);
    }

    #[Test]
    public function withoutStoredResolutionsAllOfThemAreInUse(): void
    {
        $catalog = ['360p', '720p', '1080p'];
        self::assertSame($catalog, LibraryLadder::stored(['resolutions' => null], 'resolutions', $catalog));
        self::assertSame($catalog, LibraryLadder::stored(['resolutions' => ''], 'resolutions', $catalog));
        self::assertSame(['h264'], LibraryLadder::stored(['codec' => ''], 'codecs', ['h264', 'h265']));

        $ladder = $this->prepare([$this->library('h264', null), $this->catalog()], ['h264'], ['h264'], $catalog, ['360p', '720p']);

        self::assertSame(['resolutions' => '360p,720p'], $ladder->payload);
        self::assertSame(['resolutions' => ['1080p']], $ladder->removed);
    }

    #[Test]
    public function optionsAddedMeanwhileAreKeptAndOwnChangesWin(): void
    {
        // Loaded with 360p+720p; somebody added 1080p since. The editor removes 720p.
        $ladder = $this->prepare([$this->library('h264,h265', '360p,720p,1080p'), $this->catalog()], ['h264'], ['h264', 'av1'], ['360p', '720p'], ['360p']);

        self::assertSame(['codec' => 'h264,h265,av1', 'resolutions' => '360p,1080p'], $ladder->payload);
        self::assertSame(['resolutions' => ['720p']], $ladder->removed);
    }

    #[Test]
    public function optionsRemovedMeanwhileAreNotBroughtBack(): void
    {
        $ladder = $this->prepare([$this->library('h264', '360p'), $this->catalog()], ['h264'], ['h264'], ['360p', '720p'], ['360p', '720p', '1080p']);

        self::assertSame(['resolutions' => '360p,1080p'], $ladder->payload);
        self::assertSame([], $ladder->removed);
    }

    #[Test]
    public function storedOptionsUnknownToTheCatalogAreKept(): void
    {
        $ladder = $this->prepare([$this->library('h264,vp9', '360p,540p'), $this->catalog()], ['h264', 'vp9'], ['h264', 'vp9'], ['360p', '540p'], ['360p', '540p', '720p']);

        self::assertSame(['resolutions' => '360p,720p,540p'], $ladder->payload);
    }

    #[Test]
    public function anEmptyResultIsNeverSent(): void
    {
        $ladder = $this->prepare([$this->library('h264', '360p'), $this->catalog()], ['h264'], [], ['360p'], []);

        self::assertSame(['codecs', 'resolutions'], $ladder->empty);
        self::assertSame([], $ladder->payload);
    }

    #[Test]
    public function theConfirmationNamesExactlyTheRemovedOptions(): void
    {
        $first = $this->prepare([$this->library('h264,h265', '360p,720p'), $this->catalog()], ['h264', 'h265'], ['h264'], ['360p', '720p'], ['360p']);
        $later = $this->prepare([$this->library('h264,h265', '360p,720p,1080p'), $this->catalog()], ['h264', 'h265'], ['h264'], ['360p', '720p', '1080p'], ['360p']);

        self::assertSame('codecs:h265;resolutions:720p', $first->signature());
        self::assertNotSame($first->signature(), $later->signature());
    }

    #[Test]
    public function aLibraryThatIsGoneIsReported(): void
    {
        $ladder = $this->prepare([self::json(['error' => ['code' => 'not_found']], 404)], ['h264'], ['h265'], ['360p'], ['360p']);

        self::assertTrue($ladder->gone);
        self::assertSame([], $ladder->payload);
    }

    #[Test]
    public function anUnreadableLibraryThrowsInsteadOfUsingACachedCopy(): void
    {
        $client = $this->client([
            $this->library('h264', '360p'),
            self::json(['error' => ['message' => 'no']], 403),
        ]);
        $client->getLibrary(self::ID);

        $this->expectException(VideoOptimizerException::class);
        LibraryLadder::prepare($client, self::ID, ['codecs' => ['h264'], 'resolutions' => ['360p']], ['codecs' => ['h264'], 'resolutions' => ['720p']]);
    }

    #[Test]
    public function withoutCatalogAllResolutionsCannotBeNarrowed(): void
    {
        $this->expectException(VideoOptimizerException::class);
        $this->prepare([$this->library('h264', null), self::json(['error' => ['message' => 'no']], 403)], ['h264'], ['h264'], ['360p', '720p'], ['360p']);
    }

    /** @param list<string> $locked catalog keys the plan does not include */
    private function plan(array $locked, string ...$resolutions): Response
    {
        return self::json([
            'codecs' => [['key' => 'h264', 'label' => 'H.264'], ['key' => 'h265', 'label' => 'H.265/HEVC']],
            'resolutions' => array_map(
                static fn(string $key): array => ['key' => $key, 'available' => !in_array($key, $locked, true)],
                $resolutions,
            ),
        ]);
    }

    #[Test]
    public function theCatalogIsReadPastTheCache(): void
    {
        // 1080p appeared after the catalog had been cached: it is in use and must not be deleted unnamed.
        $client = $this->client([$this->plan([], '360p', '720p'), $this->library('h264', null), $this->plan([], '360p', '720p', '1080p')]);
        $client->listEncodings();

        $ladder = LibraryLadder::prepare($client, self::ID, ['codecs' => ['h264'], 'resolutions' => ['360p', '720p']], ['codecs' => ['h264'], 'resolutions' => ['360p']]);

        self::assertSame(['resolutions' => '360p,1080p'], $ladder->payload);
        self::assertSame(['resolutions' => ['720p']], $ladder->removed);
    }

    #[Test]
    public function anUnreadableCatalogNeverFallsBackToTheCachedOne(): void
    {
        $client = $this->client([$this->plan([], '360p', '720p'), $this->library('h264', null), self::json(['error' => ['message' => 'no']], 403)]);
        $client->listEncodings();

        $this->expectException(VideoOptimizerException::class);
        LibraryLadder::prepare($client, self::ID, ['codecs' => ['h264'], 'resolutions' => ['360p', '720p']], ['codecs' => ['h264'], 'resolutions' => ['360p']]);
    }

    #[Test]
    public function narrowingAllResolutionsWithALockedOneStillTickedSendsNothing(): void
    {
        $ladder = $this->prepare(
            [$this->library('h264', null), $this->plan(['2160p'], '360p', '720p', '2160p')],
            ['h264'], ['h264', 'h265'], ['360p', '720p', '2160p'], ['360p', '2160p'],
        );

        self::assertSame(['2160p'], $ladder->locked);
        self::assertSame([], $ladder->payload);
    }

    #[Test]
    public function theAllowlistOfTheLibraryDecidesWhatIsLocked(): void
    {
        $library = self::json(['data' => ['id' => self::ID, 'codec' => 'h264', 'resolutions' => null, 'available_resolutions' => ['360p', '2160p']]]);
        $ladder = $this->prepare([$library, $this->plan(['2160p'], '360p', '720p', '2160p')], ['h264'], ['h264'], ['360p', '720p', '2160p'], ['360p', '2160p']);

        self::assertSame([], $ladder->locked);
        self::assertSame(['resolutions' => '360p,2160p'], $ladder->payload);
    }

    #[Test]
    public function aStoredResolutionIsAcceptedEvenWhenThePlanDoesNotIncludeIt(): void
    {
        $ladder = $this->prepare([$this->library('h264', '360p,2160p'), $this->plan(['2160p'], '360p', '720p', '2160p')], ['h264'], ['h264'], ['360p', '2160p'], ['360p', '720p', '2160p']);

        self::assertSame([], $ladder->locked);
        self::assertSame(['resolutions' => '360p,720p,2160p'], $ladder->payload);
        self::assertFalse($ladder->fromAll);
    }

    #[Test]
    public function narrowingAllResolutionsIsMarkedForTheConfirmation(): void
    {
        $ladder = $this->prepare([$this->library('h264', null), $this->plan([], '360p', '720p')], ['h264'], ['h264'], ['360p', '720p'], ['360p']);

        self::assertTrue($ladder->fromAll);
    }

    #[Test]
    public function optionsAreNamedByTheirCatalogLabel(): void
    {
        $ladder = $this->prepare([$this->library('h264,h265,vp9', '360p'), $this->plan([], '360p')], ['h264', 'h265', 'vp9'], ['h264'], ['360p'], ['360p']);

        self::assertSame('H.265/HEVC, vp9', $ladder->names('codecs', $ladder->removed['codecs']));
    }
}
