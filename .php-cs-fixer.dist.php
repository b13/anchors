<?php

$finder = PhpCsFixer\Finder::create()
    ->exclude('.Build')
    ->in(__DIR__ . '/Classes')
    ->in(__DIR__ . '/Tests');

return \TYPO3\CodingStandards\CsFixerConfig::create()
    ->setFinder($finder)
    ->setUsingCache(false);
