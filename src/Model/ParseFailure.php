<?php

declare(strict_types=1);

namespace ExtScan\Model;

use InvalidArgumentException;

final readonly class ParseFailure
{
    public function __construct(
        public string $file,
        public int $line,
        public string $message,
        public string $targetPhpVersion,
    ) {
        if ($line < 1) {
            throw new InvalidArgumentException('Line must be greater than or equal to 1.');
        }
    }

    public function normalizedFile(): string
    {
        return str_replace('\\', '/', $this->file);
    }
}