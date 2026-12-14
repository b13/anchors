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

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * A rewritten fragment must exist on the target page in the language the
 * target page is rendered in. This differs from the language of the linking
 * page when one of the two is not translated, and between sites.
 */
final class LinkRewriteTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['fluid_styled_content'];

    protected array $testExtensionsToLoad = ['b13/anchors'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Frontend/link_rewrite.csv');
        foreach ([1, 5] as $rootPageId) {
            $this->setUpFrontendRootPage($rootPageId, [
                'constants' => ['EXT:fluid_styled_content/Configuration/TypoScript/constants.typoscript'],
                'setup' => [
                    'EXT:fluid_styled_content/Configuration/TypoScript/setup.typoscript',
                    'EXT:anchors/Configuration/Sets/FluidStyledContent/setup.typoscript',
                    'EXT:anchors/Tests/Functional/Fixtures/setup.typoscript',
                ],
            ]);
        }
    }

    #[Test]
    public function defaultLanguageNeverGetsAnchorsOfTranslations(): void
    {
        $this->writeSites('fallback', 'fallback');

        self::assertSame(
            ['/#hreflang', '/#hreflang', '/#plain', '/#c15', '/de/#hreflang-de', '/de/#hreflang-de'],
            $this->fragmentLinks('https://example.com/other')
        );
        $ids = $this->ids('https://example.com/');
        self::assertContains('hreflang', $ids);
        self::assertContains('plain', $ids);
        self::assertNotContains('c15', $ids);
        self::assertNotContains('nur-de', $ids);
    }

    #[Test]
    public function untranslatedLinkingPageUsesLanguageOfTranslatedTarget(): void
    {
        $this->writeSites('fallback', 'fallback');

        self::assertSame(
            ['/de/#hreflang-de', '/de/#hreflang-de', '/de/#plain', '/de/#nur-de', '/de/#hreflang-de', '/de/#hreflang-de'],
            $this->fragmentLinks('https://example.com/de/other')
        );
        $ids = $this->ids('https://example.com/de/');
        self::assertContains('hreflang-de', $ids);
        self::assertContains('plain', $ids);
        if ((new Typo3Version())->getMajorVersion() >= 14) {
            // v13 does not render records without a default language parent in fallback mode
            self::assertContains('nur-de', $ids);
        }
        self::assertNotContains('hreflang', $ids);
    }

    #[Test]
    public function translatedLinkingPageUsesFallbackLanguageOfUntranslatedTarget(): void
    {
        $this->writeSites('fallback', 'fallback');

        self::assertContains('/de/other#faq', $this->fragmentLinks('https://example.com/de/'));
        $ids = $this->ids('https://example.com/de/other');
        self::assertContains('faq', $ids);
        self::assertNotContains('faq-de', $ids);
    }

    #[Test]
    public function freeModeOnlyRewritesToRecordsOfTheTargetLanguage(): void
    {
        $this->writeSites('free', 'fallback');

        self::assertSame(
            ['/de/#hreflang-de', '/de/#hreflang-de', '/de/#c14', '/de/#nur-de', '/de/#hreflang-de', '/de/#hreflang-de'],
            $this->fragmentLinks('https://example.com/de/other')
        );
        $ids = $this->ids('https://example.com/de/');
        self::assertContains('hreflang-de', $ids);
        self::assertContains('nur-de', $ids);
        self::assertNotContains('plain', $ids);
        self::assertNotContains('c14', $ids);
    }

    #[Test]
    public function strictModeKeepsFragmentOfUntranslatedElement(): void
    {
        $this->writeSites('strict', 'fallback');

        $links = $this->fragmentLinks('https://example.com/de/');
        // Links to the page itself are rendered as bare fragments.
        self::assertSame(['#hreflang-de', '#c14', '#nur-de'], array_slice($links, 0, 3));
        $ids = $this->ids('https://example.com/de/');
        self::assertContains('hreflang-de', $ids);
        self::assertContains('nur-de', $ids);
        self::assertNotContains('plain', $ids);
    }

    #[Test]
    public function linkToAnotherSiteFollowsLanguageConfigurationOfThatSite(): void
    {
        $this->writeSites('fallback', 'free');
        self::assertContains('https://second.example.com/de/#c50', $this->fragmentLinks('https://example.com/de/'));
        self::assertNotContains('contact', $this->ids('https://second.example.com/de/'));
    }

    #[Test]
    public function linkToAnotherSiteIsRewrittenIfThatSiteShowsTheElement(): void
    {
        $this->writeSites('free', 'fallback');
        self::assertContains('https://second.example.com/de/#contact', $this->fragmentLinks('https://example.com/de/'));
        self::assertContains('contact', $this->ids('https://second.example.com/de/'));
    }

    /**
     * @return list<string>
     */
    private function fragmentLinks(string $url): array
    {
        preg_match_all('/href="([^"]*#[^"]*)"/', $this->render($url), $matches);
        return $matches[1];
    }

    /**
     * @return list<string>
     */
    private function ids(string $url): array
    {
        preg_match_all('/\sid="([^"]*)"/', $this->render($url), $matches);
        return $matches[1];
    }

    private function render(string $url): string
    {
        $response = $this->executeFrontendSubRequest(new InternalRequest($url));
        self::assertSame(200, $response->getStatusCode());
        return (string)$response->getBody();
    }

    private function writeSites(string $fallbackTypeOfFirstSite, string $fallbackTypeOfSecondSite): void
    {
        $sites = [
            'first' => [1, 'https://example.com/', $fallbackTypeOfFirstSite],
            'second' => [5, 'https://second.example.com/', $fallbackTypeOfSecondSite],
        ];
        foreach ($sites as $identifier => [$rootPageId, $base, $fallbackType]) {
            $path = $this->instancePath . '/typo3conf/sites/' . $identifier;
            if (!is_dir($path)) {
                mkdir($path, 0777, true);
            }
            file_put_contents($path . '/config.yaml', implode("\n", [
                'rootPageId: ' . $rootPageId,
                "base: '" . $base . "'",
                'languages:',
                '  - languageId: 0',
                '    title: English',
                '    locale: en_US.UTF-8',
                "    base: '/'",
                '  - languageId: 1',
                '    title: Deutsch',
                '    locale: de_DE.UTF-8',
                "    base: '/de/'",
                '    fallbackType: ' . $fallbackType,
                "    fallbacks: '0'",
                '',
            ]));
        }
        $this->get(CacheManager::class)->getCache('core')->flush();
        $this->get(CacheManager::class)->getCache('runtime')->flush();
    }
}
