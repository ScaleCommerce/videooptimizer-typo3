<?php

declare(strict_types=1);

namespace ScaleCommerce\VideoOptimizer\Tests\Unit\Support;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ScaleCommerce\VideoOptimizer\Api\VideoOptimizerClient;
use ScaleCommerce\VideoOptimizer\Support\E2eMode;

final class E2eModeTest extends TestCase
{
    #[Test]
    public function isOffWithoutTheVariableOrOutsideTestingAndDevelopment(): void
    {
        self::assertNull(E2eMode::resolve('', true));
        self::assertNull(E2eMode::resolve('http://127.0.0.1:9411/api/v1', false), 'production context');
        self::assertNull(E2eMode::apiBase(), 'no variable in the unit test environment');
        self::assertSame('https://api.videooptimizer.eu/api/v1', VideoOptimizerClient::baseUrl());
    }

    #[Test]
    public function takesAWellFormedApiBase(): void
    {
        self::assertSame('http://127.0.0.1:9411/api/v1', E2eMode::resolve('http://127.0.0.1:9411/api/v1/', true));
        self::assertSame('http://host.docker.internal:9411/api/v1', E2eMode::resolve(' http://host.docker.internal:9411/api/v1 ', true));
        self::assertSame('http://localhost:9411/api/v1', E2eMode::resolve('http://localhost:9411/api/v1', true));
    }

    #[Test]
    public function rejectsMalformedValues(): void
    {
        foreach (['http://evil.example/api/v1', 'http://127.0.0.1.evil.example/api/v1', 'ftp://x/api', 'http://user:pw@127.0.0.1/api', 'http://127.0.0.1/api?x=1', 'javascript:alert(1)', 'http://', 'not a url', 'http://127.0.0.1/a b'] as $bad) {
            self::assertNull(E2eMode::resolve($bad, true), $bad);
        }
    }
}
