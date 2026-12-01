<?php

declare(strict_types=1);

namespace ScaleCommerce\VideoOptimizer\Tests\Unit\Controller;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ScaleCommerce\VideoOptimizer\Api\VideoOptimizerClient;
use ScaleCommerce\VideoOptimizer\Controller\AbstractVideoController;
use ScaleCommerce\VideoOptimizer\Controller\VideoHeroController;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Settings\Settings;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteSettings;
use TYPO3\CMS\Extbase\Mvc\RequestInterface;

/**
 * Site setting videooptimizer.playbackToggle: the pause/play button (WCAG 2.2.2) of the hero background
 * video and of autoplaying native players is rendered by default and left out when the setting is off.
 */
final class PlaybackToggleTest extends TestCase
{
    private const SETTING = 'videooptimizer.playbackToggle';

    private const EMBED = [
        'sources' => [
            ['src' => 'https://l.cdn.videooptimizer.eu/h/master.m3u8', 'type' => 'application/vnd.apple.mpegurl', 'label' => 'auto'],
            ['src' => 'https://l.cdn.videooptimizer.eu/h/720p.mp4', 'type' => 'video/mp4', 'label' => '720p'],
        ],
        'poster' => 'https://poster.videooptimizer.eu/l/h/thumbnail.jpg',
    ];

    private const VIDEO = [
        'uuid' => 'abcdef12-0000-0000-0000-000000000000',
        'title_label' => 'Clip',
        'processing' => false,
        'resolution' => '1920x1080',
        'poster_src' => 'https://poster.videooptimizer.eu/t.jpg',
        'embed_url' => 'https://player.videooptimizer.eu/embed/abc',
        'lightbox_url' => 'https://player.videooptimizer.eu/embed/abc?autoplay=1',
    ];

    /** Autoplaying native single video, shown directly. */
    private const NATIVE_AUTOPLAY = ['vo_player_mode' => 'native', 'vo_autoplay' => 1, 'vo_muted' => 1];

    /**
     * Site of the request: null = no site at all, [] = a site without the setting (only the set default
     * would apply), otherwise the site's settings.
     *
     * @param array<string, mixed>|null $settings
     */
    private function site(?array $settings): ?Site
    {
        if ($settings === null) {
            return null;
        }

        return new Site('main', 1, ['base' => '/'], SiteSettings::create(new Settings($settings)));
    }

    /**
     * @param array<string, mixed> $record tt_content row of the element
     * @param array<string, mixed>|null $settings site settings, see site()
     */
    private function controller(array $record, ?array $settings): object
    {
        $site = $this->site($settings);
        $request = $this->createStub(RequestInterface::class);
        $request->method('getAttribute')->willReturnCallback(static fn(string $name): mixed => $name === 'site' ? $site : null);

        $controller = new class ((new \ReflectionClass(VideoOptimizerClient::class))->newInstanceWithoutConstructor(), $record, self::EMBED) extends AbstractVideoController {
            /**
             * @param array<string, mixed> $record
             * @param array<string, mixed> $embed
             */
            public function __construct(VideoOptimizerClient $client, private array $record, private array $embed)
            {
                parent::__construct($client);
            }

            protected function embedConfig(string $uuid): ?array
            {
                return $this->embed;
            }

            protected function unavailableLabel(): string
            {
                return 'Unavailable';
            }

            protected function currentRecord(): array
            {
                return $this->record;
            }

            public function call(string $method, mixed ...$arguments): mixed
            {
                return $this->$method(...$arguments);
            }
        };
        (new \ReflectionProperty($controller, 'request'))->setValue($controller, $request);

        return $controller;
    }

    /**
     * @param array<string, mixed>|null $settings
     */
    private function hero(?array $settings): object
    {
        $site = $this->site($settings);
        $request = $this->createStub(RequestInterface::class);
        $request->method('getAttribute')->willReturnCallback(static fn(string $name): mixed => $name === 'site' ? $site : null);

        $controller = new class ((new \ReflectionClass(VideoOptimizerClient::class))->newInstanceWithoutConstructor()) extends VideoHeroController {
            public function toggle(bool $autoplay, bool $native): bool
            {
                return $this->heroPlaybackToggle($autoplay, $native);
            }
        };
        (new \ReflectionProperty($controller, 'request'))->setValue($controller, $request);

        return $controller;
    }

