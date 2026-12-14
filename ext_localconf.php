<?php

defined('TYPO3') or die();

$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['tce']['formevals'][\B13\Anchors\Form\Evaluation\AnchorEvaluation::class] = '';
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass']['anchors']
    = \B13\Anchors\Hooks\DuplicateAnchorWarning::class;
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processCmdmapClass']['anchors']
    = \B13\Anchors\Hooks\DuplicateAnchorWarning::class;
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass']['anchors-cache']
    = \B13\Anchors\Hooks\FlushLinkingPages::class;
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processCmdmapClass']['anchors-cache']
    = \B13\Anchors\Hooks\FlushLinkingPages::class;
