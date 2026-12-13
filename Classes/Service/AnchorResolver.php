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

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\LanguageAspect;
use TYPO3\CMS\Core\Context\LanguageAspectFactory;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\FrontendRestrictionContainer;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Finds the readable anchor of a content element as the frontend shows it:
 * visible, in the current workspace, with the language overlay applied.
 */
final class AnchorResolver
{
    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly Context $context,
    ) {
    }

    /**
     * @param int|null $languageId null means the language of the current request
     */
    public function resolve(int $uid, ?int $languageId, ?ServerRequestInterface $request = null): ?string
    {
        $context = clone $this->context;
        if ($languageId !== null) {
            $context->setAspect('language', $this->createLanguageAspect($languageId, $request));
        }
        $languageAspect = $context->getAspect('language');

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(AnchorField::TABLE);
        $queryBuilder->setRestrictions(GeneralUtility::makeInstance(FrontendRestrictionContainer::class, $context));
        $row = $queryBuilder->select('*')
            ->from(AnchorField::TABLE)
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, \TYPO3\CMS\Core\Database\Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchAssociative();
        if (!is_array($row)) {
            return null;
        }

        $pageRepository = GeneralUtility::makeInstance(PageRepository::class, $context);
        $pageRepository->versionOL(AnchorField::TABLE, $row);
        if (!is_array($row)) {
            return null;
        }
        if ((int)($row['sys_language_uid'] ?? 0) === 0 && $languageAspect instanceof LanguageAspect && $languageAspect->getContentId() > 0) {
            $row = $pageRepository->getLanguageOverlay(AnchorField::TABLE, $row, $languageAspect);
            if (!is_array($row)) {
                return null;
            }
        }
        $anchor = trim((string)($row[AnchorField::NAME] ?? ''));
        return $anchor !== '' ? $anchor : null;
    }

    private function createLanguageAspect(int $languageId, ?ServerRequestInterface $request): LanguageAspect
    {
        $site = $request?->getAttribute('site');
        if ($site instanceof Site) {
            try {
                return LanguageAspectFactory::createFromSiteLanguage($site->getLanguageById($languageId));
            } catch (\InvalidArgumentException) {
            }
        }
        return new LanguageAspect($languageId, $languageId, LanguageAspect::OVERLAYS_MIXED);
    }
}