    /**
     * @return array<string, array{array<string, mixed>|null, bool}>
     */
    public static function settings(): array
    {
        return [
            'setting on' => [[self::SETTING => true], true],
            'setting off' => [[self::SETTING => false], false],
            'site without the setting' => [[], true],
            'no site' => [null, true],
        ];
    }

    /**
     * @param array<string, mixed>|null $settings
     */
    #[Test]
    #[DataProvider('settings')]
    public function anAutoplayingNativePlayerGetsTheButtonUnlessTheSettingIsOff(?array $settings, bool $expected): void
    {
        $surface = $this->controller(self::NATIVE_AUTOPLAY, $settings)->call('buildSurface', self::VIDEO);

        self::assertTrue($surface['native']['options']['autoplay']);
        self::assertSame($expected, $surface['playbackToggle']);
    }

    /**
     * @param array<string, mixed>|null $settings
     */
    #[Test]
    #[DataProvider('settings')]
    public function theHeroGetsTheButtonUnlessTheSettingIsOff(?array $settings, bool $expected): void
    {
        $hero = $this->hero($settings);

        self::assertSame($expected, $hero->toggle(true, false), 'hosted autoplaying hero');
        self::assertSame($expected, $hero->toggle(false, true), 'native hero');
        self::assertSame($expected, $hero->toggle(true, true), 'native autoplaying hero');
    }

    #[Test]
    public function videosThatDoNotPlayByThemselvesNeverGetTheButton(): void
    {
        $on = [self::SETTING => true];

        self::assertFalse($this->controller(['vo_player_mode' => 'native'], $on)->call('buildSurface', self::VIDEO)['playbackToggle']);
        self::assertFalse($this->controller(['vo_autoplay' => 1, 'vo_muted' => 1], $on)->call('buildSurface', self::VIDEO)['playbackToggle'], 'hosted player');
        self::assertFalse($this->hero($on)->toggle(false, false), 'hosted hero without autoplay');
    }

    #[Test]
    public function theSettingDoesNotTouchStructuredData(): void
    {
        $controller = $this->controller(self::NATIVE_AUTOPLAY, [self::SETTING => false]);

        self::assertFalse($controller->call('playbackToggleEnabled'));
        self::assertTrue($controller->call('structuredDataEnabled'));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function templates(): array
    {
        return [
            'hero' => ['Resources/Private/Templates/VideoHero/Hero.html', '{playbackToggle}'],
            'native player' => ['Resources/Private/Partials/NativeVideo.html', '{surface.playbackToggle}'],
        ];
    }

    #[Test]
    #[DataProvider('templates')]
    public function theButtonMarkupIsOnlyRenderedBehindTheFlag(string $file, string $condition): void
    {
        $html = (string)file_get_contents(dirname(__DIR__, 3) . '/' . $file);

        self::assertSame(1, substr_count($html, 'data-vo-toggle'), 'one button');
        $before = substr($html, 0, (int)strpos($html, 'data-vo-toggle'));
        $open = (int)strrpos($before, '<f:if condition="');
        self::assertGreaterThan(0, $open, 'the button sits inside an f:if');
        self::assertStringNotContainsString('</f:if>', substr($before, $open), 'directly inside it');
        self::assertStringStartsWith('<f:if condition="' . $condition . '">', substr($before, $open));
    }

    #[Test]
    public function theSettingIsDefinedOnByDefaultAndLabelledInBothLanguages(): void
    {
        $root = dirname(__DIR__, 3) . '/Configuration/Sets/VideoOptimizer/';
        $definitions = Yaml::parseFile($root . 'settings.definitions.yaml');

        self::assertSame(['type' => 'bool', 'default' => true, 'category' => 'videooptimizer'], $definitions['settings'][self::SETTING]);
        foreach (['labels.xlf', 'de.labels.xlf'] as $file) {
            $xml = (string)file_get_contents($root . $file);
            self::assertStringContainsString('id="settings.' . self::SETTING . '"', $xml, $file);
            self::assertStringContainsString('id="settings.description.' . self::SETTING . '"', $xml, $file);
            self::assertStringContainsString('WCAG 2.2.2', $xml, $file);
        }
    }
}
