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
use TYPO3\CMS\Core\Site\Set\SetDefinition;
use TYPO3\CMS\Core\Site\Set\SetRegistry;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Renders a page with fluid_styled_content and the site set
 * b13/anchors-fluid-styled-content, in both languages.
 */
final class RenderingTest extends FunctionalTestCase
{
    use SiteTrait;

    protected array $coreExtensionsToLoad = ['fluid_styled_content'];

    protected array $testExtensionsToLoad = ['b13/anchors'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/tt_content.csv');
        $this->writeSiteConfiguration(['typo3/fluid-styled-content', 'b13/anchors-fluid-styled-content']);
        // A sys_template record replaces site set TypoScript, so the sets are included here explicitly.
        $this->setUpFrontendRootPage(1, [
            'constants' => ['EXT:fluid_styled_content/Configuration/TypoScript/constants.typoscript'],
            'setup' => [
                'EXT:fluid_styled_content/Configuration/TypoScript/setup.typoscript',
                'EXT:anchors/Configuration/Sets/FluidStyledContent/setup.typoscript',
                'EXT:anchors/Tests/Functional/Fixtures/setup.typoscript',
            ],
        ]);
    }

    /**
     * The rendering tests include the TypoScript of the set by path. This makes
     * sure the set itself is valid and brings fluid_styled_content along.
     */
    #[Test]
    public function siteSetIsRegisteredWithItsDependency(): void
    {
        $setRegistry = $this->get(SetRegistry::class);

        self::assertTrue($setRegistry->hasSet('b13/anchors-fluid-styled-content'));
        self::assertSame(
            ['typo3/fluid-styled-content', 'b13/anchors-fluid-styled-content'],
            array_map(
                static fn (SetDefinition $set): string => $set->name,
                $setRegistry->getSets('b13/anchors-fluid-styled-content')
            )
        );
    }

    #[Test]
    public function defaultLanguageRendersReadableIdsAndRewritesLinks(): void
    {
        $html = (string)$this->executeFrontendSubRequest(new InternalRequest('https://example.com/'))->getBody();

        self::assertStringContainsString('id="hreflang"', $html);
        self::assertStringContainsString('<span id="c10"></span>', $html);
        self::assertStringContainsString('id="c14"', $html);
        self::assertMatchesRegularExpression('/href="[^"]*#hreflang"/', $html);
        self::assertMatchesRegularExpression('/href="[^"]*#c14"/', $html);
        self::assertStringNotContainsString('#c10"', $html);
    }

    #[Test]
    public function translationRendersItsOwnAnchorAndKeepsBothDefaultIds(): void
    {
        $html = (string)$this->executeFrontendSubRequest(new InternalRequest('https://example.com/de/'))->getBody();

        self::assertStringContainsString('id="hreflang-de"', $html);
        self::assertStringContainsString('<span id="c10"></span>', $html);
        self::assertStringContainsString('<span id="c11"></span>', $html);
        self::assertMatchesRegularExpression('/href="[^"]*#hreflang-de"/', $html);
    }
}
