<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'VideoOptimizer',
    'description' => 'Integrates ScaleCommerce VideoOptimizer into TYPO3: pick, upload and manage CDN-delivered videos in the backend and embed them with eight ready-to-use content elements.',
    'category' => 'fe',
    'state' => 'stable',
    'version' => '2.4.2',
    'author' => 'ScaleCommerce GmbH',
    'author_email' => 'support@scale.sc',
    'constraints' => [
        'depends' => [
            'typo3' => '14.3.0-14.99.99',
            'fluid_styled_content' => '14.3.0-14.99.99',
            'php' => '8.4.0-8.5.99',
        ],
    ],
];
