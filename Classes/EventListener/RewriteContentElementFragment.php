<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "anchors" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\Anchors\EventListener;

use B13\Anchors\Service\AnchorResolver;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Frontend\Event\ModifyPageLinkConfigurationEvent;

/**
 * Links that point to a content element ("#c123", as the link browser and the
 * rich text editor create them) are rewritten to the element's readable
 * anchor in the language the link points to.
 */
#[AsEventListener('b13-anchors/rewrite-fragment')]
final class RewriteContentElementFragment
{
    public function __construct(
        private readonly AnchorResolver $anchorResolver,
    ) {
    }

    public function __invoke(ModifyPageLinkConfigurationEvent $event): void
    {
        if (preg_match('/^c(\d+)$/', $event->getFragment(), $matches) !== 1) {
            return;
        }
        $configuration = $event->getConfiguration();
        $language = $configuration['language'] ?? 'current';
        $languageId = ($language === 'current' || $language === '' || !is_numeric($language)) ? null : (int)$language;
        $anchor = $this->anchorResolver->resolve((int)$matches[1], $languageId, $event->getRequest());
        if ($anchor !== null) {
            $event->setFragment($anchor);
        }
    }
}
