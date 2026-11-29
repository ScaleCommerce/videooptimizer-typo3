<?php

declare(strict_types=1);

use ScaleCommerce\VideoOptimizer\Backend\Data\VideoSubtitleLanguageItemsProcessor;
use ScaleCommerce\VideoOptimizer\Backend\Tca\PlayerTab;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') || die();

ExtensionManagementUtility::addTCAcolumns('tt_content', [
    'vo_video_uuid' => [
        'label' => 'LLL:EXT:videooptimizer/Resources/Private/Language/locallang.xlf:vo_video_uuid.label',
        'description' => 'LLL:EXT:videooptimizer/Resources/Private/Language/locallang.xlf:vo_video_uuid.description',
        // Visual picker (thumbnail grid in a modal) instead of a select. A plain `input` is used on
        // purpose: DataHandler validates `select` values against the items list (which depends on the
        // library and may be unavailable when the API is down), whereas `input` just stores the UUID.
        'config' => [
            'type' => 'input',
            'renderType' => 'videooptimizerVideoBrowser',
            'max' => 36,
            'eval' => 'trim',
            'default' => '',
        ],
    ],
    'vo_library_id' => [
        'label' => 'LLL:EXT:videooptimizer/Resources/Private/Language/locallang.xlf:vo_library_id.label',
        'description' => 'LLL:EXT:videooptimizer/Resources/Private/Language/locallang.xlf:vo_library_id.description',
        // Visual library picker (tile grid). A plain `input` on purpose (see vo_video_uuid): no
        // select-items validation, robust when the API is down. The stored value is the library UUID
        // or '' (all libraries). No reload needed: the video browser filters client-side.
        'config' => [
            'type' => 'input',
            'renderType' => 'videooptimizerLibraryPicker',
            'max' => 64,
            'eval' => 'trim',
            'default' => '',
        ],
    ],
    'vo_autoplay' => [
        'label' => 'LLL:EXT:videooptimizer/Resources/Private/Language/locallang.xlf:vo_player.autoplay',
        'config' => [
            'type' => 'check',
            'renderType' => 'checkboxToggle',
            'default' => 0,
        ],
    ],
    'vo_loop' => [
        'label' => 'LLL:EXT:videooptimizer/Resources/Private/Language/locallang.xlf:vo_player.loop',
        'config' => [
            'type' => 'check',
            'renderType' => 'checkboxToggle',
            'default' => 0,
        ],
    ],
    'vo_muted' => [
        'label' => 'LLL:EXT:videooptimizer/Resources/Private/Language/locallang.xlf:vo_player.muted',
        'config' => [
            'type' => 'check',
            'renderType' => 'checkboxToggle',
            'default' => 0,
        ],
    ],
    'vo_controls' => [
        'label' => 'LLL:EXT:videooptimizer/Resources/Private/Language/locallang.xlf:vo_player.controls',
        'config' => [
            'type' => 'check',
            'renderType' => 'checkboxToggle',
            'default' => 1,
        ],
    ],
    'vo_start_time' => [
        'label' => 'LLL:EXT:videooptimizer/Resources/Private/Language/locallang.xlf:vo_player.start_time',
        'config' => [
            'type' => 'number',
            'default' => 0,
            'range' => ['lower' => 0, 'upper' => 86400],
        ],
    ],
    'vo_fit_cover' => [
        'label' => 'LLL:EXT:videooptimizer/Resources/Private/Language/locallang.xlf:vo_player.fit_cover',
        'config' => [
            'type' => 'check',
            'renderType' => 'checkboxToggle',
            'default' => 0,
        ],
    ],
    // Values are mirrored (unknown -> default) in AbstractVideoController::playerMode()/presentation().
    'vo_player_mode' => [
        'label' => 'LLL:EXT:videooptimizer/Resources/Private/Language/locallang.xlf:vo_player_mode.label',
        'description' => 'LLL:EXT:videooptimizer/Resources/Private/Language/locallang.xlf:vo_player_mode.description',
        'config' => [
            'type' => 'select',
            'renderType' => 'selectSingle',
            'items' => [
                ['label' => 'LLL:EXT:videooptimizer/Resources/Private/Language/locallang.xlf:vo_player_mode.hosted', 'value' => 'hosted'],
                ['label' => 'LLL:EXT:videooptimizer/Resources/Private/Language/locallang.xlf:vo_player_mode.native', 'value' => 'native'],
            ],
            'default' => 'hosted',
        ],
    ],
    'vo_presentation' => [
        'label' => 'LLL:EXT:videooptimizer/Resources/Private/Language/locallang.xlf:vo_presentation.label',
        'onChange' => 'reload',
        'description' => 'LLL:EXT:videooptimizer/Resources/Private/Language/locallang.xlf:vo_presentation.description',
        'config' => [
            'type' => 'select',
            'renderType' => 'selectSingle',
            'items' => [
                ['label' => 'LLL:EXT:videooptimizer/Resources/Private/Language/locallang.xlf:vo_presentation.direct', 'value' => 'direct'],
                ['label' => 'LLL:EXT:videooptimizer/Resources/Private/Language/locallang.xlf:vo_presentation.facade', 'value' => 'facade'],
                ['label' => 'LLL:EXT:videooptimizer/Resources/Private/Language/locallang.xlf:vo_presentation.lightbox', 'value' => 'lightbox'],
            ],
            'default' => 'direct',
        ],
    ],
    // Grid and list: how many videos and which tags (0 / empty = the element's default: all, 12 or 24).
    'vo_item_count' => [
        'label' => 'LLL:EXT:videooptimizer/Resources/Private/Language/locallang.xlf:vo_item_count.label',
        'description' => 'LLL:EXT:videooptimizer/Resources/Private/Language/locallang.xlf:vo_item_count.description',
        'config' => [
            'type' => 'number',
            'default' => 0,
            'range' => ['lower' => 0, 'upper' => 48],
        ],
    ],
    'vo_tag_filter' => [
        'label' => 'LLL:EXT:videooptimizer/Resources/Private/Language/locallang.xlf:vo_tag_filter.label',
        'description' => 'LLL:EXT:videooptimizer/Resources/Private/Language/locallang.xlf:vo_tag_filter.description',
        'config' => [
            'type' => 'input',
            'max' => 200,
            'eval' => 'trim',
            'default' => '',
            'placeholder' => 'promo, webinar',
        ],
    ],
    'vo_subtitle_lang' => [
        'label' => 'LLL:EXT:videooptimizer/Resources/Private/Language/locallang.xlf:vo_player.subtitle_lang',
        'config' => [
            'type' => 'select',
            'renderType' => 'selectSingle',
            'items' => [
                [
                    'label' => 'LLL:EXT:videooptimizer/Resources/Private/Language/locallang.xlf:vo_player.subtitle_lang.default',
                    'value' => '',
                ],
            ],
            'size' => 1,
            'maxitems' => 1,
            'default' => '',
            'itemsProcessors' => [
                ['class' => VideoSubtitleLanguageItemsProcessor::class],
            ],
        ],
    ],
]);

