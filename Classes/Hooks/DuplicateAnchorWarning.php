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

use B13\Anchors\Configuration\AnchorsConfiguration;
use B13\Anchors\Service\AnchorConflictFinder;
use B13\Anchors\Service\AnchorField;
use B13\Anchors\Service\AnchorNormalizer;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Http\ApplicationType;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\SysLog\Action\Database as DatabaseAction;
use TYPO3\CMS\Core\SysLog\Error as SystemLogErrorClassification;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\MathUtility;

/**
 * Warns the editor after saving when the anchor cannot work as intended:
 * another element on the page already uses it (same language, same
 * workspace), it looks like a default id ("c123"), it is a plain number,
 * it is reserved, or nothing usable was left of the input.
 *
 * The value is saved as entered. Nothing is renamed behind the editor's back.
 */
final class DuplicateAnchorWarning
{
    private const LLL = 'LLL:EXT:anchors/Resources/Private/Language/locallang.xlf:';

    /**
     * A change of one of these fields can create a duplicate.
     */
    private const RELEVANT_FIELDS = [AnchorField::NAME => true, 'pid' => true, 'sys_language_uid' => true];

    /**
     * Messages already reported, per DataHandler run. This hook is a shared
     * service, so the state must not outlive the run.
     *
     * @var \WeakMap<DataHandler, array<string, true>>
     */
    private \WeakMap $reported;

    public function __construct(
        private readonly AnchorConflictFinder $conflictFinder,
        private readonly AnchorNormalizer $normalizer,
        private readonly ConnectionPool $connectionPool,
        private readonly FlashMessageService $flashMessageService,
        private readonly ExtensionConfiguration $extensionConfiguration,
        private readonly LanguageServiceFactory $languageServiceFactory,
    ) {
        $this->reported = new \WeakMap();
    }

    /**
     * @param array<string, mixed> $fieldArray
     */
    public function processDatamap_afterDatabaseOperations(string $status, string $table, string|int $id, array $fieldArray, DataHandler $dataHandler): void
    {
        if ($table !== AnchorField::TABLE) {
            return;
        }
        $isRelevantChange = array_intersect_key($fieldArray, self::RELEVANT_FIELDS) !== [];
        if (!$isRelevantChange && !$this->hasSubmittedAnchor($dataHandler)) {
            // Most saves have nothing to do with anchors, imports in particular: no query for those.
            return;
        }
        $uid = MathUtility::canBeInterpretedAsInteger($id) ? (int)$id : (int)($dataHandler->substNEWwithIDs[$id] ?? 0);
        $record = $this->fetchRecord($uid, (int)$dataHandler->BE_USER->workspace);
        if ($record === null) {
            return;
        }
        // In a workspace $id is the uid of the version, the submitted data is keyed by the live uid.
        $submitted = $dataHandler->datamap[$table][$id][AnchorField::NAME]
            ?? $dataHandler->datamap[$table][(int)$record['t3ver_oid']][AnchorField::NAME]
            ?? '';
        $submitted = is_scalar($submitted) ? trim((string)$submitted) : '';
        if ((string)$record[AnchorField::NAME] === '' && $submitted !== '') {
            // Nothing usable was left of the input. Say so instead of silently saving an empty anchor.
            $this->report([sprintf($this->translate('warning.empty'), $submitted)], $record, $dataHandler);
        } elseif ($isRelevantChange) {
            $this->report($this->findProblems($record), $record, $dataHandler);
        }
    }

    /**
     * Moving and restoring an element can create a duplicate without the
     * anchor being part of the submitted data.
     */
    public function processCmdmap_postProcess(string $command, string $table, string|int $id, mixed $value, DataHandler $dataHandler, mixed $pasteUpdate = false): void
    {
        if ($table !== AnchorField::TABLE || !in_array($command, ['move', 'undelete'], true)) {
            return;
        }
        if (is_array($pasteUpdate) && array_intersect_key($pasteUpdate, self::RELEVANT_FIELDS) !== []) {
            // Pasting into another language: the element is checked when these fields are saved.
            return;
        }
        $record = $this->fetchRecord((int)$id, (int)$dataHandler->BE_USER->workspace);
        if ($record !== null) {
            // The anchor itself did not change, so only a duplicate on the new page is news to the editor.
            $this->report($this->findProblems($record, true), $record, $dataHandler);
        }
    }

    /**
     * Whether any content element of this run was submitted with a non-empty anchor.
     */
    private function hasSubmittedAnchor(DataHandler $dataHandler): bool
    {
        foreach (array_column($dataHandler->datamap[AnchorField::TABLE] ?? [], AnchorField::NAME) as $submitted) {
            if (is_scalar($submitted) && trim((string)$submitted) !== '') {
                return true;
            }
        }
        return false;
    }

