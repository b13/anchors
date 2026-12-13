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

use B13\Anchors\Service\AnchorField;
use B13\Anchors\Service\ContentAnchor;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Domain\Event\RecordCreationEvent;

/**
 * Makes {record.anchor} and {record.anchorAliases} available on every
 * tt_content record object, so templates do not have to know about the field.
 *
 * record.uid stays what it is: an integer that TYPO3 needs for edit links,
 * relations, workspaces and cache tags.
 */
#[AsEventListener('b13-anchors/add-anchor-to-record')]
final class AddAnchorToRecord
{
    public function __invoke(RecordCreationEvent $event): void
    {
        $rawRecord = $event->getRawRecord();
        if ($rawRecord->getMainType() !== AnchorField::TABLE) {
            return;
        }
        $anchor = ContentAnchor::fromRow(
            $rawRecord->toArray(),
            $rawRecord->getComputedProperties()->getLocalizedUid()
        );
        if (!$event->hasProperty('anchor')) {
            $event->setProperty('anchor', $anchor->id);
        }
        if (!$event->hasProperty('anchorAliases')) {
            $event->setProperty('anchorAliases', $anchor->aliases);
        }
    }
}
