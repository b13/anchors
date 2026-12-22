<?php
$EM_CONF[$_EXTKEY] = [
    'title' => 'Anchors',
    'description' => 'Readable jump anchors for TYPO3 content elements: #pricing instead of #c123, with link browser support, per-language values, and duplicate warnings.',
    'category' => 'be',
    'author' => 'b13 GmbH',
    'author_email' => 'typo3@b13.com',
    'author_company' => 'b13 GmbH',
    'state' => 'stable',
    'version' => '1.0.0',
    'constraints' => [
        'depends' => [
            'php' => '8.2.0-8.5.99',
            'typo3' => '13.4.0-14.99.99',
        ],
        'conflicts' => [],
        'suggests' => [],
    ],
];
