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
                || preg_match('/(^|[\s,])' . AnchorField::NAME . '([;,\s]|$)/', $showitem) === 1
            ) {
                continue;
            }
            $tca[AnchorField::TABLE]['types'][$type]['showitem'] = ShowitemInserter::insert($showitem, AnchorField::NAME);
        }
        $event->setTca($tca);
    }
}
