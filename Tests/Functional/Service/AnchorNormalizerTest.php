<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "anchors" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\Anchors\Tests\Functional\Service;

use B13\Anchors\Service\AnchorNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class AnchorNormalizerTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['b13/anchors'];

    public static function valuesProvider(): \Generator
    {
        yield 'already clean' => ['hreflang', 'hreflang'];
        yield 'uppercase' => ['Pricing', 'pricing'];
        yield 'spaces' => ['Our team', 'our-team'];
        yield 'umlauts' => ['Über uns', 'ueber-uns'];
        yield 'sharp s' => ['Straße', 'strasse'];
        yield 'leading hash' => ['#contact', 'contact'];
        yield 'punctuation' => ['FAQ: What & why?', 'faq-what-why'];
        yield 'underscore kept' => ['step_1', 'step_1'];
        yield 'repeated dashes' => ['a -- b', 'a-b'];
        yield 'trim dashes' => ['-a-', 'a'];
        yield 'less than' => ['price <100', 'price-100'];
        yield 'greater than' => ['a>b', 'a-b'];
        yield 'ampersand' => ['a&b', 'a-b'];
        yield 'entity' => ['a&amp;b', 'a-b'];
        yield 'entity for markup character' => ['price &lt;100', 'price-100'];
        yield 'entity for umlaut' => ['&Uuml;ber uns', 'ueber-uns'];
        yield 'non-breaking space entity' => ['our&nbsp;team', 'our-team'];
        yield 'markup is removed' => ['<strong>Preise</strong>', 'preise'];
        yield 'markup separates words' => ['<b>Bold</b>move', 'bold-move'];
        yield 'markup with attributes' => ['<span class="x">Team</span>', 'team'];
        yield 'self-closing markup' => ['Our<br/>team', 'our-team'];
        yield 'less than before a word is no markup' => ['a <b c', 'a-b-c'];
        yield 'escaped markup is text' => ['&lt;b&gt;Bold', 'b-bold'];
        yield 'digits only' => ['2024', '2024'];
        yield 'leading digits' => ['123abc', '123abc'];
        yield 'empty' => ['   ', ''];
        yield 'only symbols' => ['!!!', ''];
        yield 'only markup characters' => ['<&>', ''];
        yield 'no latin transliteration' => ['日本語', ''];
    }

    #[Test]
    #[DataProvider('valuesProvider')]
    public function normalizesValues(string $input, string $expected): void
    {
        self::assertSame($expected, $this->get(AnchorNormalizer::class)->normalize($input));
    }

    #[Test]
    public function cutsLongValuesWithoutTrailingDash(): void
    {
        $result = $this->get(AnchorNormalizer::class)->normalize(str_repeat('abc-', 30));

        self::assertLessThanOrEqual(AnchorNormalizer::MAX_LENGTH, strlen($result));
        self::assertStringEndsNotWith('-', $result);
    }

    #[Test]
    public function detectsDefaultIds(): void
    {
        $normalizer = $this->get(AnchorNormalizer::class);

        self::assertTrue($normalizer->isDefaultId('c123'));
        self::assertFalse($normalizer->isDefaultId('contact'));
        self::assertFalse($normalizer->isDefaultId('c123-intro'));
    }
}
