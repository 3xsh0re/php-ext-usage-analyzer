<?php

declare(strict_types=1);

namespace ExtScan\Symbol;

final class SymbolWarningFilter
{
    /**
     * @var array<string, true>
     */
    private const SUPPRESSED_PAIR_KEYS = [
        'brotli <-> zstd' => true,
        'glfw <-> opengl' => true,
        'json <-> jsonc' => true,
        'kislayphp_eventbus <-> kislayphp_socket' => true,
        'mb_onig <-> mbstring' => true,
        'openswoole <-> swoole' => true,
        'php_debugger <-> xdebug' => true,
        'runkit <-> runkit7' => true,
        'simdjson <-> simdjson_plus' => true,
        'ssh2 <-> swoole' => true,
    ];

    /**
     * @param list<string> $warnings
     * @return array{
     *     emitted: list<string>,
     *     suppressed: list<string>,
     *     suppressed_pairs: list<array{pair: string, count: int}>
     * }
     */
    public function partition(array $warnings): array
    {
        $emitted = [];
        $suppressed = [];
        $suppressedPairs = [];

        foreach ($warnings as $warning) {
            $pairKey = $this->extractPairKey($warning);
            if ($pairKey !== null && isset(self::SUPPRESSED_PAIR_KEYS[$pairKey])) {
                $suppressed[] = $warning;
                $suppressedPairs[$pairKey] = ($suppressedPairs[$pairKey] ?? 0) + 1;
                continue;
            }

            $emitted[] = $warning;
        }

        arsort($suppressedPairs);
        $suppressedRows = [];
        foreach ($suppressedPairs as $pair => $count) {
            $suppressedRows[] = [
                'pair' => $pair,
                'count' => $count,
            ];
        }

        return [
            'emitted' => $emitted,
            'suppressed' => $suppressed,
            'suppressed_pairs' => $suppressedRows,
        ];
    }

    private function extractPairKey(string $warning): ?string
    {
        if (preg_match('/provided by both "([^"]+)" and "([^"]+)"/', $warning, $matches) !== 1) {
            return null;
        }

        $pair = [$matches[1], $matches[2]];
        sort($pair, SORT_STRING);

        return $pair[0] . ' <-> ' . $pair[1];
    }
}