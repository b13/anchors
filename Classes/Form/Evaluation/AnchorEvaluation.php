<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "anchors" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\Anchors\Form\Evaluation;

use B13\Anchors\Service\AnchorNormalizer;

/**
 * Custom "eval" for the anchor field: cleans the value when the record is saved.
 */
final class AnchorEvaluation
{
    public function __construct(
        private readonly AnchorNormalizer $normalizer,
    ) {
    }

    public function evaluateFieldValue(string $value): string
    {
        return $this->normalizer->normalize($value);
    }
}
