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

use B13\Anchors\Configuration\AnchorsConfiguration;
use B13\Anchors\Configuration\ShowitemInserter;
use B13\Anchors\Service\AnchorField;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Configuration\Event\AfterTcaCompilationEvent;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Adds the anchor field to every content type, after all TCA overrides of all
 * extensions ran. This way content types of other extensions (containers,
 * plugins, Content Blocks) get the field too, independent of loading order.
 */
#[AsEventListener('b13-anchors/add-anchor-field')]
final class AddAnchorFieldToContentTypes
{
    public function __construct(
        private readonly ExtensionConfiguration $extensionConfiguration,
    ) {
    }

    public function __invoke(AfterTcaCompilationEvent $event): void
    {
        $tca = $event->getTca();
        if (!isset($tca[AnchorField::TABLE]['columns'][AnchorField::NAME])) {
            return;
        }
        $configuration = AnchorsConfiguration::fromExtensionConfiguration($this->extensionConfiguration);
        foreach ($tca[AnchorField::TABLE]['types'] ?? [] as $type => $typeConfiguration) {
            $showitem = (string)($typeConfiguration['showitem'] ?? '');
            if ($showitem === ''
                || !$configuration->isEnabledForType((string)$type)
                || $this->containsField($showitem, $tca[AnchorField::TABLE]['palettes'] ?? [])
            ) {
                continue;
            }
            $tca[AnchorField::TABLE]['types'][$type]['showitem'] = ShowitemInserter::insert($showitem, AnchorField::NAME);
        }
        $event->setTca($tca);
    }

    /**
     * The field counts as present if the type lists it directly or in one of
     * its palettes. FormEngine would render it twice otherwise.
     *
     * @param array<string, mixed> $palettes
     */
    private function containsField(string $showitem, array $palettes): bool
    {
        foreach (GeneralUtility::trimExplode(',', $showitem, true) as $item) {
            $parts = GeneralUtility::trimExplode(';', $item);
            if ($parts[0] === AnchorField::NAME) {
                return true;
            }
            if ($parts[0] !== '--palette--') {
                continue;
            }
            $paletteShowitem = (string)($palettes[$parts[2] ?? '']['showitem'] ?? '');
            foreach (GeneralUtility::trimExplode(',', $paletteShowitem, true) as $paletteItem) {
                if (GeneralUtility::trimExplode(';', $paletteItem)[0] === AnchorField::NAME) {
                    return true;
                }
            }
        }
        return false;
    }
}
