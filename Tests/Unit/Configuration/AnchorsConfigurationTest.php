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
use PHPUnit\Framework\Attributes\Test;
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
    public function reservedAnchorsAreCaseInsensitive(): void
    {
        $configuration = AnchorsConfiguration::fromArray(['reservedAnchors' => 'Main, footer']);

        self::assertTrue($configuration->isReserved('main'));
        self::assertFalse($configuration->isReserved('pricing'));
    }
}
