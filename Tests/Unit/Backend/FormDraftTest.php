<?php

declare(strict_types=1);

namespace ScaleCommerce\VideoOptimizer\Tests\Unit\Backend;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ScaleCommerce\VideoOptimizer\Backend\Input\FormDraft;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;

final class FormDraftTest extends TestCase
{
    /** A user whose session data is kept in the returned object. */
    private function user(): BackendUserAuthentication
    {
        $store = new \ArrayObject();
        $user = $this->createStub(BackendUserAuthentication::class);
        $user->method('getSessionData')->willReturnCallback(static fn(string $key): mixed => $store[$key] ?? null);
        $user->method('setAndSaveSessionData')->willReturnCallback(static function (string $key, mixed $data) use ($store): void {
            $store[$key] = $data;
        });

        return $user;
    }

    #[Test]
    public function aDraftIsHandedOutOnceForItsFormInstance(): void
    {
        $user = $this->user();
        FormDraft::remember($user, 'ingest', 'lib-1', ['sourceUrl' => 'http://x', 'title' => 'Hello', 'tags' => 'a, b', 'metadata' => "k: v\nbroken"]);

        self::assertSame([], FormDraft::take($user, 'ingest', 'lib-2'), 'another instance sees nothing');
        self::assertSame([], FormDraft::take($user, 'upload', 'lib-1'), 'another form sees nothing');
        self::assertSame(
            ['sourceUrl' => 'http://x', 'title' => 'Hello', 'tags' => 'a, b', 'metadata' => "k: v\nbroken"],
            FormDraft::take($user, 'ingest', 'lib-1')
        );
        self::assertSame([], FormDraft::take($user, 'ingest', 'lib-1'), 'a draft is shown once');
    }

    #[Test]
    public function onlyKnownPlainFieldsAreKept(): void
    {
        $user = $this->user();
        FormDraft::remember($user, 'create', '', [
            'formToken' => 'secret-token',
            'name' => 'Lib',
            'resolutions' => ['720p', 5, '1080p'],
            'file' => ['name' => 'x'],
            'unknown' => 'x',
        ]);

        self::assertSame(['name' => 'Lib', 'resolutions' => ['720p', '1080p']], FormDraft::take($user, 'create', ''));
    }

    #[Test]
    public function longValuesAreCutAndUnknownFormsIgnored(): void
    {
        $user = $this->user();
        FormDraft::remember($user, 'ingest', 'x', ['title' => str_repeat('ä', 30000)]);
        self::assertSame(20000, mb_strlen(FormDraft::take($user, 'ingest', 'x')['title']));

        FormDraft::remember($user, 'nope', 'x', ['title' => 'a']);
        self::assertSame([], FormDraft::take($user, 'nope', 'x'));
    }

    #[Test]
    public function withoutBackendUserNothingHappens(): void
    {
        FormDraft::remember(null, 'ingest', 'x', ['title' => 'a']);
        self::assertSame([], FormDraft::take(null, 'ingest', 'x'));
    }
}