    /**
     * @param array<string, mixed> $record
     * @return list<string>
     */
    private function findProblems(array $record, bool $duplicatesOnly = false): array
    {
        $anchor = (string)$record[AnchorField::NAME];
        if ($anchor === '') {
            return [];
        }
        $uid = (int)$record['uid'];
        $workspaceId = (int)$record['t3ver_wsid'];
        $liveUid = (int)$record['t3ver_oid'] > 0 ? (int)$record['t3ver_oid'] : $uid;
        $languageId = (int)$record['sys_language_uid'];

        $messages = [];
        if (!$duplicatesOnly && $this->normalizer->isDefaultId($anchor)) {
            $messages[] = sprintf($this->translate('warning.defaultId'), $anchor);
        }
        if (!$duplicatesOnly && MathUtility::canBeInterpretedAsInteger($anchor)) {
            // typolink reads an integer fragment as a content element uid and links to "#c<uid>".
            $messages[] = sprintf($this->translate('warning.numeric'), $anchor);
        }
        if (!$duplicatesOnly && AnchorsConfiguration::fromExtensionConfiguration($this->extensionConfiguration)->isReserved($anchor)) {
            $messages[] = sprintf($this->translate('warning.reserved'), $anchor);
        }
        foreach ($this->conflictFinder->find((int)$record['pid'], $languageId, $workspaceId, $anchor, [$uid, $liveUid]) as $conflict) {
            $header = trim((string)$conflict['header']);
            $messages[] = sprintf(
                $this->translate('warning.duplicate'),
                $anchor,
                $header !== '' ? $header : $this->translate('warning.noHeader'),
                // The uid the editor knows, not the one of the workspace version.
                (int)$conflict['t3ver_oid'] ?: (int)$conflict['uid']
            );
        }
        return $messages;
    }

    /**
     * Flash messages are stored in the user session, which only exists in a
     * backend web request. Console commands, the scheduler and imports get a
     * log entry instead. It is a plain message, so it does not count as an
     * error of the DataHandler run.
     *
     * @param list<string> $messages
     * @param array<string, mixed> $record
     */
    private function report(array $messages, array $record, DataHandler $dataHandler): void
    {
        $reported = $this->reported[$dataHandler] ?? [];
        $messages = array_diff($messages, array_keys($reported));
        if ($messages === []) {
            return;
        }
        $this->reported[$dataHandler] = $reported + array_fill_keys($messages, true);
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        $isBackendWebRequest = !Environment::isCli() && $request instanceof ServerRequestInterface && ApplicationType::fromRequest($request)->isBackend();
        foreach ($messages as $message) {
            if ($isBackendWebRequest) {
                $this->flashMessageService->getMessageQueueByIdentifier()->enqueue(
                    new FlashMessage($message, $this->translate('warning.title'), ContextualFeedbackSeverity::WARNING, true)
                );
            } else {
                $dataHandler->log(
                    AnchorField::TABLE,
                    (int)$record['t3ver_oid'] ?: (int)$record['uid'],
                    DatabaseAction::CHECK,
                    null,
                    SystemLogErrorClassification::MESSAGE,
                    // The log treats the text as a format string.
                    str_replace('%', '%%', $message),
                    null,
                    [],
                    (int)$record['pid']
                );
            }
        }
    }

    /**
     * The record as the editor sees it: in a workspace the workspace version, if there is one.
     *
     * @return array<string, mixed>|null
     */
    private function fetchRecord(int $uid, int $workspaceId): ?array
    {
        if ($uid <= 0) {
            return null;
        }
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(AnchorField::TABLE);
        $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $queryBuilder->select('uid', 'pid', 'sys_language_uid', 't3ver_wsid', 't3ver_oid', AnchorField::NAME)
            ->from(AnchorField::TABLE)
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)));
        if ($workspaceId > 0) {
            $queryBuilder->orWhere($queryBuilder->expr()->and(
                $queryBuilder->expr()->eq('t3ver_oid', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('t3ver_wsid', $queryBuilder->createNamedParameter($workspaceId, Connection::PARAM_INT))
            ))->orderBy('t3ver_wsid', 'DESC');
        }
        $row = $queryBuilder->setMaxResults(1)->executeQuery()->fetchAssociative();
        return is_array($row) ? $row : null;
    }

    private function translate(string $key): string
    {
        $languageService = $GLOBALS['LANG'] ?? null;
        if (!$languageService instanceof LanguageService) {
            $languageService = isset($GLOBALS['BE_USER'])
                ? $this->languageServiceFactory->createFromUserPreferences($GLOBALS['BE_USER'])
                : $this->languageServiceFactory->create('default');
        }
        return $languageService->sL(self::LLL . $key);
    }
}
