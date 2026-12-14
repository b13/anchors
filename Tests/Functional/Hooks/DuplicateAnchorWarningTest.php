<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "anchors" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\Anchors\Tests\Functional\Hooks;

use B13\Anchors\Tests\Functional\SiteTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Authentication\CommandLineUserAuthentication;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class DuplicateAnchorWarningTest extends FunctionalTestCase
{
    use SiteTrait;

    protected array $coreExtensionsToLoad = ['workspaces'];

    protected array $testExtensionsToLoad = ['b13/anchors'];

    protected array $configurationToUseInTestInstance = [
        'EXTENSIONS' => [
            'anchors' => [
                'enabledTypes' => '',
                'disabledTypes' => 'div',
                'reservedAnchors' => 'main,footer',
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/tt_content.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/sys_workspace.csv');
        $this->writeSiteConfiguration();
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $this->simulateBackendWebRequest();
        $this->flashMessages(true);
    }

    #[Test]
    public function commandLineUserGetsLogEntryInsteadOfFlashMessage(): void
    {
        $this->simulateCommandLine();
        $GLOBALS['BE_USER'] = GeneralUtility::makeInstance(CommandLineUserAuthentication::class);
        $GLOBALS['BE_USER']->authenticate();

        $this->save(['tt_content' => [21 => ['tx_anchors_anchor' => 'faq']]]);

        self::assertSame('faq', $this->anchorOf(21));
        self::assertSame([], $this->flashMessages());
        $logEntries = $this->logEntries();
        self::assertCount(1, $logEntries);
        self::assertStringContainsString('#faq', $logEntries[0]);
    }

    #[Test]
    public function backendUserOnCommandLineGetsLogEntryInsteadOfFlashMessage(): void
    {
        $this->simulateCommandLine();

        $this->save(['tt_content' => [21 => ['tx_anchors_anchor' => 'faq']]]);

        self::assertSame([], $this->flashMessages());
        self::assertCount(1, $this->logEntries());
    }

    #[Test]
    public function logEntryKeepsPercentSignsOfTheMessage(): void
    {
        $this->simulateCommandLine();
        $this->save(['tt_content' => [20 => ['header' => '100% %s sure']]]);

        $this->save(['tt_content' => [21 => ['tx_anchors_anchor' => 'faq']]]);

        $logEntries = $this->logEntries();
        self::assertCount(1, $logEntries);
        // The log module renders the text as a format string.
        self::assertStringContainsString('"100% %s sure"', sprintf($logEntries[0]));
    }

    #[Test]
    public function valueIsNormalizedOnSave(): void
    {
        $this->save(['tt_content' => [21 => ['tx_anchors_anchor' => 'Über uns!']]]);

        self::assertSame('ueber-uns', $this->anchorOf(21));
    }

    public static function unusableValuesProvider(): \Generator
    {
        yield 'only symbols' => ['!!!'];
        yield 'no latin transliteration' => ['日本語'];
        yield 'markup characters' => ['<&>'];
    }

    #[Test]
    #[DataProvider('unusableValuesProvider')]
    public function valueWithoutUsableCharactersWarns(string $value): void
    {
        $this->save(['tt_content' => [21 => ['tx_anchors_anchor' => $value]]]);

        self::assertSame('', $this->anchorOf(21));
        $messages = $this->flashMessages(true);
        self::assertCount(1, $messages);
        self::assertStringContainsString('"' . $value . '"', $messages[0]);
        self::assertStringContainsString('saved empty', $messages[0]);

        // Same input again on the now empty field: nothing changes in the database, the hint is still due.
        $this->save(['tt_content' => [21 => ['tx_anchors_anchor' => $value]]]);
        self::assertCount(1, $this->flashMessages());
    }

    #[Test]
    public function valueWithoutUsableCharactersWarnsForNewRecordAndInWorkspace(): void
    {
        $this->save(['tt_content' => ['NEW1' => ['pid' => 3, 'CType' => 'text', 'header' => 'New', 'tx_anchors_anchor' => '???']]]);
        self::assertCount(1, $this->flashMessages(true));

        $GLOBALS['BE_USER']->setWorkspace(1);
        $this->save(['tt_content' => [21 => ['tx_anchors_anchor' => '???']]]);
        self::assertCount(1, $this->flashMessages());
    }

    #[Test]
    public function clearingTheAnchorDoesNotWarn(): void
    {
        $this->save(['tt_content' => [21 => ['tx_anchors_anchor' => '  ']]]);

        self::assertSame('', $this->anchorOf(21));
        self::assertSame([], $this->flashMessages());
    }

    #[Test]
    public function duplicateInSameLanguageWarns(): void
    {
        $this->save(['tt_content' => [21 => ['tx_anchors_anchor' => 'faq']]]);

        $messages = $this->flashMessages();
        self::assertCount(1, $messages);
        self::assertStringContainsString('#faq', $messages[0]);
        self::assertStringContainsString('[20]', $messages[0]);
        // Saved as entered, nothing renamed.
        self::assertSame('faq', $this->anchorOf(21));
    }

    #[Test]
    public function sameWarningIsShownAgainInLaterRun(): void
    {
        $this->save(['tt_content' => [21 => ['tx_anchors_anchor' => 'faq']]]);
        self::assertCount(1, $this->flashMessages(true));
        $this->save(['tt_content' => [21 => ['tx_anchors_anchor' => 'faq-2']]]);
        self::assertSame([], $this->flashMessages(true));

        $this->save(['tt_content' => [21 => ['tx_anchors_anchor' => 'faq']]]);

        self::assertCount(1, $this->flashMessages());
    }

    #[Test]
    public function synchronizedTranslationDoesNotRepeatTheWarning(): void
    {
        // Record 11 is the translation of 10 and follows its parent.
        $this->save(['tt_content' => [10 => ['tx_anchors_anchor' => 'footer']]]);

        self::assertSame('footer', $this->anchorOf(11));
        self::assertCount(1, $this->flashMessages());
    }

    #[Test]
    public function sameAnchorInOtherLanguageDoesNotWarn(): void
    {
        $this->save(['tt_content' => [22 => ['tx_anchors_anchor' => 'faq']]]);

        self::assertSame([], $this->flashMessages());
    }

    #[Test]
    public function elementForAllLanguagesCollidesWithEveryLanguage(): void
    {
        $this->save(['tt_content' => [23 => ['tx_anchors_anchor' => 'faq']]]);

        self::assertCount(1, $this->flashMessages());
    }

    #[Test]
    public function sameAnchorOnOtherPageDoesNotWarn(): void
    {
        $this->save(['tt_content' => [14 => ['tx_anchors_anchor' => 'faq']]]);

        self::assertSame([], $this->flashMessages());
    }

    #[Test]
    public function defaultIdWarns(): void
    {
        $this->save(['tt_content' => [21 => ['tx_anchors_anchor' => 'c99']]]);

        $messages = $this->flashMessages();
        self::assertCount(1, $messages);
        self::assertStringContainsString('"#c99" looks like the default anchor', $messages[0]);
        self::assertSame('c99', $this->anchorOf(21));
    }

    #[Test]
    public function reservedIdWarns(): void
    {
        $this->save(['tt_content' => [21 => ['tx_anchors_anchor' => 'footer']]]);

        $messages = $this->flashMessages();
        self::assertCount(1, $messages);
        self::assertStringContainsString('"#footer" is reserved', $messages[0]);
        self::assertSame('footer', $this->anchorOf(21));
    }

    #[Test]
    public function numericAnchorWarnsAndIsKept(): void
    {
        $this->save(['tt_content' => [21 => ['tx_anchors_anchor' => '2024']]]);

        $messages = $this->flashMessages();
        self::assertCount(1, $messages);
        self::assertStringContainsString('"#2024" consists of digits only', $messages[0]);
        self::assertStringContainsString('"#c2024"', $messages[0]);
        self::assertSame('2024', $this->anchorOf(21));
    }

    #[Test]
    public function anchorWithLeadingDigitsDoesNotWarn(): void
    {
        $this->save(['tt_content' => [21 => ['tx_anchors_anchor' => '2024-review']]]);

        self::assertSame('2024-review', $this->anchorOf(21));
        self::assertSame([], $this->flashMessages());
    }

    #[Test]
    public function newRecordIsChecked(): void
    {
        $this->save(['tt_content' => ['NEW1' => ['pid' => 3, 'CType' => 'text', 'header' => 'New', 'tx_anchors_anchor' => 'faq']]]);

        self::assertCount(1, $this->flashMessages());
    }

    #[Test]
    public function copyingWithinThePageWarns(): void
    {
        $this->command(['tt_content' => [20 => ['copy' => -20]]]);

        $messages = $this->flashMessages();
        self::assertCount(1, $messages);
        self::assertStringContainsString('#faq', $messages[0]);
        self::assertStringContainsString('[20]', $messages[0]);
    }

    #[Test]
    public function copyingToPageWithoutSameAnchorDoesNotWarn(): void
    {
        $this->command(['tt_content' => [20 => ['copy' => 1]]]);

        self::assertSame([], $this->flashMessages());
    }

    #[Test]
    public function movingToPageWithSameAnchorWarns(): void
    {
        $this->save(['tt_content' => [14 => ['tx_anchors_anchor' => 'faq']]]);
        self::assertSame([], $this->flashMessages());

        $this->command(['tt_content' => [14 => ['move' => 3]]]);

        $messages = $this->flashMessages();
        self::assertCount(1, $messages);
        self::assertStringContainsString('#faq', $messages[0]);
        self::assertStringContainsString('[20]', $messages[0]);
    }

    #[Test]
    public function movingWithinThePageDoesNotWarnWithoutDuplicate(): void
    {
        $this->command(['tt_content' => [20 => ['move' => -21]]]);

        self::assertSame([], $this->flashMessages());
    }

    #[Test]
    public function movingDoesNotRepeatWarningsAboutTheAnchorItself(): void
    {
        $this->save(['tt_content' => [21 => ['tx_anchors_anchor' => 'footer']]]);
        self::assertCount(1, $this->flashMessages(true));

        $this->command(['tt_content' => [21 => ['move' => 1]]]);

        self::assertSame([], $this->flashMessages());
    }

    #[Test]
    public function movingToPageWithSameAnchorWarnsInWorkspace(): void
    {
        $this->save(['tt_content' => [14 => ['tx_anchors_anchor' => 'faq']]]);
        $GLOBALS['BE_USER']->setWorkspace(1);

        $this->command(['tt_content' => [14 => ['move' => 3]]]);

        $messages = $this->flashMessages();
        self::assertCount(1, $messages);
        self::assertStringContainsString('[20]', $messages[0]);
    }

    #[Test]
    public function changingTheLanguageToOneWithSameAnchorWarns(): void
    {
        $this->save(['tt_content' => [22 => ['tx_anchors_anchor' => 'faq']]]);
        self::assertSame([], $this->flashMessages());

        $this->save(['tt_content' => [22 => ['sys_language_uid' => 0]]]);

        $messages = $this->flashMessages();
        self::assertCount(1, $messages);
        self::assertStringContainsString('[20]', $messages[0]);
    }

    #[Test]
    public function restoringDeletedElementWithSameAnchorWarns(): void
    {
        $this->command(['tt_content' => [20 => ['delete' => 1]]]);
        $this->save(['tt_content' => [21 => ['tx_anchors_anchor' => 'faq']]]);
        self::assertSame([], $this->flashMessages());

        $this->command(['tt_content' => [20 => ['undelete' => 1]]]);

        $messages = $this->flashMessages();
        self::assertCount(1, $messages);
        self::assertStringContainsString('[21]', $messages[0]);
    }

    #[Test]
    public function duplicateAgainstLiveRecordWarnsInWorkspace(): void
    {
        $GLOBALS['BE_USER']->setWorkspace(1);
        $this->save(['tt_content' => [21 => ['tx_anchors_anchor' => 'faq']]]);

        self::assertCount(1, $this->flashMessages());
    }

    #[Test]
    public function warningNamesTheLiveUidOfWorkspaceVersion(): void
    {
        $GLOBALS['BE_USER']->setWorkspace(1);
        $this->save(['tt_content' => [20 => ['header' => 'FAQ changed']]]);

        $this->save(['tt_content' => [21 => ['tx_anchors_anchor' => 'faq']]]);

        $messages = $this->flashMessages();
        self::assertCount(1, $messages);
        self::assertStringContainsString('"FAQ changed" [20]', $messages[0]);
    }

    #[Test]
    public function workspaceVersionWithOtherAnchorDoesNotCountInWorkspace(): void
    {
        $GLOBALS['BE_USER']->setWorkspace(1);
        $this->save(['tt_content' => [20 => ['tx_anchors_anchor' => 'questions']]]);
        $this->flashMessages(true);

        $this->save(['tt_content' => [21 => ['tx_anchors_anchor' => 'faq']]]);

        self::assertSame([], $this->flashMessages());
    }

    #[Test]
    public function workspaceChangesDoNotCountInLive(): void
    {
        $GLOBALS['BE_USER']->setWorkspace(1);
        $this->save(['tt_content' => [20 => ['tx_anchors_anchor' => 'questions']]]);
        $GLOBALS['BE_USER']->setWorkspace(0);
        $this->flashMessages(true);

        $this->save(['tt_content' => [21 => ['tx_anchors_anchor' => 'faq']]]);

        self::assertCount(1, $this->flashMessages());
    }

    #[Test]
    public function elementDeletedInWorkspaceDoesNotCount(): void
    {
        $GLOBALS['BE_USER']->setWorkspace(1);
        $this->command(['tt_content' => [20 => ['delete' => 1]]]);

        $this->save(['tt_content' => [21 => ['tx_anchors_anchor' => 'faq']]]);

        self::assertSame([], $this->flashMessages());
    }

    #[Test]
    public function translationFollowsTheDefaultLanguage(): void
    {
        // Record 11 is the translation of 10 and has no l10n_state yet: every field follows its parent.
        $this->save(['tt_content' => [10 => ['tx_anchors_anchor' => 'hreflang-new']]]);

        self::assertSame('hreflang-new', $this->anchorOf(11));
    }

    #[Test]
    public function translationWithCustomValueKeepsItsOwnAnchor(): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('tt_content')
            ->update('tt_content', ['tx_anchors_anchor' => 'links-de', 'l10n_state' => '{"tx_anchors_anchor":"custom"}'], ['uid' => 13]);

        $this->save(['tt_content' => [12 => ['tx_anchors_anchor' => 'links']]]);

        self::assertSame('links-de', $this->anchorOf(13));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function save(array $data): void
    {
        $dataHandler = $this->get(DataHandler::class);
        $dataHandler->start($data, []);
        $dataHandler->process_datamap();
        self::assertSame([], $dataHandler->errorLog);
    }

    /**
     * @param array<string, mixed> $commands
     */
    private function command(array $commands): void
    {
        $dataHandler = $this->get(DataHandler::class);
        $dataHandler->start([], $commands);
        $dataHandler->process_cmdmap();
        self::assertSame([], $dataHandler->errorLog);
    }

    /**
     * Functional tests run on the command line. Warnings are only shown as
     * flash messages in a backend web request.
     */
    private function simulateBackendWebRequest(): void
    {
        $this->initializeEnvironment(false);
        $GLOBALS['TYPO3_REQUEST'] = (new ServerRequest('https://example.com/typo3/'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
    }

    private function simulateCommandLine(): void
    {
        $this->initializeEnvironment(true);
        unset($GLOBALS['TYPO3_REQUEST']);
    }

    private function initializeEnvironment(bool $cli): void
    {
        Environment::initialize(
            Environment::getContext(),
            $cli,
            Environment::isComposerMode(),
            Environment::getProjectPath(),
            Environment::getPublicPath(),
            Environment::getVarPath(),
            Environment::getConfigPath(),
            Environment::getCurrentScript(),
            Environment::isWindows() ? 'WINDOWS' : 'UNIX'
        );
    }

    /**
     * @return list<string>
     */
    private function logEntries(): array
    {
        $rows = $this->get(ConnectionPool::class)->getConnectionForTable('sys_log')
            ->select(['details'], 'sys_log', ['tablename' => 'tt_content', 'action' => 5])->fetchAllAssociative();
        return array_map(static fn (array $row): string => (string)$row['details'], $rows);
    }

    private function anchorOf(int $uid): string
    {
        $row = $this->get(ConnectionPool::class)->getConnectionForTable('tt_content')
            ->select(['tx_anchors_anchor'], 'tt_content', ['uid' => $uid])->fetchAssociative();
        return (string)($row['tx_anchors_anchor'] ?? '');
    }

    /**
     * @return list<string>
     */
    private function flashMessages(bool $flush = false): array
    {
        $queue = $this->get(FlashMessageService::class)->getMessageQueueByIdentifier();
        $messages = $flush ? $queue->getAllMessagesAndFlush() : $queue->getAllMessages();
        return array_map(static fn ($message): string => $message->getMessage(), $messages);
    }
}
