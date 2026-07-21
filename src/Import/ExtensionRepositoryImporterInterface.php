<?php

declare(strict_types=1);

namespace ExtScan\Import;

interface ExtensionRepositoryImporterInterface
{
    /**
     * @param list<ImportTarget> $targets
     * @return array{
     *     catalog_path: string,
     *     imported: list<array{target: string, repository: string, extension: string, functions: int, classes: int, methods: int}>,
     *     failed: list<array{target: string, repository: string, error: string}>
     * }
     */
    public function import(array $targets, string $catalogPath, string $cacheDirectory, bool $keepCache = false): array;
}