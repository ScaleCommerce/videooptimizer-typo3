<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'VideoOptimizer',
    'description' => 'Fast, cookie-free video for TYPO3: upload, manage and embed CDN-delivered videos with VideoOptimizer, hosted in the EU. Eight content elements.',
    'category' => 'fe',
    'state' => 'stable',
    'version' => '2.4.4',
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
