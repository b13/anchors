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
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Cache\CacheDataCollector;
use TYPO3\CMS\Core\Cache\CacheTag;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Frontend\Event\ModifyPageLinkConfigurationEvent;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Dispatches the page link event the way the link builder does, to look at
 * what the listener leaves behind in the request besides the fragment.
 */
final class RewriteContentElementFragmentTest extends FunctionalTestCase
{
    use SiteTrait;

    protected array $testExtensionsToLoad = ['b13/anchors'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Frontend/link_rewrite.csv');
        $this->writeSiteConfiguration();
    }

    #[Test]
    public function pageCacheIsTaggedWithElementAndItsTranslation(): void
    {
        $cacheDataCollector = new CacheDataCollector();

        self::assertSame('hreflang-de', $this->rewrite('c10', $this->createRequest(1, $cacheDataCollector)));
        self::assertSame(['tx_anchors_10', 'tx_anchors_11', 'tx_anchors_page_1'], $this->tagNames($cacheDataCollector));
    }

    #[Test]
    public function pageCacheIsTaggedWithTranslationAndItsDefaultLanguageElement(): void
    {
        $cacheDataCollector = new CacheDataCollector();

        self::assertSame('hreflang', $this->rewrite('c11', $this->createRequest(0, $cacheDataCollector)));
        self::assertSame(['tx_anchors_10', 'tx_anchors_11', 'tx_anchors_page_1'], $this->tagNames($cacheDataCollector));
    }

    #[Test]
    public function pageCacheIsTaggedIfElementHasNoAnchorYet(): void
    {
        $cacheDataCollector = new CacheDataCollector();

        self::assertSame('c40', $this->rewrite('c40', $this->createRequest(0, $cacheDataCollector)));
        self::assertSame(['tx_anchors_40', 'tx_anchors_page_1'], $this->tagNames($cacheDataCollector));
    }

    #[Test]
    public function pageCacheIsTaggedIfElementIsNotVisibleYet(): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('tt_content')->update('tt_content', ['hidden' => 1], ['uid' => 10]);
        $cacheDataCollector = new CacheDataCollector();

        self::assertSame('c10', $this->rewrite('c10', $this->createRequest(0, $cacheDataCollector)));
        self::assertSame(['tx_anchors_10', 'tx_anchors_page_1'], $this->tagNames($cacheDataCollector));
    }

    #[Test]
    public function fragmentIsRewrittenWithoutCacheDataCollector(): void
    {
        self::assertSame('hreflang-de', $this->rewrite('c10', $this->createRequest(1, null)));
    }

    #[Test]
    public function lookupIsDoneOncePerRequest(): void
    {
        $request = $this->createRequest(1, new CacheDataCollector());
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('tt_content');

        self::assertSame('hreflang-de', $this->rewrite('c10', $request));
        self::assertSame('c40', $this->rewrite('c40', $request));
        $connection->update('tt_content', ['tx_anchors_anchor' => 'renamed'], ['uid' => 11]);
        $connection->update('tt_content', ['tx_anchors_anchor' => 'links'], ['uid' => 41]);

        self::assertSame('hreflang-de', $this->rewrite('c10', $request));
        self::assertSame('c40', $this->rewrite('c40', $request));
    }

    #[Test]
    public function lookupIsNotSharedBetweenRequests(): void
    {
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('tt_content');

        self::assertSame('hreflang-de', $this->rewrite('c10', $this->createRequest(1, new CacheDataCollector())));
        self::assertSame('hreflang', $this->rewrite('c10', $this->createRequest(0, new CacheDataCollector())));
        $connection->update('tt_content', ['tx_anchors_anchor' => 'renamed'], ['uid' => 11]);

        $cacheDataCollector = new CacheDataCollector();
        self::assertSame('renamed', $this->rewrite('c10', $this->createRequest(1, $cacheDataCollector)));
        self::assertSame(['tx_anchors_10', 'tx_anchors_11', 'tx_anchors_page_1'], $this->tagNames($cacheDataCollector));
        self::assertSame('renamed', $this->rewrite('c10', $this->createRequest(1, null)));
    }

    #[Test]
    public function otherFragmentsAreNeitherRewrittenNorTagged(): void
    {
        $cacheDataCollector = new CacheDataCollector();

        self::assertSame('hreflang', $this->rewrite('hreflang', $this->createRequest(0, $cacheDataCollector)));
        self::assertSame([], $this->tagNames($cacheDataCollector));
    }

    private function createRequest(int $languageId, ?CacheDataCollector $cacheDataCollector): ServerRequestInterface
    {
        $site = $this->get(SiteFinder::class)->getSiteByPageId(1);
        $request = (new ServerRequest('https://example.com/'))
            ->withAttribute('site', $site)
            ->withAttribute('language', $site->getLanguageById($languageId));
        return $cacheDataCollector === null ? $request : $request->withAttribute('frontend.cache.collector', $cacheDataCollector);
    }

    /**
     * @return string the fragment of a link to page 1 after all listeners ran
     */
    private function rewrite(string $fragment, ServerRequestInterface $request): string
    {
        $page = $this->get(ConnectionPool::class)->getConnectionForTable('pages')
            ->select(['*'], 'pages', ['uid' => 1])
            ->fetchAssociative();
        self::assertIsArray($page);
        $event = new ModifyPageLinkConfigurationEvent([], ['pageuid' => 1], $page, [], $fragment, $request);
        $this->get(EventDispatcherInterface::class)->dispatch($event);
        return $event->getFragment();
    }

    /**
     * @return list<string>
     */
    private function tagNames(CacheDataCollector $cacheDataCollector): array
    {
        $names = array_map(static fn (CacheTag $cacheTag): string => $cacheTag->name, $cacheDataCollector->getCacheTags());
        sort($names);
        return array_values($names);
    }
}
