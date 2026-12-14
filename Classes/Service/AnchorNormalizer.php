<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "anchors" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\Anchors\Service;

use TYPO3\CMS\Core\Charset\CharsetConverter;

/**
 * Turns whatever an editor typed into a value that works as an HTML id and a
 * URL fragment: lowercase ASCII letters, digits, "-" and "_".
 */
final class AnchorNormalizer
{
    public const MAX_LENGTH = 64;

    public function __construct(
        private readonly CharsetConverter $charsetConverter,
    ) {
    }

    public function normalize(string $value): string
    {
        // Pasted markup is dropped, a "<" or ">" that opens no tag stays and only separates words.
        $value = (string)preg_replace('/<\/?[a-z][a-z0-9-]*(?:\s[^<>]*)?\/?>/i', ' ', $value);
        // Entities next, so "a&amp;b" is read as "a&b".
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = ltrim(trim($value), '#');
        $value = mb_strtolower($value, 'utf-8');
        $value = (string)preg_replace('/[\s\x{00A0}\/\\\\.:<>&]+/u', '-', $value);
        $value = $this->charsetConverter->utf8_char_mapping($value);
        $value = strtolower($value);
        $value = (string)preg_replace('/[^a-z0-9_-]/', '', $value);
        $value = (string)preg_replace('/-{2,}/', '-', $value);
        $value = trim($value, '-_');
        if (strlen($value) > self::MAX_LENGTH) {
            $value = rtrim(substr($value, 0, self::MAX_LENGTH), '-_');
        }
        return $value;
    }

    /**
     * "c123" is the id TYPO3 renders for every content element. A readable
     * anchor of that shape would collide with another element's default id.
     */
    public function isDefaultId(string $anchor): bool
    {
        return preg_match('/^c\d+$/', $anchor) === 1;
    }
}
