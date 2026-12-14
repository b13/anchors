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
use TYPO3\CMS\Core\Database\ConnectionPool;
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
 * workspace), it looks like a default id ("c123"), or it is reserved.
 *
 * The value is saved as entered. Nothing is renamed behind the editor's back.
 */
final class DuplicateAnchorWarning
{
    private const LLL = 'LLL:EXT:anchors/Resources/Private/Language/locallang.xlf:';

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
        if ($table !== AnchorField::TABLE || !array_key_exists(AnchorField::NAME, $fieldArray)) {
            return;
        }
        $uid = MathUtility::canBeInterpretedAsInteger($id) ? (int)$id : (int)($dataHandler->substNEWwithIDs[$id] ?? 0);
        if ($uid <= 0) {
            return;
        }
        $record = $this->fetchRecord($uid);
        $anchor = (string)($record[AnchorField::NAME] ?? '');
        if ($record === null || $anchor === '') {
            return;
        }
        $workspaceId = (int)$record['t3ver_wsid'];
        $liveUid = (int)$record['t3ver_oid'] > 0 ? (int)$record['t3ver_oid'] : $uid;
        $languageId = (int)$record['sys_language_uid'];

        $messages = [];
        if ($this->normalizer->isDefaultId($anchor)) {
            $messages[] = sprintf($this->translate('warning.defaultId'), $anchor);
        }
        if (AnchorsConfiguration::fromExtensionConfiguration($this->extensionConfiguration)->isReserved($anchor)) {
            $messages[] = sprintf($this->translate('warning.reserved'), $anchor);
        }
        foreach ($this->conflictFinder->find((int)$record['pid'], $languageId, $workspaceId, $anchor, [$uid, $liveUid]) as $conflict) {
            $header = trim((string)$conflict['header']);
            $messages[] = sprintf(
                $this->translate('warning.duplicate'),
                $anchor,
                $header !== '' ? $header : $this->translate('warning.noHeader'),
                (int)$conflict['uid']
            );
        }
        $reported = $this->reported[$dataHandler] ?? [];
        foreach ($messages as $message) {
            if (isset($reported[$message])) {
                continue;
            }
            $reported[$message] = true;
            $this->report($message, $liveUid, (int)$record['pid'], $dataHandler);
        }
        $this->reported[$dataHandler] = $reported;
    }

    /**
     * Flash messages are stored in the user session, which only exists in a
     * backend web request. Console commands, the scheduler and imports get a
     * log entry instead. It is a plain message, so it does not count as an
     * error of the DataHandler run.
     */
    private function report(string $message, int $uid, int $pid, DataHandler $dataHandler): void
    {
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        if (!Environment::isCli() && $request instanceof ServerRequestInterface && ApplicationType::fromRequest($request)->isBackend()) {
            $this->flashMessageService->getMessageQueueByIdentifier()->enqueue(
                new FlashMessage($message, $this->translate('warning.title'), ContextualFeedbackSeverity::WARNING, true)
            );
            return;
        }
        $dataHandler->log(AnchorField::TABLE, $uid, DatabaseAction::CHECK, null, SystemLogErrorClassification::MESSAGE, $message, null, [], $pid);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchRecord(int $uid): ?array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(AnchorField::TABLE);
        $queryBuilder->getRestrictions()->removeAll();
        $row = $queryBuilder->select('uid', 'pid', 'sys_language_uid', 't3ver_wsid', 't3ver_oid', 'deleted', AnchorField::NAME)
            ->from(AnchorField::TABLE)
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, \TYPO3\CMS\Core\Database\Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchAssociative();
        return is_array($row) && (int)$row['deleted'] === 0 ? $row : null;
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
