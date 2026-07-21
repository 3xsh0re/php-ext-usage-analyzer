<?php

declare(strict_types=1);

namespace ExtScan\Symbol;

final readonly class ExtractedExtensionSymbols
{
    /**
     * @param array<string, mixed> $definition
     */
    public function __construct(
        public string $extension,
        public array $definition,
        public int $functionCount,
        public int $classCount,
        public int $methodCount,
    ) {
        if (trim($this->extension) === '') {
            throw new \InvalidArgumentException('Extracted extension name cannot be empty.');
        }
    }
}