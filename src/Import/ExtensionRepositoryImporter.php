<?php

declare(strict_types=1);

namespace ExtScan\Import;

use ExtScan\Symbol\ExtensionSourceSymbolExtractor;
use ExtScan\Symbol\ExtensionSymbolExtractorInterface;
use ExtScan\Symbol\SymbolCatalogEditor;
use ExtScan\Symbol\SymbolCatalogEditorInterface;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class ExtensionRepositoryImporter implements ExtensionRepositoryImporterInterface
{
    public function __construct(
        private readonly RepositoryClonerInterface $cloner = new GitRepositoryCloner(),
        private readonly ExtensionSymbolExtractorInterface $extractor = new ExtensionSourceSymbolExtractor(),
        private readonly SymbolCatalogEditorInterface $catalogEditor = new SymbolCatalogEditor(),
    ) {
    }

    public function import(array $targets, string $catalogPath, string $cacheDirectory, bool $keepCache = false): array
    {
        if (!is_dir($cacheDirectory) && !mkdir($cacheDirectory, 0777, true) && !is_dir($cacheDirectory)) {
            throw new \RuntimeException(sprintf('Failed to create cache directory: %s', $cacheDirectory));
        }

        $imported = [];
        $failed = [];

        foreach ($targets as $target) {
            $attemptErrors = [];
            $importedRow = null;

            foreach ($target->repositories as $repository) {
                $cloneDirectory = $cacheDirectory . '/' . $this->buildCloneDirectoryName($repository);

                try {
                    $this->cloner->clone($repository, $cloneDirectory);
                    $reference = $this->cloner->describeReference($cloneDirectory);
                    $symbols = $this->extractor->extract($cloneDirectory, $repository, $reference);
                    $this->catalogEditor->mergeExtension($catalogPath, $symbols->extension, $symbols->definition);

                    $importedRow = [
                        'target' => $target->label,
                        'repository' => $repository,
                        'extension' => $symbols->extension,
                        'functions' => $symbols->functionCount,
                        'classes' => $symbols->classCount,
                        'methods' => $symbols->methodCount,
                    ];
                    break;
                } catch (\Throwable $exception) {
                    $attemptErrors[] = sprintf('%s => %s', $repository, $exception->getMessage());
                } finally {
                    if (!$keepCache) {
                        $this->deleteDirectory($cloneDirectory, $cacheDirectory);
                    }
                }
            }

            if ($importedRow !== null) {
                $imported[] = $importedRow;
                continue;
            }

            $failed[] = [
                'target' => $target->label,
                'repository' => implode(' | ', $target->repositories),
                'error' => implode(' ; ', $attemptErrors),
            ];
        }

        if (!$keepCache) {
            $this->deleteDirectoryIfEmpty($cacheDirectory);
        }

        return [
            'catalog_path' => str_replace('\\', '/', $catalogPath),
            'imported' => $imported,
            'failed' => $failed,
        ];
    }

    private function buildCloneDirectoryName(string $repository): string
    {
        $path = parse_url($repository, PHP_URL_PATH);
        $name = is_string($path) && $path !== '' ? basename($path) : basename($repository);
        $name = preg_replace('/(\\.tar\\.gz|\\.tgz|\\.tar|\\.zip|\\.git)$/i', '', $name) ?? 'repository';
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '-', $name) ?? 'repository';
        $name = trim($name, '-._');

        if ($name === '') {
            $name = 'repository';
        }

        return strtolower($name) . '-' . uniqid('', true);
    }

    private function deleteDirectory(string $path, string $cacheRoot): void
    {
        if (!is_dir($path)) {
            return;
        }

        $normalizedPath = str_replace('\\', '/', $path);
        $normalizedRoot = rtrim(str_replace('\\', '/', $cacheRoot), '/');
        if (!str_starts_with($normalizedPath, $normalizedRoot . '/')) {
            throw new \RuntimeException(sprintf('Refusing to delete directory outside cache root: %s', $normalizedPath));
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $item) {
            $itemPath = $item->getPathname();
            @chmod($itemPath, 0777);

            if ($item->isDir()) {
                @rmdir($itemPath);
                continue;
            }

            @unlink($itemPath);
        }

        @chmod($path, 0777);
        @rmdir($path);
    }

    private function deleteDirectoryIfEmpty(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        $items = scandir($path);
        if ($items === false) {
            return;
        }

        if (count($items) === 2) {
            @rmdir($path);
        }
    }
}