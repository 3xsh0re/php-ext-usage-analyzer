<?php

declare(strict_types=1);

namespace ExtScan\Import;

final readonly class ImportTarget
{
    /**
     * @param list<string> $repositories
     */
    public function __construct(
        public string $label,
        public array $repositories,
    ) {
        if (trim($this->label) === '') {
            throw new \InvalidArgumentException('Import target label cannot be empty.');
        }

        if ($this->repositories === []) {
            throw new \InvalidArgumentException('Import target requires at least one repository candidate.');
        }
    }
}