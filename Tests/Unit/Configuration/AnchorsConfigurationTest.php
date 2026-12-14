<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "anchors" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\Anchors\Tests\Unit\Configuration;

use B13\Anchors\Configuration\AnchorsConfiguration;
use B13\Anchors\Service\AnchorNormalizer;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Charset\CharsetConverter;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class AnchorsConfigurationTest extends UnitTestCase
{
    #[Test]
    public function emptyConfigurationEnablesEveryType(): void
    {
        $configuration = AnchorsConfiguration::fromArray([]);

        self::assertTrue($configuration->isEnabledForType('textmedia'));
        self::assertTrue($configuration->isEnabledForType('news_pi1'));
    }

    #[Test]
    public function enabledTypesLimitTheField(): void
    {
        $configuration = AnchorsConfiguration::fromArray(['enabledTypes' => 'text, textmedia']);

        self::assertTrue($configuration->isEnabledForType('textmedia'));
        self::assertFalse($configuration->isEnabledForType('html'));
    }

    #[Test]
    public function disabledTypesWin(): void
    {
        $configuration = AnchorsConfiguration::fromArray(['enabledTypes' => 'div,text', 'disabledTypes' => 'div']);

        self::assertFalse($configuration->isEnabledForType('div'));
        self::assertTrue($configuration->isEnabledForType('text'));
    }

    #[Test]
    public function reservedAnchorsAreNormalizedLikeAnchors(): void
    {
        $charsetConverter = self::createStub(CharsetConverter::class);
        $charsetConverter->method('utf8_char_mapping')->willReturnArgument(0);
        GeneralUtility::addInstance(AnchorNormalizer::class, new AnchorNormalizer($charsetConverter));
        $configuration = AnchorsConfiguration::fromArray(['reservedAnchors' => 'Main, #footer, Main Nav, !!!']);

        self::assertSame(['main', 'footer', 'main-nav'], $configuration->reservedAnchors);
        self::assertTrue($configuration->isReserved('main'));
        self::assertTrue($configuration->isReserved('main-nav'));
        self::assertFalse($configuration->isReserved('pricing'));
    }
}
