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
use TYPO3\CMS\Core\Cache\CacheDataCollector;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\Entity\SiteInterface;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Frontend\Event\ModifyPageLinkConfigurationEvent;

/**
 * Links that point to a content element ("#c123", as the link browser and the
 * rich text editor create them) are rewritten to the element's readable
 * anchor in the language the target page is rendered in. The fragment is left
 * untouched if that cannot be determined.
 */
#[AsEventListener('b13-anchors/rewrite-fragment')]
final class RewriteContentElementFragment
{
    public function __construct(
        private readonly AnchorResolver $anchorResolver,
        private readonly SiteFinder $siteFinder,
    ) {
    }

    public function __invoke(ModifyPageLinkConfigurationEvent $event): void
    {
        if (preg_match('/^c(\d+)$/', $event->getFragment(), $matches) !== 1) {
            return;
        }
        $language = $this->languageOfTargetPage($event);
        if ($language === null) {
            return;
        }
        // The rewritten link ends up in the cached page, which therefore depends on the linked element.
        $cacheDataCollector = $event->getRequest()->getAttribute('frontend.cache.collector');
        $anchor = $this->anchorResolver->resolveForPage(
            (int)$matches[1],
            $event->getPage(),
            $language,
            $cacheDataCollector instanceof CacheDataCollector ? $cacheDataCollector : null
        );
        if ($anchor !== null) {
            $event->setFragment($anchor);
        }
    }

    /**
     * Same rules as the core link builder: the language is looked up in the
     * site of the target page, "current" is the language of the request.
     */
    private function languageOfTargetPage(ModifyPageLinkConfigurationEvent $event): ?SiteLanguage
    {
        $request = $event->getRequest();
        $languageId = (string)($event->getConfiguration()['language'] ?? 'current');
        if ($languageId === 'current') {
            $current = $request->getAttribute('language');
            if (!$current instanceof SiteLanguage) {
                $site = $request->getAttribute('site');
                $current = $site instanceof SiteInterface ? $site->getDefaultLanguage() : null;
            }
            $languageId = $current?->getLanguageId() ?? 0;
        }
        try {
            return $this->siteFinder
                ->getSiteByPageId((int)($event->getPage()['uid'] ?? 0), null, (string)($event->getQueryParameters()['MP'] ?? ''))
                ->getLanguageById((int)$languageId);
        } catch (SiteNotFoundException|\InvalidArgumentException) {
            return null;
        }
    }
}
