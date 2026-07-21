<?php

declare(strict_types=1);

namespace ExtScan\Tests\Unit;

use ArrayObject;
use ExtScan\Import\ExtensionRepositoryImporter;
use ExtScan\Import\ImportTarget;
use ExtScan\Import\RepositoryClonerInterface;
use ExtScan\Symbol\ExtractedExtensionSymbols;
use ExtScan\Symbol\ExtensionSymbolExtractorInterface;
use ExtScan\Symbol\SymbolCatalogEditorInterface;
use PHPUnit\Framework\TestCase;

final class ExtensionRepositoryImporterTest extends TestCase
{
    public function testImporterProcessesRepositoriesAndDeletesCloneDirectories(): void
    {
        $cacheDirectory = sys_get_temp_dir() . '/extscan-import-cache-' . uniqid('', true);
        $catalogPath = sys_get_temp_dir() . '/extscan-import-catalog-' . uniqid('', true) . '.json';
        $merged = new ArrayObject();

        $cloner = new class implements RepositoryClonerInterface {
            public function clone(string $repository, string $destination): void
            {
                mkdir($destination, 0777, true);
                file_put_contents($destination . '/marker.txt', $repository);
            }

            public function describeReference(string $repositoryPath): ?string
            {
                return 'v1.0.0';
            }
        };

        $extractor = new class implements ExtensionSymbolExtractorInterface {
            public function extract(string $repositoryPath, string $repositoryUrl, ?string $sourceReference = null): ExtractedExtensionSymbols
            {
                return new ExtractedExtensionSymbols(
                    extension: 'sampleext',
                    definition: [
                        'version' => $sourceReference,
                        'functions' => ['sampleext_ping'],
                        'classes' => [
                            'SampleExtClient' => [
                                'methods' => ['connect'],
                            ],
                        ],
                    ],
                    functionCount: 1,
                    classCount: 1,
                    methodCount: 1,
                );
            }
        };

        $catalogEditor = new class($merged) implements SymbolCatalogEditorInterface {
            public function __construct(private readonly ArrayObject $merged)
            {
            }

            public function mergeExtension(string $catalogPath, string $extensionName, array $definition): void
            {
                $rows = $this->merged->getArrayCopy();
                $rows[] = [
                    'catalog' => $catalogPath,
                    'extension' => $extensionName,
                    'definition' => $definition,
                ];
                $this->merged->exchangeArray($rows);
            }
        };

        $importer = new ExtensionRepositoryImporter($cloner, $extractor, $catalogEditor);

        $result = $importer->import(
            targets: [new ImportTarget('https://github.com/example/sampleext.git', ['https://github.com/example/sampleext.git'])],
            catalogPath: $catalogPath,
            cacheDirectory: $cacheDirectory,
        );

        $mergedRows = $merged->getArrayCopy();

        self::assertSame([], $result['failed']);
        self::assertCount(1, $result['imported']);
        self::assertSame('sampleext', $result['imported'][0]['extension']);
        self::assertSame('https://github.com/example/sampleext.git', $result['imported'][0]['target']);
        self::assertSame(1, $result['imported'][0]['functions']);
        self::assertCount(1, $mergedRows);
        self::assertSame($catalogPath, $mergedRows[0]['catalog']);
        self::assertSame('sampleext', $mergedRows[0]['extension']);
        self::assertDirectoryDoesNotExist($cacheDirectory);
    }

    public function testImporterFallsBackToSecondCandidate(): void
    {
        $cacheDirectory = sys_get_temp_dir() . '/extscan-import-cache-' . uniqid('', true);
        $catalogPath = sys_get_temp_dir() . '/extscan-import-catalog-' . uniqid('', true) . '.json';

        $cloner = new class implements RepositoryClonerInterface {
            public function clone(string $repository, string $destination): void
            {
                if (str_contains($repository, 'primary')) {
                    throw new \RuntimeException('primary unavailable');
                }

                mkdir($destination, 0777, true);
            }

            public function describeReference(string $repositoryPath): ?string
            {
                return 'v1.0.1';
            }
        };

        $extractor = new class implements ExtensionSymbolExtractorInterface {
            public function extract(string $repositoryPath, string $repositoryUrl, ?string $sourceReference = null): ExtractedExtensionSymbols
            {
                return new ExtractedExtensionSymbols(
                    extension: 'fallbackext',
                    definition: ['version' => $sourceReference, 'functions' => [], 'classes' => []],
                    functionCount: 0,
                    classCount: 0,
                    methodCount: 0,
                );
            }
        };

        $catalogEditor = new class implements SymbolCatalogEditorInterface {
            public function mergeExtension(string $catalogPath, string $extensionName, array $definition): void
            {
            }
        };

        $importer = new ExtensionRepositoryImporter($cloner, $extractor, $catalogEditor);
        $result = $importer->import(
            targets: [new ImportTarget('primary | mirror', ['https://example.com/primary.git', 'https://example.com/mirror.git'])],
            catalogPath: $catalogPath,
            cacheDirectory: $cacheDirectory,
        );

        self::assertSame([], $result['failed']);
        self::assertCount(1, $result['imported']);
        self::assertSame('https://example.com/mirror.git', $result['imported'][0]['repository']);
        self::assertDirectoryDoesNotExist($cacheDirectory);
    }

    public function testImporterRecordsFailuresAndStillCleansCloneDirectory(): void
    {
        $cacheDirectory = sys_get_temp_dir() . '/extscan-import-cache-' . uniqid('', true);
        $catalogPath = sys_get_temp_dir() . '/extscan-import-catalog-' . uniqid('', true) . '.json';

        $cloner = new class implements RepositoryClonerInterface {
            public function clone(string $repository, string $destination): void
            {
                mkdir($destination, 0777, true);
                file_put_contents($destination . '/marker.txt', 'x');
                throw new \RuntimeException('clone failed');
            }

            public function describeReference(string $repositoryPath): ?string
            {
                return null;
            }
        };

        $extractor = new class implements ExtensionSymbolExtractorInterface {
            public function extract(string $repositoryPath, string $repositoryUrl, ?string $sourceReference = null): ExtractedExtensionSymbols
            {
                throw new \LogicException('should not be called');
            }
        };

        $catalogEditor = new class implements SymbolCatalogEditorInterface {
            public function mergeExtension(string $catalogPath, string $extensionName, array $definition): void
            {
                throw new \LogicException('should not be called');
            }
        };

        $importer = new ExtensionRepositoryImporter($cloner, $extractor, $catalogEditor);
        $result = $importer->import(
            targets: [new ImportTarget('https://github.com/example/fail.git', ['https://github.com/example/fail.git'])],
            catalogPath: $catalogPath,
            cacheDirectory: $cacheDirectory,
        );

        self::assertSame([], $result['imported']);
        self::assertCount(1, $result['failed']);
        self::assertStringContainsString('clone failed', $result['failed'][0]['error']);
        self::assertDirectoryDoesNotExist($cacheDirectory);
    }
}