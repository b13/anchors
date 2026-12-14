<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "anchors" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\Anchors\Tests\Functional\Frontend;

use B13\Anchors\Tests\Functional\SiteTrait;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\Backend\Typo3DatabaseBackend;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * A rewritten link is part of the cached page that contains it. Renaming
 * the anchor of the linked element has to reach that page, although the
 * element is on another page.
 */
final class LinkCacheTest extends FunctionalTestCase
{
    use SiteTrait;

    protected array $coreExtensionsToLoad = ['fluid_styled_content'];

    protected array $testExtensionsToLoad = ['b13/anchors'];

    /**
     * The testing framework disables the page cache by default.
     */
    protected array $configurationToUseInTestInstance = [
        'SYS' => [
            'caching' => [
                'cacheConfigurations' => [
                    'pages' => [
                        'backend' => Typo3DatabaseBackend::class,
                    ],
                ],
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Frontend/link_rewrite.csv');
        $this->writeSiteConfiguration();
        $this->setUpFrontendRootPage(1, [
            'constants' => ['EXT:fluid_styled_content/Configuration/TypoScript/constants.typoscript'],
            'setup' => [
                'EXT:fluid_styled_content/Configuration/TypoScript/setup.typoscript',
                'EXT:anchors/Configuration/Sets/FluidStyledContent/setup.typoscript',
                'EXT:anchors/Tests/Functional/Fixtures/setup.typoscript',
            ],
        ]);
    }

    #[Test]
    public function renamingAnAnchorUpdatesCachedPagesThatLinkToIt(): void
    {
        self::assertContains('/#hreflang', $this->fragmentLinks());

        $this->get(ConnectionPool::class)->getConnectionForTable('tt_content')
            ->update('tt_content', ['tx_anchors_anchor' => 'not-flushed'], ['uid' => 10]);
        // Without the DataHandler nothing is flushed: proof that the page comes from the cache.
        self::assertContains('/#hreflang', $this->fragmentLinks());

        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $dataHandler = $this->get(DataHandler::class);
        $dataHandler->start(['tt_content' => [10 => ['tx_anchors_anchor' => 'renamed']]], []);
        $dataHandler->process_datamap();
        self::assertSame([], $dataHandler->errorLog);

        $links = $this->fragmentLinks();
        self::assertContains('/#renamed', $links);
        self::assertNotContains('/#hreflang', $links);
    }

    /**
     * @return list<string>
     */
    private function fragmentLinks(): array
    {
        $response = $this->executeFrontendSubRequest(new InternalRequest('https://example.com/other'));
        self::assertSame(200, $response->getStatusCode());
        preg_match_all('/href="([^"]*#[^"]*)"/', (string)$response->getBody(), $matches);
        return $matches[1];
    }
}
