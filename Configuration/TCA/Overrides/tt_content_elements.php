<?php

declare(strict_types=1);

use ScaleCommerce\VideoOptimizer\Backend\Tca\PlayerTab;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') || die();

// Media split, spotlight and chapters. Loaded after tt_content.php (alphabetical order of the Overrides
// files), which defines the shared vo_* player columns. Values are mirrored (and enforced, unknown ->
// default) in Classes/Player/ElementOptions.php.
$lll = 'LLL:EXT:videooptimizer/Resources/Private/Language/locallang.xlf:';

ExtensionManagementUtility::addTCAcolumns('tt_content', [
    'vo_eyebrow' => [
        'label' => $lll . 'vo_eyebrow.label',
        'config' => [
            'type' => 'input',
            'max' => 80,
            'default' => '',
        ],
    ],
    'vo_caption' => [
        'label' => $lll . 'vo_caption.label',
        'config' => [
            'type' => 'text',
            'rows' => 2,
            'max' => 300,
            'default' => '',
        ],
    ],
    'vo_split_side' => [
        'label' => $lll . 'vo_split_side.label',
        'config' => [
            'type' => 'select',
            'renderType' => 'selectSingle',
            'items' => [
                ['label' => $lll . 'vo_split_side.left', 'value' => 'left'],
                ['label' => $lll . 'vo_split_side.right', 'value' => 'right'],
            ],
            'default' => 'left',
        ],
    ],
    // Play while scrolling and the mini player only exist for the direct presentation (an unset value counts
    // as direct, see ElementOptions); the stored values stay when the presentation changes.
    'vo_scroll_play' => [
        'label' => $lll . 'vo_scroll_play.label',
        'description' => $lll . 'vo_scroll_play.description',
        'displayCond' => ['AND' => ['FIELD:vo_presentation:!=:facade', 'FIELD:vo_presentation:!=:lightbox']],
        'config' => [
            'type' => 'check',
            'renderType' => 'checkboxToggle',
            'default' => 0,
        ],
    ],
    'vo_mini_player' => [
        'label' => $lll . 'vo_mini_player.label',
        'description' => $lll . 'vo_mini_player.description',
        'displayCond' => ['AND' => ['FIELD:vo_presentation:!=:facade', 'FIELD:vo_presentation:!=:lightbox']],
        'config' => [
            'type' => 'check',
            'renderType' => 'checkboxToggle',
            'default' => 0,
        ],
    ],
    'vo_format' => [
        'label' => $lll . 'vo_format.label',
        'description' => $lll . 'vo_format.description',
        'onChange' => 'reload',
        'config' => [
            'type' => 'select',
            'renderType' => 'selectSingle',
            'items' => [
                ['label' => $lll . 'vo_format.original', 'value' => 'original'],
                ['label' => '16:9', 'value' => '16-9'],
                ['label' => '9:16', 'value' => '9-16'],
                ['label' => '1:1', 'value' => '1-1'],
                ['label' => '4:5', 'value' => '4-5'],
                ['label' => '21:9', 'value' => '21-9'],
            ],
            'default' => 'original',
        ],
    ],
    // The focal point only matters when the format crops the video.
    'vo_focus_x' => [
        'label' => $lll . 'vo_focus_x.label',
        'description' => $lll . 'vo_focus_x.description',
        'displayCond' => ['AND' => ['FIELD:vo_format:REQ:true', 'FIELD:vo_format:!=:original']],
        'config' => [
            'type' => 'number',
            'default' => 50,
            'range' => ['lower' => 0, 'upper' => 100],
        ],
    ],
    'vo_focus_y' => [
        'label' => $lll . 'vo_focus_y.label',
        'displayCond' => ['AND' => ['FIELD:vo_format:REQ:true', 'FIELD:vo_format:!=:original']],
        'config' => [
            'type' => 'number',
            'default' => 50,
            'range' => ['lower' => 0, 'upper' => 100],
        ],
    ],
    'vo_scene_count' => [
        'label' => $lll . 'vo_scene_count.label',
        'config' => [
            'type' => 'number',
            'default' => 5,
            'range' => ['lower' => 3, 'upper' => 10],
        ],
    ],
    'vo_scene_titles' => [
        'label' => $lll . 'vo_scene_titles.label',
        'description' => $lll . 'vo_scene_titles.description',
        'config' => [
            'type' => 'text',
            'rows' => 5,
            'default' => '',
        ],
    ],
    'vo_cta_label' => [
        'label' => $lll . 'vo_cta_label.label',
        'config' => [
            'type' => 'input',
            'max' => 50,
            'default' => '',
        ],
    ],
    'vo_cta_link' => [
        'label' => $lll . 'vo_cta_link.label',
        'config' => [
            'type' => 'link',
            'allowedTypes' => ['page', 'url', 'record'],
            'default' => '',
        ],
    ],
]);

$tail = ",
    --div--;core.form.tabs:appearance,
    --palette--;;frames,
    --div--;core.form.tabs:categories,
    categories";

$showItemSplit = "
    --palette--;;headers,
    vo_eyebrow,
    bodytext,
    --palette--;;voCta,
    vo_split_side,
    vo_library_id,
    vo_video_uuid,
    " . PlayerTab::showItem(true, true, true) . $tail;

$showItemSpotlight = "
    --palette--;;headers,
    vo_eyebrow,
    vo_caption,
    vo_library_id,
    vo_video_uuid,
    " . PlayerTab::showItem(true, true, true) . $tail;

$showItemChapters = "
    --palette--;;headers,
    vo_scene_count,
    vo_scene_titles,
    vo_library_id,
    vo_video_uuid,
    " . PlayerTab::showItem(false, true, false, false) . $tail;

$recordTypes = [
    ['value' => 'videooptimizer_videosplit', 'icon' => 'videooptimizer-videosplit', 'label' => 'vo_ct.videosplit', 'showItem' => $showItemSplit,
        // The text is edited with the rich text editor of the site.
        'additional' => ['columnsOverrides' => ['bodytext' => ['config' => ['enableRichtext' => true]]]]],
    ['value' => 'videooptimizer_videospotlight', 'icon' => 'videooptimizer-videospotlight', 'label' => 'vo_ct.videospotlight', 'showItem' => $showItemSpotlight, 'additional' => []],
    ['value' => 'videooptimizer_videochapters', 'icon' => 'videooptimizer-videochapters', 'label' => 'vo_ct.videochapters', 'showItem' => $showItemChapters, 'additional' => []],
];

foreach ($recordTypes as $type) {
    ExtensionManagementUtility::addRecordType(
        [
            'label' => $lll . $type['label'] . '.label',
            'description' => $lll . $type['label'] . '.description',
            'value' => $type['value'],
            'icon' => $type['icon'],
            'group' => 'video',
        ],
        $type['showItem'],
        $type['additional']
    );
}
