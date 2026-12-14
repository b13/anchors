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

use B13\Anchors\Configuration\ShowitemInserter;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ShowitemInserterTest extends UnitTestCase
{
    #[Test]
    public function insertsAfterTheHeaderPalette(): void
    {
        $result = ShowitemInserter::insert('--div--;General, --palette--;;general, --palette--;;headers, bodytext, --div--;Access, hidden', 'anchor');

        self::assertSame('--div--;General, --palette--;;general, --palette--;;headers, anchor, bodytext, --div--;Access, hidden', $result);
    }

    #[Test]
    public function insertsAfterHeaderFieldWithoutPalette(): void
    {
        $result = ShowitemInserter::insert('--div--;General, CType, header;Title, bodytext', 'anchor');

        self::assertSame('--div--;General, CType, header;Title, anchor, bodytext', $result);
    }

    #[Test]
    public function insertsAtTheEndOfTheFirstTabWithoutHeader(): void
    {
        $result = ShowitemInserter::insert('--div--;General, CType, pi_flexform, --div--;Access, hidden', 'anchor');

        self::assertSame('--div--;General, CType, pi_flexform, anchor, --div--;Access, hidden', $result);
    }

    #[Test]
    public function insertsAtTheEndOfTheImplicitFirstTab(): void
    {
        $result = ShowitemInserter::insert('CType, pi_flexform, --div--;Appearance, frame_class, --div--;Access, hidden', 'anchor');

        self::assertSame('CType, pi_flexform, anchor, --div--;Appearance, frame_class, --div--;Access, hidden', $result);
    }

    #[Test]
    public function appendsWithoutTabs(): void
    {
        self::assertSame('CType, bodytext, anchor', ShowitemInserter::insert('CType, bodytext', 'anchor'));
    }
}
