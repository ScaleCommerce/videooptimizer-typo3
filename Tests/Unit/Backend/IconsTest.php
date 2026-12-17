<?php

declare(strict_types=1);

namespace ScaleCommerce\VideoOptimizer\Tests\Unit\Backend;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The backend icons carry explicit colors: `currentColor` renders black in the page module and the
 * wizard and vanishes in the dark color scheme.
 */
final class IconsTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function icons(): iterable
    {
        foreach (glob(__DIR__ . '/../../../Resources/Public/Icons/*.svg') ?: [] as $file) {
            yield basename($file) => [$file];
        }
    }

    #[DataProvider('icons')]
    public function testIconUsesExplicitColors(string $file): void
    {
        $svg = (string) file_get_contents($file);
        self::assertStringNotContainsStringIgnoringCase('currentColor', $svg);
        self::assertStringContainsString('#8347EA', $svg);
    }

    public function testThereAreTenIcons(): void
    {
        self::assertCount(10, iterator_to_array(self::icons()));
    }

    /** TYPO3 shows Extension.svg in the Extensions module and the TER. */
    public function testExtensionIconIsTheModuleIcon(): void
    {
        $dir = __DIR__ . '/../../../Resources/Public/Icons/';
        self::assertFileEquals($dir . 'module.svg', $dir . 'Extension.svg');
    }

    public function testModuleIconIsTheVioletVoTile(): void
    {
        $svg = (string) file_get_contents(__DIR__ . '/../../../Resources/Public/Icons/module.svg');
        self::assertStringContainsString('fill="#8347EA"', $svg);
        self::assertStringContainsString('stroke="#fff"', $svg);
    }
}
