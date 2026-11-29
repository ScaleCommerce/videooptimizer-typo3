<?php

declare(strict_types=1);

namespace ScaleCommerce\VideoOptimizer\Tests\Unit\Backend;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ScaleCommerce\VideoOptimizer\Api\ApiErrorException;
use ScaleCommerce\VideoOptimizer\Api\NetworkException;
use ScaleCommerce\VideoOptimizer\Backend\Module\VideoOptimizerModuleController;

final class ModuleHelpersTest extends TestCase
{
    #[Test]
    public function appendsATimeParameter(): void
    {
        self::assertSame('https://x.videooptimizer.eu/p.jpg?vo=5', VideoOptimizerModuleController::cacheBusted('https://x.videooptimizer.eu/p.jpg', 5));
        self::assertSame('https://x.videooptimizer.eu/p.jpg?a=1&vo=5', VideoOptimizerModuleController::cacheBusted('https://x.videooptimizer.eu/p.jpg?a=1', 5));
        self::assertSame('', VideoOptimizerModuleController::cacheBusted('', 5));
    }

    #[Test]
    public function onlyRejectedTokensAreTokenProblems(): void
    {
        self::assertTrue(VideoOptimizerModuleController::isTokenRejection(new ApiErrorException('x', 401)));
        self::assertFalse(VideoOptimizerModuleController::isTokenRejection(new ApiErrorException('x', 403)));
        self::assertFalse(VideoOptimizerModuleController::isTokenRejection(new ApiErrorException('x', 500)));
        self::assertFalse(VideoOptimizerModuleController::isTokenRejection(new NetworkException('x')));
    }
}
