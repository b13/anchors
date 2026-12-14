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
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Utility\MathUtility;

/**
 * Pages with a link that was rewritten to a readable anchor are cached with
 * the tag "tx_anchors_<uid>" of the linked element. The tag is flushed when
 * something changes that the link depends on: the anchor, whether and where
 * the element is shown, and its translations. Other changes to the element,
 * like a corrected typo, leave the linking pages in the cache.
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
     * Whatever these do to an element, links to it have to be looked at again.
     */
    private const RELEVANT_COMMANDS = ['move', 'delete', 'undelete', 'localize', 'copyToLanguage', 'version'];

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

    public static function tagFor(int $uid): string
    {
        return 'tx_anchors_' . $uid;
    }

    /**
     * @param array<string, mixed> $fieldArray
     */
    public function processDatamap_afterDatabaseOperations(string $status, string $table, string|int $id, array $fieldArray, DataHandler $dataHandler): void
    {
        if ($table !== AnchorField::TABLE || array_intersect_key($fieldArray, self::RELEVANT_FIELDS) === []) {
            return;
        }
        $uid = MathUtility::canBeInterpretedAsInteger($id) ? (int)$id : (int)($dataHandler->substNEWwithIDs[$id] ?? 0);
        $this->collect($uid, $dataHandler);
    }

    public function processDatamap_afterAllOperations(DataHandler $dataHandler): void
    {
        $this->flush($dataHandler);
    }

    public function processCmdmap_postProcess(string $command, string $table, string|int $id, mixed $value, DataHandler $dataHandler): void
    {
        if ($table === AnchorField::TABLE && in_array($command, self::RELEVANT_COMMANDS, true)) {
            $this->collect((int)$id, $dataHandler);
        }
    }

    public function processCmdmap_afterFinish(DataHandler $dataHandler): void
    {
        $this->flush($dataHandler);
    }

    /**
     * Links carry the uid of the default language element or of a
     * translation, and they are resolved through both. In a workspace the
     * change is made to a version of the element the links point to.
     */
    private function collect(int $uid, DataHandler $dataHandler): void
    {
        if ($uid <= 0) {
            return;
        }
        $tags = $this->tags[$dataHandler] ?? [];
        $tags[self::tagFor($uid)] = true;
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(AnchorField::TABLE);
        $queryBuilder->getRestrictions()->removeAll();
        $row = $queryBuilder->select('l18n_parent', 't3ver_oid')
            ->from(AnchorField::TABLE)
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchAssociative();
        if (is_array($row)) {
            foreach (['l18n_parent', 't3ver_oid'] as $field) {
                if ((int)$row[$field] > 0) {
                    $tags[self::tagFor((int)$row[$field])] = true;
                }
            }
        }
        $this->tags[$dataHandler] = $tags;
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
