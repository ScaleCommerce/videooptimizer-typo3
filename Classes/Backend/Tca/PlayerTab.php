<?php

declare(strict_types=1);

namespace ScaleCommerce\VideoOptimizer\Backend\Tca;

/**
 * The "Player options" tab of the content elements: related options sit in palettes (one row each) and
 * options that do not apply to the chosen presentation or format are hidden by displayCond. One place,
 * so the five+three element types cannot drift apart.
 */
final class PlayerTab
{
    private const LLL = 'LLL:EXT:videooptimizer/Resources/Private/Language/locallang.xlf:';

    /**
     * @return array<string, array{label: string, showitem: string}>
     */
    public static function palettes(): array
    {
        return [
            'voMode' => ['label' => self::LLL . 'vo_palette.mode', 'showitem' => 'vo_player_mode, vo_presentation'],
            'voPlayback' => ['label' => self::LLL . 'vo_palette.playback', 'showitem' => 'vo_autoplay, vo_loop, vo_muted, vo_controls'],
            'voScroll' => ['label' => self::LLL . 'vo_palette.scroll', 'showitem' => 'vo_scroll_play, vo_mini_player'],
            'voStart' => ['label' => self::LLL . 'vo_palette.start', 'showitem' => 'vo_start_time, vo_subtitle_lang'],
            'voFormat' => ['label' => self::LLL . 'vo_palette.format', 'showitem' => 'vo_format, --linebreak--, vo_focus_x, vo_focus_y'],
            'voHeroText' => ['label' => self::LLL . 'vo_palette.heroText', 'showitem' => 'vo_hero_eyebrow, --linebreak--, vo_hero_subtitle'],
            'voHeroCta' => ['label' => self::LLL . 'vo_palette.heroCta', 'showitem' => 'vo_hero_cta_mode, vo_hero_cta_label, --linebreak--, vo_hero_cta_link'],
            'voHeroLook' => ['label' => self::LLL . 'vo_palette.heroLook', 'showitem' => 'vo_hero_overlay, vo_hero_height, vo_hero_align'],
            'voSelection' => ['label' => self::LLL . 'vo_palette.selection', 'showitem' => 'vo_item_count, vo_tag_filter'],
            'voCta' => ['label' => self::LLL . 'vo_palette.cta', 'showitem' => 'vo_cta_label, vo_cta_link'],
        ];
    }

    /**
     * showitem part of the tab.
     *
     * @param bool $presentation the element offers direct / facade / lightbox
     * @param bool $scroll offers "play while scrolling" and the mini player (shown for the direct presentation)
     * @param bool $format offers a format with focal point
     * @param bool $fit offers "fill the frame"
     */
    public static function showItem(bool $presentation, bool $scroll, bool $format, bool $fit = true): string
    {
        $items = [
            '--div--;' . self::LLL . 'vo_player.div',
            $presentation ? '--palette--;;voMode' : 'vo_player_mode',
            '--palette--;;voPlayback',
        ];
        if ($scroll) {
            $items[] = '--palette--;;voScroll';
        }
        $items[] = '--palette--;;voStart';
        if ($format) {
            $items[] = '--palette--;;voFormat';
        }
        if ($fit) {
            $items[] = 'vo_fit_cover';
        }

        return implode(",\n    ", $items);
    }
}
