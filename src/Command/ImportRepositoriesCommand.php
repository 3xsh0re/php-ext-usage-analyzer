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
    private const STATUS_IMPORTED = 'imported';
    private const STATUS_NO_PUBLIC_SYMBOLS = 'no_public_symbols';
    private const STATUS_FAILED = 'failed';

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
        $statusFile = null;
        $remainingFile = null;
        $skipAttempted = false;
        $retryKnown = false;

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
                continue;
            }

            if (str_starts_with($arg, '--status-file=')) {
                $statusFile = substr($arg, strlen('--status-file='));
                continue;
            }

            if ($arg === '--status-file' && isset($args[$index + 1])) {
                $statusFile = $args[++$index];
                continue;
            }

            if (str_starts_with($arg, '--remaining-file=')) {
                $remainingFile = substr($arg, strlen('--remaining-file='));
                continue;
            }

            if ($arg === '--remaining-file' && isset($args[$index + 1])) {
                $remainingFile = $args[++$index];
                continue;
            }

            if ($arg === '--skip-attempted') {
                $skipAttempted = true;
                continue;
            }

            if ($arg === '--retry-known') {
                $retryKnown = true;
            }
        }

        $resolvedTargets = $this->resolveTargets($repositories, $repositoryFile);
        if ($resolvedTargets === []) {
            fwrite(STDERR, "At least one repository must be provided via --repo or --repo-file.\n");
            return Application::EXIT_INVALID_ARGUMENT;
        }

        $catalogPath = ConfigLoader::normalizeAbsolutePath($catalogPath);
        $cacheDir = ConfigLoader::normalizeAbsolutePath($cacheDir);
        $statusFile = $this->resolveStatusFile($statusFile, $repositoryFile);
        $remainingFile = $remainingFile === null ? null : ConfigLoader::normalizeAbsolutePath($remainingFile);
        $knownStatuses = $statusFile === null || $retryKnown ? [] : $this->loadTargetStatuses($statusFile);

        $result = [
            'catalog_path' => str_replace('\\', '/', $catalogPath),
            'imported' => [],
            'failed' => [],
            'skipped' => [],
        ];

        foreach ($resolvedTargets as $target) {
            $knownStatus = $knownStatuses[$target->label]['status'] ?? null;
            if (is_string($knownStatus) && $this->shouldSkipKnownStatus($knownStatus, $skipAttempted)) {
                $result['skipped'][] = [
                    'target' => $target->label,
                    'repository' => implode(' | ', $target->repositories),
                    'status' => $knownStatus,
                ];
                continue;
            }

            try {
                $targetResult = $this->importer->import(
                    targets: [$target],
                    catalogPath: $catalogPath,
                    cacheDirectory: $cacheDir,
                    keepCache: $keepCache,
                );
            } catch (\Throwable $exception) {
                fwrite(STDERR, $exception->getMessage() . PHP_EOL);
                return Application::EXIT_ERROR;
            }

            foreach ($targetResult['imported'] as $row) {
                $result['imported'][] = $row;
                $this->appendStatus($statusFile, [
                    'target' => $row['target'],
                    'repositories' => $target->repositories,
                    'repository' => $row['repository'],
                    'status' => self::STATUS_IMPORTED,
                    'retryable' => false,
                    'extension' => $row['extension'],
                    'functions' => $row['functions'],
                    'classes' => $row['classes'],
                    'methods' => $row['methods'],
                ]);
            }

            foreach ($targetResult['failed'] as $row) {
                $status = $this->classifyFailureStatus($row['error']);
                $failedRow = $row + ['status' => $status];
                $result['failed'][] = $failedRow;
                $this->appendStatus($statusFile, [
                    'target' => $row['target'],
                    'repositories' => $target->repositories,
                    'repository' => $row['repository'],
                    'status' => $status,
                    'retryable' => $this->isRetryableStatus($status),
                    'error' => $row['error'],
                ]);
            }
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
            fwrite(STDERR, sprintf("Failed to import %s [%s]: %s\n", $row['target'], $row['status'], $row['error']));
        }

        foreach ($result['skipped'] as $row) {
            echo sprintf("Skipped %s [%s]\n", $row['target'], $row['status']);
        }

        if ($remainingFile !== null) {
            $remainingCount = $this->writeRemainingTargets($remainingFile, $resolvedTargets, $statusFile, $skipAttempted);
            echo sprintf("Remaining targets written: %s (%d)\n", str_replace('\\', '/', $remainingFile), $remainingCount);
        }

        echo sprintf("Catalog updated: %s\n", $result['catalog_path']);
        echo sprintf("Repositories imported: %d\n", count($result['imported']));
        echo sprintf("Repositories failed: %d\n", count($result['failed']));
        echo sprintf("Repositories skipped: %d\n", count($result['skipped']));
        if ($statusFile !== null) {
            echo sprintf("Import status file: %s\n", str_replace('\\', '/', $statusFile));
        }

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

    private function resolveStatusFile(?string $statusFile, ?string $repositoryFile): ?string
    {
        if ($statusFile !== null && trim($statusFile) !== '') {
            return ConfigLoader::normalizeAbsolutePath($statusFile);
        }

        if ($repositoryFile === null || trim($repositoryFile) === '') {
            return null;
        }

        return ConfigLoader::normalizeAbsolutePath($repositoryFile) . '.status.jsonl';
    }

    /**
     * @return array<string, array{status: string, retryable: bool}>
     */
    private function loadTargetStatuses(string $statusFile): array
    {
        if (!is_file($statusFile)) {
            return [];
        }

        $lines = file($statusFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            throw new \RuntimeException(sprintf('Unable to read import status file: %s', $statusFile));
        }

        $statuses = [];
        foreach ($lines as $line) {
            $row = json_decode($line, true);
            if (!is_array($row) || !is_string($row['target'] ?? null) || !is_string($row['status'] ?? null)) {
                continue;
            }

            $statuses[$row['target']] = [
                'status' => $row['status'],
                'retryable' => (bool) ($row['retryable'] ?? false),
            ];
        }

        return $statuses;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function appendStatus(?string $statusFile, array $row): void
    {
        if ($statusFile === null) {
            return;
        }

        $directory = dirname($statusFile);
        if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new \RuntimeException(sprintf('Failed to create status directory: %s', $directory));
        }

        $row['updated_at'] = date(DATE_ATOM);
        $encoded = json_encode($row, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($encoded)) {
            throw new \RuntimeException('Failed to encode import status row.');
        }

        file_put_contents($statusFile, $encoded . PHP_EOL, FILE_APPEND | LOCK_EX);
    }

    private function shouldSkipKnownStatus(string $status, bool $skipAttempted): bool
    {
        if ($skipAttempted) {
            return true;
        }

        return in_array($status, [self::STATUS_IMPORTED, self::STATUS_NO_PUBLIC_SYMBOLS], true);
    }

    private function classifyFailureStatus(string $error): string
    {
        if (str_contains($error, 'No public extension symbols detected')) {
            return self::STATUS_NO_PUBLIC_SYMBOLS;
        }

        return self::STATUS_FAILED;
    }

    private function isRetryableStatus(string $status): bool
    {
        return $status === self::STATUS_FAILED;
    }

    /**
     * @param list<ImportTarget> $targets
     */
    private function writeRemainingTargets(string $remainingFile, array $targets, ?string $statusFile, bool $skipAttempted): int
    {
        $statuses = $statusFile === null ? [] : $this->loadTargetStatuses($statusFile);
        $remaining = [];

        foreach ($targets as $target) {
            $status = $statuses[$target->label]['status'] ?? null;
            if (is_string($status) && $this->shouldSkipKnownStatus($status, $skipAttempted)) {
                continue;
            }

            $remaining[] = $target->label;
        }

        $directory = dirname($remainingFile);
        if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new \RuntimeException(sprintf('Failed to create remaining file directory: %s', $directory));
        }

        file_put_contents($remainingFile, implode(PHP_EOL, $remaining) . ($remaining === [] ? '' : PHP_EOL));

        return count($remaining);
    }
}
