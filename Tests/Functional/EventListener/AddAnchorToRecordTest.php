<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "anchors" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\Anchors\Tests\Functional\EventListener;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\LanguageAspect;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Domain\RecordFactory;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class AddAnchorToRecordTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['b13/anchors'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/tt_content.csv');
    }

    #[Test]
    public function recordCarriesReadableAnchorAndAliases(): void
    {
        $record = $this->get(RecordFactory::class)->createResolvedRecordFromDatabaseRow('tt_content', $this->row(10));

        self::assertSame('hreflang', $record->get('anchor'));
        self::assertSame(['c10'], $record->get('anchorAliases'));
        self::assertSame(10, $record->getUid());
    }

    #[Test]
    public function recordWithoutAnchorKeepsTheDefaultId(): void
    {
        $record = $this->get(RecordFactory::class)->createResolvedRecordFromDatabaseRow('tt_content', $this->row(14));

        self::assertSame('c14', $record->get('anchor'));
        self::assertSame([], $record->get('anchorAliases'));
    }

    #[Test]
    public function translatedRecordKeepsBothDefaultIds(): void
    {
        $context = clone $this->get(Context::class);
        $languageAspect = new LanguageAspect(1, 1, LanguageAspect::OVERLAYS_MIXED);
        $context->setAspect('language', $languageAspect);
        $row = GeneralUtility::makeInstance(PageRepository::class, $context)->getLanguageOverlay('tt_content', $this->row(10), $languageAspect);

        $record = $this->get(RecordFactory::class)->createResolvedRecordFromDatabaseRow('tt_content', $row);

        self::assertSame('hreflang-de', $record->get('anchor'));
        self::assertSame(['c10', 'c11'], $record->get('anchorAliases'));
        self::assertSame(10, $record->getUid());
    }

    /**
     * @return array<string, mixed>
     */
    private function row(int $uid): array
    {
        return $this->get(ConnectionPool::class)->getConnectionForTable('tt_content')
            ->select(['*'], 'tt_content', ['uid' => $uid])->fetchAssociative();
    }
}
