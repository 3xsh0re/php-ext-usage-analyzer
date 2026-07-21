<?php

declare(strict_types=1);

namespace ExtScan\Model;

use InvalidArgumentException;

final readonly class CallSite
{
    public function __construct(
        public string $extension,
        public string $symbol,
        public string $file,
        public int $line,
        public int $filePosition,
        public string $nodeType,
        public string $scope,
        public string $confidence,
        public string $evidenceSource,
    ) {
        if ($line < 1) {
            throw new InvalidArgumentException('Line must be greater than or equal to 1.');
        }

        if ($filePosition < 0) {
            throw new InvalidArgumentException('File position must be greater than or equal to 0.');
        }

        if (!in_array($scope, ['production', 'test'], true)) {
            throw new InvalidArgumentException('Scope must be "production" or "test".');
        }

        if (!in_array($confidence, ['exact', 'local-inferred'], true)) {
            throw new InvalidArgumentException('Confidence must be "exact" or "local-inferred".');
        }

        if (!in_array($evidenceSource, [
            'function_call',
            'extension_check',
            'object_instantiation',
            'static_call',
            'class_constant',
            'inferred_method_call',
            'stream_wrapper',
        ], true)) {
            throw new InvalidArgumentException('Evidence source is not supported.');
        }
    }

    public function uniqueKey(): string
    {
        return implode(':', [
            self::normalizePath($this->file),
            (string) $this->filePosition,
            $this->nodeType,
            $this->symbol,
        ]);
    }

    public static function normalizePath(string $path): string
    {
        return str_replace('\\', '/', $path);
    }
}
