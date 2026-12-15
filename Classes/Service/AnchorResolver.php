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

use TYPO3\CMS\Core\Cache\CacheDataCollector;
use TYPO3\CMS\Core\Cache\CacheTag;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\LanguageAspect;
use TYPO3\CMS\Core\Context\LanguageAspectFactory;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\FrontendRestrictionContainer;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Type\Bitmask\PageTranslationVisibility;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Finds the readable anchor of a content element as the frontend shows it
 * on its page: visible, in the current workspace, and in the language the
 * content of that page is rendered in.
 *
 * @internal used by the link rewrite of this extension, not part of its API
 */
final class AnchorResolver
{
    /**
     * Results per frontend request. The collector lives exactly as long as
     * the request, so nothing is carried over to a request with other data.
     *
     * @var \WeakMap<CacheDataCollector, array<string, string|null>>
     */
    private \WeakMap $resolved;

    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly Context $context,
    ) {
        $this->resolved = new \WeakMap();
    }

    /**
     * @param int $uid uid of the content element, as found in a "#c123" fragment
     * @param array<string, mixed> $page default language record of the page the element is shown on
     * @param SiteLanguage $language language the page is requested in
     * @param CacheDataCollector|null $cacheDataCollector receives the cache tags of all records the result depends on
     * @return string|null null if the element has no anchor or is not shown on the page in that language
     */
    public function resolveForPage(int $uid, array $page, SiteLanguage $language, ?CacheDataCollector $cacheDataCollector = null): ?string
    {
        // The page decides on the site, and together with the language on the content language.
        $key = implode('|', [$uid, (int)($page['uid'] ?? 0), $language->getLanguageId(), (int)$this->context->getPropertyFromAspect('workspace', 'id', 0)]);
        $resolved = $cacheDataCollector !== null ? ($this->resolved[$cacheDataCollector] ?? []) : [];
        if (array_key_exists($key, $resolved)) {
            return $resolved[$key];
        }
        // The requested uid is tagged even if nothing is found, so that an anchor set later is picked up.
        $uids = [$uid];
        $anchor = $this->findAnchor($uid, $page, $language, $uids);
        if ($cacheDataCollector !== null) {
            $tags = array_map(LinkCacheTag::forElement(...), array_values(array_unique($uids)));
            // Translations of the target page and their visibility decide on the content language.
            $tags[] = LinkCacheTag::forPage((int)($page['uid'] ?? 0));
            $cacheDataCollector->addCacheTags(...array_map(static fn (string $tag): CacheTag => new CacheTag($tag), $tags));
            $resolved[$key] = $anchor;
            $this->resolved[$cacheDataCollector] = $resolved;
        }
        return $anchor;
    }

    /**
     * @param array<string, mixed> $page
     * @param list<int> $uids uids of all records that were looked at
     */
    private function findAnchor(int $uid, array $page, SiteLanguage $language, array &$uids): ?string
    {
        $context = clone $this->context;
        $context->setAspect('language', LanguageAspectFactory::createFromSiteLanguage($language));
        $pageRepository = GeneralUtility::makeInstance(PageRepository::class, $context);
        $languageAspect = $this->contentLanguageOfPage($page, $language, $pageRepository);
        if ($languageAspect === null) {
            return null;
        }
        $context->setAspect('language', $languageAspect);

        $row = $this->fetchRow($context, $pageRepository, ['uid' => $uid]);
        if ($row !== null && (int)$row['sys_language_uid'] > 0 && (int)$row['l18n_parent'] > 0) {
            // A translation is shown through its default language record.
            $uids[] = (int)$row['l18n_parent'];
            $row = $this->fetchRow($context, $pageRepository, ['uid' => (int)$row['l18n_parent']]);
        }
        if ($row === null) {
            return null;
        }

        $rowLanguageId = (int)$row['sys_language_uid'];
        $contentId = $languageAspect->getContentId();
        if ($rowLanguageId > 0 && $rowLanguageId !== $contentId) {
            // A record without default language record is only shown in its own language.
            return null;
        }
        if ($rowLanguageId === 0 && $contentId > 0) {
            if ($languageAspect->doOverlays()) {
                $row = $pageRepository->getLanguageOverlay(AnchorField::TABLE, $row, $languageAspect);
            } else {
                // Free mode: only records of the content language are shown, without overlays.
                $row = $this->fetchRow($context, $pageRepository, ['l18n_parent' => (int)$row['uid'], 'sys_language_uid' => $contentId]);
            }
            if (!is_array($row)) {
                return null;
            }
            $uids[] = (int)($row['_LOCALIZED_UID'] ?? $row['uid']);
        }
        $anchor = trim((string)($row[AnchorField::NAME] ?? ''));
        return $anchor !== '' ? $anchor : null;
    }

    /**
     * The language the content of a page is rendered in, following the
     * fallback rules the frontend applies when a page is not translated.
     *
     * @param array<string, mixed> $page
     * @return LanguageAspect|null null if the page is not available in the language
     */
    private function contentLanguageOfPage(array $page, SiteLanguage $language, PageRepository $pageRepository): ?LanguageAspect
    {
        $languageAspect = LanguageAspectFactory::createFromSiteLanguage($language);
        if ($languageAspect->getId() === 0) {
            return $languageAspect;
        }
        $overlay = $pageRepository->getPageOverlay($page, $languageAspect);
        $overlaidLanguageId = (int)($overlay['sys_language_uid'] ?? 0);
        if ($overlaidLanguageId === $languageAspect->getId()) {
            return $languageAspect;
        }
        if ((new PageTranslationVisibility((int)($page['l18n_cfg'] ?? 0)))->shouldHideTranslationIfNoTranslatedRecordExists()) {
            return null;
        }
        $fallbackChain = $languageAspect->getFallbackChain();
        if ($fallbackChain === []) {
            // Strict mode
            return null;
        }
        if ($fallbackChain === ['off']) {
            return new LanguageAspect(0, 0, $languageAspect->getOverlayType(), $fallbackChain);
        }
        foreach ($fallbackChain as $fallback) {
            if ($fallback === '0' || $fallback === 0 || $fallback === '') {
                return new LanguageAspect($languageAspect->getId(), 0, $languageAspect->getOverlayType(), $fallbackChain);
            }
            if (is_numeric($fallback) && $overlaidLanguageId === (int)$fallback) {
                return new LanguageAspect($languageAspect->getId(), (int)$fallback, $languageAspect->getOverlayType(), $fallbackChain);
            }
            if ($fallback === 'pageNotFound') {
                return null;
            }
        }
        return $languageAspect;
    }

    /**
     * @param array<string, int> $identifiers
     * @return array<string, mixed>|null
     */
    private function fetchRow(Context $context, PageRepository $pageRepository, array $identifiers): ?array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(AnchorField::TABLE);
        $queryBuilder->setRestrictions(GeneralUtility::makeInstance(FrontendRestrictionContainer::class, $context));
        $queryBuilder->select('*')->from(AnchorField::TABLE);
        foreach ($identifiers as $field => $value) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq($field, $queryBuilder->createNamedParameter($value, Connection::PARAM_INT)));
        }
        $row = $queryBuilder->executeQuery()->fetchAssociative();
        if (!is_array($row)) {
            return null;
        }
        $pageRepository->versionOL(AnchorField::TABLE, $row);
        return is_array($row) ? $row : null;
    }
}
