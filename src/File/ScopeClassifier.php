<?php

declare(strict_types=1);

namespace ExtScan\File;

final class ScopeClassifier
{
    /**
     * @param list<string> $testPathPatterns
     */
    public function classify(string $path, array $testPathPatterns): string
    {
        $normalizedPath = '/' . ltrim(str_replace('\\', '/', $path), '/');

        foreach ($testPathPatterns as $pattern) {
            $normalizedPattern = '/' . trim(str_replace('\\', '/', $pattern), '/');
            if ($normalizedPattern === '/') {
                continue;
            }

            if (str_contains($normalizedPath, $normalizedPattern . '/')) {
                return 'test';
            }

            if (str_ends_with($normalizedPath, $normalizedPattern)) {
                return 'test';
            }
        }

        return 'production';
    }
}