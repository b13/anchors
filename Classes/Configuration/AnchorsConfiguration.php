<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "anchors" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\Anchors\Configuration;

use B13\Anchors\Service\AnchorNormalizer;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Extension configuration (Admin Tools > Settings > Extension Configuration).
 */
final class AnchorsConfiguration
{
    /**
     * @param list<string> $enabledTypes empty means every type
     * @param list<string> $disabledTypes
     * @param list<string> $reservedAnchors
     */
    public function __construct(
        public readonly array $enabledTypes = [],
        public readonly array $disabledTypes = [],
        public readonly array $reservedAnchors = [],
    ) {
    }

    public static function fromExtensionConfiguration(ExtensionConfiguration $extensionConfiguration): self
    {
        try {
            $configuration = (array)$extensionConfiguration->get('anchors');
        } catch (\Throwable) {
            $configuration = [];
        }
        return self::fromArray($configuration);
    }

    /**
     * @param array<string, mixed> $configuration
     */
    public static function fromArray(array $configuration): self
    {
        $list = static fn (string $key): array => GeneralUtility::trimExplode(',', (string)($configuration[$key] ?? ''), true);
        $reservedAnchors = $list('reservedAnchors');
        if ($reservedAnchors !== []) {
            // Same form as stored anchors, otherwise "Main Nav" never matches "main-nav".
            $normalizer = GeneralUtility::makeInstance(AnchorNormalizer::class);
            $reservedAnchors = array_values(array_filter(array_map($normalizer->normalize(...), $reservedAnchors)));
        }
        return new self($list('enabledTypes'), $list('disabledTypes'), $reservedAnchors);
    }

    public function isEnabledForType(string $type): bool
    {
        if (in_array($type, $this->disabledTypes, true)) {
            return false;
        }
        return $this->enabledTypes === [] || in_array($type, $this->enabledTypes, true);
    }

    public function isReserved(string $anchor): bool
    {
        return in_array($anchor, $this->reservedAnchors, true);
    }
}
