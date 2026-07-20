<?php

declare(strict_types=1);

namespace ExtScan\Model;

use InvalidArgumentException;

final readonly class UnresolvedCall
{
    public function __construct(
        public string $file,
        public int $line,
        public string $nodeType,
        public string $scope,
        public string $reason,
        public string $expression,
    ) {
        if ($line < 1) {
            throw new InvalidArgumentException('Line must be greater than or equal to 1.');
        }

        if (!in_array($scope, ['production', 'test'], true)) {
            throw new InvalidArgumentException('Scope must be "production" or "test".');
        }
    }

    public function normalizedFile(): string
    {
        return str_replace('\\', '/', $this->file);
    }
}