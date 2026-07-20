<?php

declare(strict_types=1);

namespace ExtScan\File;

use ExtScan\Config\ConfigLoader;
use ExtScan\Config\ScanConfig;
use FilesystemIterator;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class PhpFileCollector
{
    /**
     * @var list<string>
     */
    private array $errors = [];

    /**
     * @return list<string>
     */
    public function collect(string $projectPath, ScanConfig $config): array
    {
        $this->errors = [];
        $rootPath = ConfigLoader::normalizeAbsolutePath($projectPath);

        if (!is_dir($rootPath)) {
            throw new \InvalidArgumentException(sprintf('Project directory does not exist: %s', $rootPath));
        }

        $allowedExtensions = array_fill_keys(
            array_map(static fn (string $extension): string => strtolower(ltrim($extension, '.')), $config->fileExtensions),
            true
        );

        $iterator = new RecursiveDirectoryIterator(
            $rootPath,
            FilesystemIterator::SKIP_DOTS | FilesystemIterator::CURRENT_AS_FILEINFO
        );

        $filter = new RecursiveCallbackFilterIterator(
            $iterator,
            function (SplFileInfo $current) use ($config, $rootPath): bool {
                $normalizedPath = $this->normalizePath($current->getPathname());

                if ($current->isLink() && $current->isDir()) {
                    return false;
                }

                if ($current->isDir()) {
                    return !$this->shouldExclude($normalizedPath, $rootPath, $config->excludeDirectories);
                }

                return true;
            }
        );

        $files = [];
        $recursiveIterator = new RecursiveIteratorIterator($filter);

        foreach ($recursiveIterator as $fileInfo) {
            if (!$fileInfo instanceof SplFileInfo || !$fileInfo->isFile()) {
                continue;
            }

            $normalizedPath = $this->normalizePath($fileInfo->getPathname());
            if ($this->shouldExclude($normalizedPath, $rootPath, $config->excludeDirectories)) {
                continue;
            }

            $extension = strtolower($fileInfo->getExtension());
            if (!isset($allowedExtensions[$extension])) {
                continue;
            }

            if (!is_readable($fileInfo->getPathname())) {
                $this->errors[] = sprintf('Unreadable file skipped: %s', $normalizedPath);
                continue;
            }

            $files[] = $normalizedPath;
        }

        sort($files);

        return array_values(array_unique($files));
    }

    /**
     * @return list<string>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * @param list<string> $excludeDirectories
     */
    private function shouldExclude(string $path, string $rootPath, array $excludeDirectories): bool
    {
        $root = rtrim($this->normalizePath($rootPath), '/');
        $normalizedPath = $this->normalizePath($path);
        $relativePath = ltrim(substr($normalizedPath, strlen($root)), '/');
        $directoryPath = str_contains($relativePath, '/')
            ? substr($relativePath, 0, (int) strrpos($relativePath, '/'))
            : '';

        foreach ($excludeDirectories as $excluded) {
            $candidate = trim(str_replace('\\', '/', $excluded), '/');
            if ($candidate === '') {
                continue;
            }

            if ($relativePath === $candidate || str_starts_with($relativePath, $candidate . '/')) {
                return true;
            }

            if ($directoryPath === $candidate || str_starts_with($directoryPath, $candidate . '/')) {
                return true;
            }

            $segments = $directoryPath === '' ? [] : explode('/', $directoryPath);
            if (in_array($candidate, $segments, true)) {
                return true;
            }
        }

        return false;
    }

    private function normalizePath(string $path): string
    {
        return str_replace('\\', '/', $path);
    }
}