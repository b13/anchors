<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "anchors" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\Anchors\Tests\Unit\Service;

use B13\Anchors\Service\ContentAnchor;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ContentAnchorTest extends UnitTestCase
{
    #[Test]
    public function withoutValueTheDefaultIdIsUsed(): void
    {
        $anchor = ContentAnchor::fromRow(['uid' => 12, 'tx_anchors_anchor' => '']);

        self::assertSame('c12', $anchor->id);
        self::assertSame([], $anchor->aliases);
        self::assertFalse($anchor->isCustom);
    }

    #[Test]
    public function readableAnchorKeepsTheDefaultIdAsAlias(): void
    {
        $anchor = ContentAnchor::fromRow(['uid' => 12, 'tx_anchors_anchor' => 'hreflang']);

        self::assertSame('hreflang', $anchor->id);
        self::assertSame(['c12'], $anchor->aliases);
        self::assertTrue($anchor->isCustom);
    }

    #[Test]
    public function readableAnchorEqualToTheDefaultIdIsNoAlias(): void
    {
        $anchor = ContentAnchor::fromRow(['uid' => 21, 'tx_anchors_anchor' => 'c21'], 34);

        self::assertSame('c21', $anchor->id);
        self::assertSame(['c34'], $anchor->aliases);
        self::assertTrue($anchor->isCustom);
    }

    #[Test]
    public function translationKeepsBothDefaultIds(): void
    {
        $anchor = ContentAnchor::fromRow(['uid' => 12, 'tx_anchors_anchor' => 'hreflang'], 34);

        self::assertSame('hreflang', $anchor->id);
        self::assertSame(['c12', 'c34'], $anchor->aliases);
    }

    #[Test]
    public function translationWithoutValueUsesDefaultUidAndKeepsLocalizedUid(): void
    {
        $anchor = ContentAnchor::fromRow(['uid' => 12, '_LOCALIZED_UID' => 34]);

        self::assertSame('c12', $anchor->id);
        self::assertSame(['c34'], $anchor->aliases);
    }
}
