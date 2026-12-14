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

/**
 * Cache tags of pages that contain a link rewritten to a readable anchor.
 * The resolver sets them, FlushLinkingPages flushes them.
 */
final class LinkCacheTag
{
    public static function forElement(int $uid): string
    {
        return 'tx_anchors_' . $uid;
    }

    /**
     * @param int $uid default language uid of the page the linked element is on
     */
    public static function forPage(int $uid): string
    {
        return 'tx_anchors_page_' . $uid;
    }
}
