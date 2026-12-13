<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "anchors" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\Anchors\Tests\Functional;

use TYPO3\CMS\Core\Cache\CacheManager;

trait SiteTrait
{
    private function writeSiteConfiguration(array $dependencies = []): void
    {
        $path = $this->instancePath . '/typo3conf/sites/test';
        if (!is_dir($path)) {
            mkdir($path, 0777, true);
        }
        $lines = [
            'rootPageId: 1',
            "base: 'https://example.com/'",
        ];
        if ($dependencies !== []) {
            $lines[] = 'dependencies:';
            foreach ($dependencies as $dependency) {
                $lines[] = '  - ' . $dependency;
            }
        }
        $lines = array_merge($lines, [
            'languages:',
            '  - languageId: 0',
            '    title: English',
            '    locale: en_US.UTF-8',
            "    base: '/'",
            '  - languageId: 1',
            '    title: Deutsch',
            '    locale: de_DE.UTF-8',
            "    base: '/de/'",
            '    fallbackType: fallback',
            '',
        ]);
        file_put_contents($path . '/config.yaml', implode("\n", $lines));
        $this->get(CacheManager::class)->getCache('core')->flush();
        $this->get(CacheManager::class)->getCache('runtime')->flush();
    }
}
