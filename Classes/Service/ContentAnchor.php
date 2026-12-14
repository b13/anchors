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

/**
 * The anchor of one rendered content element.
 *
 * $id is what goes into the element's id attribute: the readable anchor if an
 * editor set one, otherwise "c" + uid as TYPO3 renders it.
 * $aliases are the remaining "c" + uid ids (default language uid and the uid of
 * the translation) that keep existing links working.
 */
final class ContentAnchor
{
    /**
     * @param list<string> $aliases
     */
    public function __construct(
        public readonly string $id,
        public readonly array $aliases,
        public readonly bool $isCustom,
    ) {
    }

    /**
     * @param array<string, mixed> $row tt_content row, language overlay already applied
     */
    public static function fromRow(array $row, ?int $localizedUid = null): self
    {
        $uid = (int)($row['uid'] ?? 0);
        $localizedUid ??= isset($row['_LOCALIZED_UID']) ? (int)$row['_LOCALIZED_UID'] : null;
        $defaultIds = ['c' . $uid];
        if ($localizedUid !== null && $localizedUid > 0 && $localizedUid !== $uid) {
            $defaultIds[] = 'c' . $localizedUid;
        }
        $custom = trim((string)($row[AnchorField::NAME] ?? ''));
        if ($custom !== '') {
            // A readable anchor equal to the own default id must not be rendered twice.
            return new self($custom, array_values(array_diff($defaultIds, [$custom])), true);
        }
        return new self(array_shift($defaultIds), $defaultIds, false);
    }
}
