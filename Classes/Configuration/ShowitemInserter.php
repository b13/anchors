<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "anchors" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\Anchors\Configuration;

use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Places the anchor field in a "showitem" string: right after the header
 * palette, otherwise after the header field, otherwise at the end of the
 * first tab, otherwise at the very end.
 */
final class ShowitemInserter
{
    public static function insert(string $showitem, string $field): string
    {
        $items = GeneralUtility::trimExplode(',', $showitem, true);
        $position = null;
        foreach ($items as $index => $item) {
            $parts = GeneralUtility::trimExplode(';', $item);
            if ($parts[0] === '--palette--' && ($parts[2] ?? '') === 'headers') {
                $position = $index + 1;
                break;
            }
        }
        if ($position === null) {
            foreach ($items as $index => $item) {
                if (GeneralUtility::trimExplode(';', $item)[0] === 'header') {
                    $position = $index + 1;
                    break;
                }
            }
        }
        if ($position === null) {
            // Without a leading "--div--" the first tab is implicit.
            $tabs = str_starts_with($items[0] ?? '', '--div--') ? 0 : 1;
            foreach ($items as $index => $item) {
                if (str_starts_with($item, '--div--')) {
                    $tabs++;
                    if ($tabs === 2) {
                        $position = $index;
                        break;
                    }
                }
            }
        }
        array_splice($items, $position ?? count($items), 0, [$field]);
        return implode(', ', $items);
    }
}
