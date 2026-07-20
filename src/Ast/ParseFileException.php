<?php

declare(strict_types=1);

namespace ExtScan\Ast;

use RuntimeException;

final class ParseFileException extends RuntimeException
{
    public function __construct(
        public readonly string $filePath,
        public readonly string $targetPhpVersion,
        string $message,
        public readonly ?int $parseLine = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function fromParseError(string $file, string $targetPhpVersion, \Throwable $previous, ?int $line = null): self
    {
        return new self(
            filePath: str_replace('\\', '/', $file),
            targetPhpVersion: $targetPhpVersion,
            message: $previous->getMessage(),
            parseLine: $line,
            previous: $previous,
        );
    }
}