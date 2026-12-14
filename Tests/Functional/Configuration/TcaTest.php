<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "anchors" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\Anchors\Tests\Functional\Configuration;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class TcaTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['fluid_styled_content'];

    protected array $testExtensionsToLoad = ['b13/anchors'];

    protected array $configurationToUseInTestInstance = [
        'EXTENSIONS' => [
            'anchors' => [
                'enabledTypes' => '',
                'disabledTypes' => 'div',
                'reservedAnchors' => 'main',
            ],
        ],
    ];

    #[Test]
    public function fieldIsAddedAfterTheHeaderPalette(): void
    {
        $showitem = $GLOBALS['TCA']['tt_content']['types']['textmedia']['showitem'];

        self::assertMatchesRegularExpression('/--palette--;;headers,\s*tx_anchors_anchor/', $showitem);
    }

    #[Test]
    public function fieldIsAddedToTypesWithoutHeaderPalette(): void
    {
        foreach ($GLOBALS['TCA']['tt_content']['types'] as $type => $configuration) {
            if ($type === 'div' || empty($configuration['showitem'])) {
                continue;
            }
            $items = GeneralUtility::trimExplode(',', $configuration['showitem'], true);
            $position = array_search('tx_anchors_anchor', $items, true);
            self::assertIsInt($position, 'Missing in type ' . $type);
            $previous = $items[$position - 1] ?? '';
            if ($previous === '--palette--;;headers' || str_starts_with($previous, 'header')) {
                continue;
            }
            // Otherwise the field closes the first tab, whether that tab is explicit or not.
            $tabsBefore = count(array_filter(
                array_slice($items, 1, $position - 1),
                static fn (string $item): bool => str_starts_with($item, '--div--')
            ));
            self::assertSame(0, $tabsBefore, 'Not in the first tab of type ' . $type);
            self::assertStringStartsWith('--div--', $items[$position + 1] ?? '--div--', 'Not at the end of the first tab of type ' . $type);
        }
    }

    #[Test]
    public function disabledTypeHasNoField(): void
    {
        self::assertStringNotContainsString('tx_anchors_anchor', $GLOBALS['TCA']['tt_content']['types']['div']['showitem']);
    }

    #[Test]
    public function translationsFollowTheDefaultLanguage(): void
    {
        self::assertTrue($GLOBALS['TCA']['tt_content']['columns']['tx_anchors_anchor']['config']['behaviour']['allowLanguageSynchronization']);
    }
}
