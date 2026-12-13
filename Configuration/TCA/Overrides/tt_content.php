<?php

defined('TYPO3') or die();

// The column only. Which content types show it is decided in
// B13\Anchors\EventListener\AddAnchorFieldToContentTypes, after all extensions
// registered their content types.
\TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addTCAcolumns('tt_content', [
    'tx_anchors_anchor' => [
        'exclude' => true,
        'label' => 'LLL:EXT:anchors/Resources/Private/Language/locallang_db.xlf:tt_content.tx_anchors_anchor',
        'description' => 'LLL:EXT:anchors/Resources/Private/Language/locallang_db.xlf:tt_content.tx_anchors_anchor.description',
        'config' => [
            'type' => 'input',
            'size' => 30,
            'max' => 64,
            'eval' => 'trim,' . \B13\Anchors\Form\Evaluation\AnchorEvaluation::class,
            'default' => '',
            'placeholder' => 'LLL:EXT:anchors/Resources/Private/Language/locallang_db.xlf:tt_content.tx_anchors_anchor.placeholder',
            // Translations take over the anchor of the default language until an
            // editor switches the field to a custom value.
            'behaviour' => [
                'allowLanguageSynchronization' => true,
            ],
        ],
    ],
]);
