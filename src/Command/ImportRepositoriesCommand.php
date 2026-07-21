<?php

declare(strict_types=1);

namespace ExtScan\Command;

use ExtScan\Config\ConfigLoader;
use ExtScan\Import\ExtensionRepositoryImporter;
use ExtScan\Import\ExtensionRepositoryImporterInterface;
use ExtScan\Import\ImportTarget;

final class ImportRepositoriesCommand
{
    private const DEFAULT_CATALOG_PATH = 'resources/symbols/ext-symbols.json';
    private const DEFAULT_CACHE_DIR = 'output/repository-cache';

    public function __construct(
        private readonly ExtensionRepositoryImporterInterface $importer = new ExtensionRepositoryImporter(),
    ) {
    }

    /**
     * @param list<string> $args
     */
    public function run(array $args): int
    {
        $repositories = [];
        $repositoryFile = null;
        $catalogPath = self::DEFAULT_CATALOG_PATH;
        $cacheDir = self::DEFAULT_CACHE_DIR;
        $keepCache = false;

        $argumentCount = count($args);

        for ($index = 0; $index < $argumentCount; $index++) {
            $arg = $args[$index];

            if (str_starts_with($arg, '--repo=')) {
                $repositories[] = substr($arg, strlen('--repo='));
                continue;
            }

            if ($arg === '--repo' && isset($args[$index + 1])) {
                $repositories[] = $args[++$index];
                continue;
            }

            if (str_starts_with($arg, '--repo-file=')) {
                $repositoryFile = substr($arg, strlen('--repo-file='));
                continue;
            }

            if ($arg === '--repo-file' && isset($args[$index + 1])) {
                $repositoryFile = $args[++$index];
                continue;
            }

            if (str_starts_with($arg, '--catalog=')) {
                $catalogPath = substr($arg, strlen('--catalog='));
                continue;
            }

            if ($arg === '--catalog' && isset($args[$index + 1])) {
                $catalogPath = $args[++$index];
                continue;
            }

            if (str_starts_with($arg, '--cache-dir=')) {
                $cacheDir = substr($arg, strlen('--cache-dir='));
                continue;
            }

            if ($arg === '--cache-dir' && isset($args[$index + 1])) {
                $cacheDir = $args[++$index];
                continue;
            }

            if ($arg === '--keep-cache') {
                $keepCache = true;
            }
        }

        $resolvedTargets = $this->resolveTargets($repositories, $repositoryFile);
        if ($resolvedTargets === []) {
            fwrite(STDERR, "At least one repository must be provided via --repo or --repo-file.\n");
            return Application::EXIT_INVALID_ARGUMENT;
        }

        try {
            $result = $this->importer->import(
                targets: $resolvedTargets,
                catalogPath: ConfigLoader::normalizeAbsolutePath($catalogPath),
                cacheDirectory: ConfigLoader::normalizeAbsolutePath($cacheDir),
                keepCache: $keepCache,
            );
        } catch (\Throwable $exception) {
            fwrite(STDERR, $exception->getMessage() . PHP_EOL);
            return Application::EXIT_ERROR;
        }

        foreach ($result['imported'] as $row) {
            echo sprintf(
                "Imported %s from %s (target: %s, functions: %d, classes: %d, methods: %d)\n",
                $row['extension'],
                $row['repository'],
                $row['target'],
                $row['functions'],
                $row['classes'],
                $row['methods']
            );
        }

        foreach ($result['failed'] as $row) {
            fwrite(STDERR, sprintf("Failed to import %s: %s\n", $row['target'], $row['error']));
        }

        echo sprintf("Catalog updated: %s\n", $result['catalog_path']);
        echo sprintf("Repositories imported: %d\n", count($result['imported']));
        echo sprintf("Repositories failed: %d\n", count($result['failed']));

        return $result['failed'] === [] ? Application::EXIT_SUCCESS : Application::EXIT_ERROR;
    }

    /**
     * @param list<string> $inlineRepositories
     * @return list<ImportTarget>
     */
    private function resolveTargets(array $inlineRepositories, ?string $repositoryFile): array
    {
        $targets = [];
        $seenLabels = [];

        foreach ($inlineRepositories as $repository) {
            $candidates = $this->parseCandidates($repository);
            if ($candidates === []) {
                continue;
            }

            $label = implode(' | ', $candidates);
            if (isset($seenLabels[$label])) {
                continue;
            }

            $targets[] = new ImportTarget($label, $candidates);
            $seenLabels[$label] = true;
        }

        if ($repositoryFile === null || trim($repositoryFile) === '') {
            return $targets;
        }

        $path = ConfigLoader::normalizeAbsolutePath($repositoryFile);
        if (!is_file($path)) {
            throw new \InvalidArgumentException(sprintf('Repository list file not found: %s', $path));
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            throw new \RuntimeException(sprintf('Unable to read repository list file: %s', $path));
        }

        foreach ($lines as $line) {
            $normalized = trim($line);
            if ($normalized === '' || str_starts_with($normalized, '#')) {
                continue;
            }

            $candidates = $this->parseCandidates($normalized);
            if ($candidates === []) {
                continue;
            }

            $label = implode(' | ', $candidates);
            if (isset($seenLabels[$label])) {
                continue;
            }

            $targets[] = new ImportTarget($label, $candidates);
            $seenLabels[$label] = true;
        }

        return $targets;
    }

    /**
     * @return list<string>
     */
    private function parseCandidates(string $value): array
    {
        $parts = preg_split('/\s*\|\s*/', trim($value)) ?: [];
        $candidates = [];

        foreach ($parts as $part) {
            $candidate = trim($part);
            if ($candidate === '') {
                continue;
            }

            $candidates[$candidate] = true;
        }

        return array_values(array_keys($candidates));
    }
}