<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "anchors" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\Anchors\Tests\Unit\EventListener;

use B13\Anchors\EventListener\AddAnchorFieldToContentTypes;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Configuration\Event\AfterTcaCompilationEvent;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class AddAnchorFieldToContentTypesTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['anchors'] = [];
    }

    #[Test]
    public function fieldIsAddedToTheShowitemOfAType(): void
    {
        $types = $this->process(['text' => ['showitem' => '--palette--;;headers, bodytext']]);

        self::assertSame('--palette--;;headers, tx_anchors_anchor, bodytext', $types['text']['showitem']);
    }

    #[Test]
    public function fieldAlreadyInTheShowitemIsNotAddedAgain(): void
    {
        $showitem = '--palette--;;headers, bodytext, tx_anchors_anchor;Anchor';

        self::assertSame($showitem, $this->process(['text' => ['showitem' => $showitem]])['text']['showitem']);
    }

    #[Test]
    public function fieldAlreadyInAPaletteOfTheTypeIsNotAddedAgain(): void
    {
        $types = $this->process(
            [
                'text' => ['showitem' => '--palette--;;headers, bodytext, --palette--;Links;links'],
                'html' => ['showitem' => '--palette--;;headers, bodytext'],
            ],
            ['links' => ['showitem' => 'header_link, --linebreak--, tx_anchors_anchor;Anchor']]
        );

        self::assertSame('--palette--;;headers, bodytext, --palette--;Links;links', $types['text']['showitem']);
        self::assertSame('--palette--;;headers, tx_anchors_anchor, bodytext', $types['html']['showitem']);
    }

    /**
     * @param array<string, array<string, string>> $types
     * @param array<string, array<string, string>> $palettes
     * @return array<string, array<string, string>>
     */
    private function process(array $types, array $palettes = []): array
    {
        $palettes['headers'] = ['showitem' => 'header, subheader'];
        $event = new AfterTcaCompilationEvent(['tt_content' => [
            'columns' => ['tx_anchors_anchor' => ['config' => ['type' => 'input']]],
            'types' => $types,
            'palettes' => $palettes,
        ]]);
        (new AddAnchorFieldToContentTypes(new ExtensionConfiguration()))($event);
        return $event->getTca()['tt_content']['types'];
    }
}
