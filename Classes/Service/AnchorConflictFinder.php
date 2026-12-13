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

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Versioning\VersionState;

/**
 * Finds other content elements on the same page that use the same anchor in
 * the same language and the same workspace.
 *
 * In a workspace, an element counts with its workspace version if it has one,
 * otherwise with its live version. Elements deleted in the workspace do not count.
 * Elements set to "all languages" (-1) collide with every language.
 */
final class AnchorConflictFinder
{
    public function __construct(
        private readonly ConnectionPool $connectionPool,
    ) {
    }

    /**
     * @param list<int> $ignoreUids the element itself and its live version
     * @return list<array<string, mixed>>
     */
    public function find(int $pid, int $languageId, int $workspaceId, string $anchor, array $ignoreUids): array
    {
        if ($anchor === '') {
            return [];
        }
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(AnchorField::TABLE);
        $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $queryBuilder->select('uid', 'pid', 'header', 'sys_language_uid', 't3ver_wsid', 't3ver_oid', 't3ver_state')
            ->from(AnchorField::TABLE)
            ->where(
                $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($pid, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq(AnchorField::NAME, $queryBuilder->createNamedParameter($anchor)),
                $queryBuilder->expr()->in(
                    't3ver_wsid',
                    $queryBuilder->createNamedParameter(array_unique([0, $workspaceId]), Connection::PARAM_INT_ARRAY)
                )
            )
            ->orderBy('sorting');
        if ($languageId !== -1) {
            $queryBuilder->andWhere($queryBuilder->expr()->in(
                'sys_language_uid',
                $queryBuilder->createNamedParameter(array_unique([$languageId, -1]), Connection::PARAM_INT_ARRAY)
            ));
        }
        $conflicts = [];
        foreach ($queryBuilder->executeQuery()->fetchAllAssociative() as $row) {
            $uid = (int)$row['uid'];
            $liveUid = (int)$row['t3ver_oid'] > 0 ? (int)$row['t3ver_oid'] : $uid;
            if (in_array($uid, $ignoreUids, true) || in_array($liveUid, $ignoreUids, true)) {
                continue;
            }
            if ((int)$row['t3ver_state'] === VersionState::DELETE_PLACEHOLDER->value) {
                continue;
            }
            if ($workspaceId > 0 && (int)$row['t3ver_wsid'] === 0 && $this->hasWorkspaceVersion($uid, $workspaceId)) {
                // The workspace version decides, and it is part of this result if it still uses the anchor.
                continue;
            }
            $conflicts[] = $row;
        }
        return $conflicts;
    }

    private function hasWorkspaceVersion(int $liveUid, int $workspaceId): bool
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(AnchorField::TABLE);
        $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
        return (int)$queryBuilder->count('uid')
            ->from(AnchorField::TABLE)
            ->where(
                $queryBuilder->expr()->eq('t3ver_oid', $queryBuilder->createNamedParameter($liveUid, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('t3ver_wsid', $queryBuilder->createNamedParameter($workspaceId, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchOne() > 0;
    }
}
