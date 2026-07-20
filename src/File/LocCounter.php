<?php

declare(strict_types=1);

namespace ExtScan\File;

final class LocCounter
{
    public function countPhysicalLines(string $code): int
    {
        if ($code === '') {
            return 0;
        }

        $normalized = str_replace(["\r\n", "\r"], "\n", $code);

        return substr_count($normalized, "\n") + 1;
    }
}