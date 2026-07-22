<?php

declare(strict_types=1);

namespace ExtScan\Tests\Unit;

use ArrayObject;
use ExtScan\Command\Application;
use ExtScan\Command\ImportRepositoriesCommand;
use ExtScan\Import\ExtensionRepositoryImporterInterface;
use PHPUnit\Framework\TestCase;

final class ImportRepositoriesCommandTest extends TestCase
{
    public function testCommandResolvesInlineAndFileBasedRepositories(): void
    {
        $captured = new ArrayObject();
        $repoFile = sys_get_temp_dir() . '/extscan-repositories-' . uniqid('', true) . '.txt';

        file_put_contents($repoFile, "# comment\nhttps://github.com/example/two.git | https://github.com/example/two-mirror.git\n\nhttps://github.com/example/three.git\n");

        $importer = new class($captured) implements ExtensionRepositoryImporterInterface {
            public function __construct(private readonly ArrayObject $captured)
            {
            }

            public function import(array $targets, string $catalogPath, string $cacheDirectory, bool $keepCache = false): array
            {
                $rows = $this->captured->getArrayCopy();
                foreach ($targets as $target) {
                    $rows['targets'][] = [
                        'label' => $target->label,
                        'repositories' => $target->repositories,
                    ];
                }

                $rows['catalog'] = $catalogPath;
                $rows['cache'] = $cacheDirectory;
                $rows['keep_cache'] = $keepCache;
                $this->captured->exchangeArray($rows);

                return [
                    'catalog_path' => $catalogPath,
                    'imported' => [
                        [
                            'target' => $targets[0]->label,
                            'repository' => $targets[0]->repositories[0],
                            'extension' => 'sampleext',
                            'functions' => 1,
                            'classes' => 1,
                            'methods' => 1,
                        ],
                    ],
                    'failed' => [],
                ];
            }
        };

        $command = new ImportRepositoriesCommand($importer);

        try {
            ob_start();
            $exitCode = $command->run([
                '--repo=https://github.com/example/one.git',
                '--repo-file=' . $repoFile,
                '--cache-dir=output/custom-cache',
                '--keep-cache',
            ]);
            $output = (string) ob_get_clean();
            $capturedValues = $captured->getArrayCopy();

            self::assertSame(Application::EXIT_SUCCESS, $exitCode);
            self::assertSame([
                [
                    'label' => 'https://github.com/example/one.git',
                    'repositories' => ['https://github.com/example/one.git'],
                ],
                [
                    'label' => 'https://github.com/example/two.git | https://github.com/example/two-mirror.git',
                    'repositories' => ['https://github.com/example/two.git', 'https://github.com/example/two-mirror.git'],
                ],
                [
                    'label' => 'https://github.com/example/three.git',
                    'repositories' => ['https://github.com/example/three.git'],
                ],
            ], $capturedValues['targets']);
            self::assertStringEndsWith('/resources/symbols/ext-symbols.json', $capturedValues['catalog']);
            self::assertStringEndsWith('/output/custom-cache', $capturedValues['cache']);
            self::assertTrue($capturedValues['keep_cache']);
            self::assertStringContainsString('Imported sampleext from https://github.com/example/one.git', $output);
            self::assertFileExists($repoFile . '.status.jsonl');
        } finally {
            foreach ([$repoFile, $repoFile . '.status.jsonl'] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
    }

    public function testCommandSkipsKnownNoPublicSymbolTargets(): void
    {
        $captured = new ArrayObject(['calls' => 0]);
        $repoFile = sys_get_temp_dir() . '/extscan-repositories-' . uniqid('', true) . '.txt';
        $statusFile = $repoFile . '.status.jsonl';
        $remainingFile = sys_get_temp_dir() . '/extscan-remaining-' . uniqid('', true) . '.txt';

        file_put_contents($repoFile, "https://github.com/example/no-symbols.git\nhttps://github.com/example/new.git\n");
        file_put_contents($statusFile, json_encode([
            'target' => 'https://github.com/example/no-symbols.git',
            'repositories' => ['https://github.com/example/no-symbols.git'],
            'repository' => 'https://github.com/example/no-symbols.git',
            'status' => 'no_public_symbols',
            'retryable' => false,
        ], JSON_UNESCAPED_SLASHES) . PHP_EOL);

        $importer = new class($captured) implements ExtensionRepositoryImporterInterface {
            public function __construct(private readonly ArrayObject $captured)
            {
            }

            public function import(array $targets, string $catalogPath, string $cacheDirectory, bool $keepCache = false): array
            {
                $this->captured['calls']++;

                return [
                    'catalog_path' => $catalogPath,
                    'imported' => [
                        [
                            'target' => $targets[0]->label,
                            'repository' => $targets[0]->repositories[0],
                            'extension' => 'newext',
                            'functions' => 1,
                            'classes' => 0,
                            'methods' => 0,
                        ],
                    ],
                    'failed' => [],
                ];
            }
        };

        $command = new ImportRepositoriesCommand($importer);

        try {
            ob_start();
            $exitCode = $command->run([
                '--repo-file=' . $repoFile,
                '--remaining-file=' . $remainingFile,
            ]);
            $output = (string) ob_get_clean();

            self::assertSame(Application::EXIT_SUCCESS, $exitCode);
            self::assertSame(1, $captured['calls']);
            self::assertStringContainsString('Skipped https://github.com/example/no-symbols.git [no_public_symbols]', $output);
            self::assertSame('', (string) file_get_contents($remainingFile));
        } finally {
            foreach ([$repoFile, $statusFile, $remainingFile] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
    }

    public function testCommandRequiresAtLeastOneRepository(): void
    {
        $command = new ImportRepositoriesCommand(new class implements ExtensionRepositoryImporterInterface {
            public function import(array $targets, string $catalogPath, string $cacheDirectory, bool $keepCache = false): array
            {
                throw new \LogicException('should not be called');
            }
        });

        self::assertSame(Application::EXIT_INVALID_ARGUMENT, $command->run([]));
    }
}