// Palettes of the player tab (see PlayerTab); the General, Language, Access and Notes tabs are appended
// automatically by TYPO3 (TcaPreparation). The DB columns of all vo_* fields are derived from this TCA.
$GLOBALS['TCA']['tt_content']['palettes'] = array_merge($GLOBALS['TCA']['tt_content']['palettes'] ?? [], PlayerTab::palettes());

$tail = ",
    --div--;core.form.tabs:appearance,
    --palette--;;frames,
    --div--;core.form.tabs:categories,
    categories";
$lll = 'LLL:EXT:videooptimizer/Resources/Private/Language/locallang.xlf:';

// Hero/single/detail: pick a library, then one of its videos. Grid/list: show a whole library (or all).
$showItemHero = "
    --palette--;;headers,
    vo_library_id,
    vo_video_uuid,
    " . PlayerTab::showItem(false, false, false) . ",
    --div--;{$lll}vo_hero.div,
    --palette--;;voHeroText,
    --palette--;;voHeroCta,
    --palette--;;voHeroLook" . $tail;

$showItemSingle = "
    --palette--;;headers,
    vo_library_id,
    vo_video_uuid,
    " . PlayerTab::showItem(true, true, true) . $tail;

$showItemDetail = "
    --palette--;;headers,
    vo_library_id,
    vo_video_uuid,
    " . PlayerTab::showItem(true, false, false) . $tail;

$showItemLibrary = "
    --palette--;;headers,
    vo_library_id,
    --palette--;;voSelection,
    " . PlayerTab::showItem(false, false, false) . $tail;

$recordTypes = [
    ['value' => 'videooptimizer_videohero', 'icon' => 'videooptimizer-videohero', 'label' => 'vo_ct.videohero', 'showItem' => $showItemHero],
    ['value' => 'videooptimizer_videosingle', 'icon' => 'videooptimizer-videosingle', 'label' => 'vo_ct.videosingle', 'showItem' => $showItemSingle],
    ['value' => 'videooptimizer_videogrid', 'icon' => 'videooptimizer-videogrid', 'label' => 'vo_ct.videogrid', 'showItem' => $showItemLibrary],
    ['value' => 'videooptimizer_videolist', 'icon' => 'videooptimizer-videolist', 'label' => 'vo_ct.videolist', 'showItem' => $showItemLibrary],
    ['value' => 'videooptimizer_videodetail', 'icon' => 'videooptimizer-videodetail', 'label' => 'vo_ct.videodetail', 'showItem' => $showItemDetail],
];

// Label of the "Video" group in the new-content-element wizard (without it TYPO3 shows the raw key "video").
ExtensionManagementUtility::addTcaSelectItemGroup(
    'tt_content',
    'CType',
    'video',
    'LLL:EXT:videooptimizer/Resources/Private/Language/locallang.xlf:vo_group.video',
    'bottom'
);

foreach ($recordTypes as $type) {
    ExtensionManagementUtility::addRecordType(
        [
            'label' => 'LLL:EXT:videooptimizer/Resources/Private/Language/locallang.xlf:' . $type['label'] . '.label',
            'description' => 'LLL:EXT:videooptimizer/Resources/Private/Language/locallang.xlf:' . $type['label'] . '.description',
            'value' => $type['value'],
            'icon' => $type['icon'],
            'group' => 'video',
        ],
        $type['showItem']
    );
}
