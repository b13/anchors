<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "anchors" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\Anchors\Hooks;

use B13\Anchors\Service\AnchorField;
use B13\Anchors\Service\LinkCacheTag;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Utility\MathUtility;

/**
 * Pages with a link that was rewritten to a readable anchor are cached with
 * the tag "tx_anchors_<uid>" of the linked element. The tag is flushed when
 * something changes that the link depends on: the anchor, whether and where
 * the element is shown, and its translations. Other changes to the element,
 * like a corrected typo, leave the linking pages in the cache.
 *
 * The page the element is on counts as well: whether it is translated, and
 * which translations are visible, decide on the language of the anchor.
 *
 * The page cache only holds live pages. Changes in a workspace are left
 * alone until they are published.
 */
final class FlushLinkingPages
{
    /**
     * The anchor and everything that decides whether the frontend shows the element.
     */
    private const RELEVANT_FIELDS = [
        AnchorField::NAME => true,
        'hidden' => true,
        'starttime' => true,
        'endtime' => true,
        'fe_group' => true,
        'pid' => true,
        'sys_language_uid' => true,
        'l18n_parent' => true,
    ];

    /**
     * Fields of the target page that decide on the language its content is shown in.
     */
    private const RELEVANT_PAGE_FIELDS = [
        'hidden' => true,
        'starttime' => true,
        'endtime' => true,
        'fe_group' => true,
        'l18n_cfg' => true,
        'sys_language_uid' => true,
        'l10n_parent' => true,
    ];

    /**
     * Whatever these do to an element, links to it have to be looked at again.
     */
    private const RELEVANT_COMMANDS = ['move', 'delete', 'undelete', 'localize', 'copyToLanguage'];

    /**
     * Whatever these do to a page, links to its content have to be looked at again.
     */
    private const RELEVANT_PAGE_COMMANDS = ['delete', 'undelete', 'localize'];

    /**
     * Actions of the "version" command that bring a workspace version live.
     */
    private const PUBLISH_ACTIONS = ['swap', 'publish'];

    /**
     * Tags to flush, per DataHandler run. This hook is a shared service,
     * so the state must not outlive the run.
     *
     * @var \WeakMap<DataHandler, array<string, true>>
     */
    private \WeakMap $tags;

    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly CacheManager $cacheManager,
    ) {
        $this->tags = new \WeakMap();
    }

    /**
     * @param array<string, mixed> $fieldArray
     */
    public function processDatamap_afterDatabaseOperations(string $status, string $table, string|int $id, array $fieldArray, DataHandler $dataHandler): void
    {
        if ($this->isInWorkspace($dataHandler)) {
            return;
        }
        $uid = MathUtility::canBeInterpretedAsInteger($id) ? (int)$id : (int)($dataHandler->substNEWwithIDs[$id] ?? 0);
        if ($table === AnchorField::TABLE && array_intersect_key($fieldArray, self::RELEVANT_FIELDS) !== []) {
            $this->collect($uid, $dataHandler);
        } elseif ($table === 'pages' && array_intersect_key($fieldArray, self::RELEVANT_PAGE_FIELDS) !== []) {
            $this->collectPage($uid, $dataHandler);
        }
    }

    public function processDatamap_afterAllOperations(DataHandler $dataHandler): void
    {
        $this->flush($dataHandler);
    }

    public function processCmdmap_postProcess(string $command, string $table, string|int $id, mixed $value, DataHandler $dataHandler): void
    {
        if ($table === AnchorField::TABLE) {
            $commands = self::RELEVANT_COMMANDS;
        } elseif ($table === 'pages') {
            $commands = self::RELEVANT_PAGE_COMMANDS;
        } else {
            return;
        }
        if ($command === 'version') {
            // The uid is the one of the live record, which now has the content of the version.
            $isRelevant = is_array($value) && in_array($value['action'] ?? '', self::PUBLISH_ACTIONS, true);
        } else {
            // In a workspace these commands only create or change versions.
            $isRelevant = !$this->isInWorkspace($dataHandler) && in_array($command, $commands, true);
        }
        if (!$isRelevant) {
            return;
        }
        if ($table === 'pages') {
            $this->collectPage((int)$id, $dataHandler);
        } else {
            $this->collect((int)$id, $dataHandler);
        }
    }

    /**
     * Subpages are deleted along with their parent page, without a command of
     * their own. This runs before the page is deleted, in live as well as
     * when a deletion is published.
     *
     * @param array<string, mixed> $recordToDelete
     */
    public function processCmdmap_deleteAction(string $table, int $uid, array $recordToDelete, bool $recordWasDeleted, DataHandler $dataHandler): void
    {
        if ($table !== 'pages' || (int)($recordToDelete['l10n_parent'] ?? 0) > 0 || $this->isInWorkspace($dataHandler)) {
            return;
        }
        foreach ($this->subpagesOf($uid) as $subpage) {
            $this->addTag(LinkCacheTag::forPage($subpage), $dataHandler);
        }
    }

    public function processCmdmap_afterFinish(DataHandler $dataHandler): void
    {
        $this->flush($dataHandler);
    }

    /**
     * Links carry the uid of the default language element or of a
     * translation, and they are resolved through both.
     */
    private function collect(int $uid, DataHandler $dataHandler): void
    {
        if ($uid <= 0) {
            return;
        }
        $this->addTag(LinkCacheTag::forElement($uid), $dataHandler);
        $l18nParent = $this->parentOf(AnchorField::TABLE, 'l18n_parent', $uid);
        if ($l18nParent > 0) {
            $this->addTag(LinkCacheTag::forElement($l18nParent), $dataHandler);
        }
    }

    /**
     * Links are tagged with the default language uid of the page.
     */
    private function collectPage(int $uid, DataHandler $dataHandler): void
    {
        if ($uid > 0) {
            $this->addTag(LinkCacheTag::forPage($this->parentOf('pages', 'l10n_parent', $uid) ?: $uid), $dataHandler);
        }
    }

    private function addTag(string $tag, DataHandler $dataHandler): void
    {
        $tags = $this->tags[$dataHandler] ?? [];
        $tags[$tag] = true;
        $this->tags[$dataHandler] = $tags;
    }

    private function parentOf(string $table, string $field, int $uid): int
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();
        return (int)$queryBuilder->select($field)
            ->from($table)
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchOne();
    }

    /**
     * @return list<int> default language uids of all live pages below the page
     */
    private function subpagesOf(int $uid): array
    {
        $subpages = [];
        $parents = [$uid];
        while ($parents !== []) {
            $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
            $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
            $parents = array_map(intval(...), $queryBuilder->select('uid')
                ->from('pages')
                ->where(
                    $queryBuilder->expr()->in('pid', $queryBuilder->quoteArrayBasedValueListToIntegerList($parents)),
                    $queryBuilder->expr()->eq('sys_language_uid', 0),
                    $queryBuilder->expr()->eq('t3ver_wsid', 0)
                )
                ->executeQuery()
                ->fetchFirstColumn());
            array_push($subpages, ...$parents);
        }
        return $subpages;
    }

    private function isInWorkspace(DataHandler $dataHandler): bool
    {
        return (int)$dataHandler->BE_USER->workspace > 0;
    }

    private function flush(DataHandler $dataHandler): void
    {
        $tags = array_keys($this->tags[$dataHandler] ?? []);
        if ($tags === []) {
            return;
        }
        unset($this->tags[$dataHandler]);
        $this->cacheManager->flushCachesInGroupByTags('pages', $tags);
    }
}
