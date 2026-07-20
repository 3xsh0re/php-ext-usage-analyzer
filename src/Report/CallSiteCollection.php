<?php

declare(strict_types=1);

namespace ExtScan\Report;

use ExtScan\Model\CallSite;

final class CallSiteCollection
{
    /**
     * @var array<string, CallSite>
     */
    private array $items = [];

    /**
     * @param iterable<CallSite> $callSites
     */
    public function addAll(iterable $callSites): void
    {
        foreach ($callSites as $callSite) {
            $this->items[$callSite->uniqueKey()] = $callSite;
        }
    }

    public function add(CallSite $callSite): void
    {
        $this->items[$callSite->uniqueKey()] = $callSite;
    }

    /**
     * @return list<CallSite>
     */
    public function all(): array
    {
        $items = array_values($this->items);

        usort($items, static function (CallSite $left, CallSite $right): int {
            return [
                $left->extension,
                $left->scope,
                CallSite::normalizePath($left->file),
                $left->line,
                $left->filePosition,
                $left->symbol,
            ] <=> [
                $right->extension,
                $right->scope,
                CallSite::normalizePath($right->file),
                $right->line,
                $right->filePosition,
                $right->symbol,
            ];
        });

        return $items;
    }

    public function count(): int
    {
        return count($this->items);
    }
}