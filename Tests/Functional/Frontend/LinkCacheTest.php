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

    protected array $coreExtensionsToLoad = ['fluid_styled_content', 'workspaces'];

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
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/sys_workspace.csv');
        $this->writeSiteConfiguration();
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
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
        $this->changeWithoutFlushing(10, 'not-flushed');
        self::assertContains('/#hreflang', $this->fragmentLinks());

        $this->save([10 => ['tx_anchors_anchor' => 'renamed']]);

        $links = $this->fragmentLinks();
        self::assertContains('/#renamed', $links);
        self::assertNotContains('/#hreflang', $links);
    }

    #[Test]
    public function otherChangesToTheElementKeepLinkingPagesInTheCache(): void
    {
        self::assertContains('/#plain', $this->fragmentLinks());
        $this->changeWithoutFlushing(14, 'not-flushed');

        $this->save([14 => ['header' => 'Typo fixed', 'bodytext' => 'New text']]);

        self::assertContains('/#plain', $this->fragmentLinks());
    }

    #[Test]
    public function hidingTheElementUpdatesCachedPagesThatLinkToIt(): void
    {
        self::assertContains('/#hreflang', $this->fragmentLinks());

        $this->save([10 => ['hidden' => 1]]);

        $links = $this->fragmentLinks();
        self::assertContains('/#c10', $links);
        self::assertNotContains('/#hreflang', $links);
    }

    #[Test]
    public function deletingTheElementUpdatesCachedPagesThatLinkToIt(): void
    {
        self::assertContains('/#plain', $this->fragmentLinks());

        $this->command(['tt_content' => [14 => ['delete' => 1]]]);

        $links = $this->fragmentLinks();
        self::assertContains('/#c14', $links);
        self::assertNotContains('/#plain', $links);
    }

    #[Test]
    public function settingAnAnchorLaterUpdatesCachedPagesThatLinkToTheElement(): void
    {
        $this->changeWithoutFlushing(14, '');
        self::assertContains('/#c14', $this->fragmentLinks());

        $this->save([14 => ['tx_anchors_anchor' => 'later']]);

        self::assertContains('/#later', $this->fragmentLinks());
    }

    #[Test]
    public function newTranslationUpdatesCachedPagesThatLinkToTheElement(): void
    {
        $this->addLinkToGermanPage();
        // Not translated yet: the German page shows the default language element.
        self::assertContains('/de/#plain', $this->fragmentLinks());

        $this->save(['NEW1' => [
            'pid' => 1,
            'CType' => 'text',
            'header' => 'Plain DE',
            'sys_language_uid' => 1,
            'l18n_parent' => 14,
            'l10n_state' => ['tx_anchors_anchor' => 'custom'],
            'tx_anchors_anchor' => 'einfach',
        ]]);

        $links = $this->fragmentLinks();
        self::assertContains('/de/#einfach', $links);
        self::assertNotContains('/de/#plain', $links);
    }

    #[Test]
    public function publishingFromWorkspaceUpdatesCachedPagesThatLinkToTheElement(): void
    {
        self::assertContains('/#hreflang', $this->fragmentLinks());
        $this->changeWithoutFlushing(10, 'not-flushed');
        $GLOBALS['BE_USER']->setWorkspace(1);

        $this->save([10 => ['tx_anchors_anchor' => 'draft']]);
        // Live has not changed, so the live page stays in the cache.
        self::assertContains('/#hreflang', $this->fragmentLinks());

        $this->command(['tt_content' => [10 => ['version' => ['action' => 'publish', 'swapWith' => $this->versionOf(10)]]]]);

        $links = $this->fragmentLinks();
        self::assertContains('/#draft', $links);
        self::assertNotContains('/#hreflang', $links);
    }

    #[Test]
    public function deletingInWorkspaceUpdatesCachedPagesOnlyWhenPublished(): void
    {
        self::assertContains('/#plain', $this->fragmentLinks());
        $this->changeWithoutFlushing(14, 'not-flushed');
        $GLOBALS['BE_USER']->setWorkspace(1);

        $this->command(['tt_content' => [14 => ['delete' => 1]]]);
        self::assertContains('/#plain', $this->fragmentLinks());

        $this->command(['tt_content' => [14 => ['version' => ['action' => 'publish', 'swapWith' => $this->versionOf(14)]]]]);

        $links = $this->fragmentLinks();
        self::assertContains('/#c14', $links);
        self::assertNotContains('/#plain', $links);
    }

    #[Test]
    public function publishingNewTranslationUpdatesCachedPagesThatLinkToTheElement(): void
    {
        $this->addLinkToGermanPage();
        self::assertContains('/de/#plain', $this->fragmentLinks());
        $GLOBALS['BE_USER']->setWorkspace(1);
        $this->save(['NEW1' => [
            'pid' => 1,
            'CType' => 'text',
            'header' => 'Plain DE',
            'sys_language_uid' => 1,
            'l18n_parent' => 14,
            'l10n_state' => ['tx_anchors_anchor' => 'custom'],
            'tx_anchors_anchor' => 'einfach',
        ]]);
        self::assertContains('/de/#plain', $this->fragmentLinks());

        $translationUid = (int)$this->getConnectionPool()->getConnectionForTable('tt_content')
            ->select(['uid'], 'tt_content', ['l18n_parent' => 14, 't3ver_wsid' => 1])
            ->fetchOne();
        $this->command(['tt_content' => [$translationUid => ['version' => ['action' => 'publish', 'swapWith' => $translationUid]]]]);

        $links = $this->fragmentLinks();
        self::assertContains('/de/#einfach', $links);
        self::assertNotContains('/de/#plain', $links);
    }

    /**
     * @param array<int|string, array<string, mixed>> $contentElements
     */
    private function save(array $contentElements): void
    {
        $dataHandler = $this->get(DataHandler::class);
        $dataHandler->start(['tt_content' => $contentElements], []);
        $dataHandler->process_datamap();
        self::assertSame([], $dataHandler->errorLog);
    }

    /**
     * @param array<string, array<int, array<string, mixed>>> $commands
     */
    private function command(array $commands): void
    {
        $dataHandler = $this->get(DataHandler::class);
        $dataHandler->start([], $commands);
        $dataHandler->process_cmdmap();
        self::assertSame([], $dataHandler->errorLog);
    }

    /**
     * A link from the English page /other to element 14 on the German page.
     */
    private function addLinkToGermanPage(): void
    {
        $this->getConnectionPool()->getConnectionForTable('tt_content')->insert('tt_content', [
            'uid' => 31,
            'pid' => 3,
            'CType' => 'text',
            'header' => 'Link to the German page',
            'bodytext' => '<p><a href="t3://page?uid=1&amp;L=1#14">German</a></p>',
            'sorting' => 30,
        ]);
    }

    /**
     * A change behind the back of TYPO3: if a later request still shows the
     * old anchor, the page came from the cache.
     */
    private function changeWithoutFlushing(int $uid, string $anchor): void
    {
        $this->getConnectionPool()->getConnectionForTable('tt_content')
            ->update('tt_content', ['tx_anchors_anchor' => $anchor], ['uid' => $uid]);
    }

    private function versionOf(int $uid): int
    {
        return (int)$this->getConnectionPool()->getConnectionForTable('tt_content')
            ->select(['uid'], 'tt_content', ['t3ver_oid' => $uid, 't3ver_wsid' => 1])
            ->fetchOne();
    }

    /**
     * @return list<string>
     */
    private function fragmentLinks(string $url = 'https://example.com/other'): array
    {
        $response = $this->executeFrontendSubRequest(new InternalRequest($url));
        self::assertSame(200, $response->getStatusCode());
        preg_match_all('/href="([^"]*#[^"]*)"/', (string)$response->getBody(), $matches);
        return $matches[1];
    }
}
