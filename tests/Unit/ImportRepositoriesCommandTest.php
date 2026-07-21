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
                $serializedTargets = [];
                foreach ($targets as $target) {
                    $serializedTargets[] = [
                        'label' => $target->label,
                        'repositories' => $target->repositories,
                    ];
                }

                $this->captured->exchangeArray([
                    'targets' => $serializedTargets,
                    'catalog' => $catalogPath,
                    'cache' => $cacheDirectory,
                    'keep_cache' => $keepCache,
                ]);

                return [
                    'catalog_path' => $catalogPath,
                    'imported' => [
                        [
                            'target' => $serializedTargets[0]['label'],
                            'repository' => $serializedTargets[0]['repositories'][0],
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
        } finally {
            if (is_file($repoFile)) {
                unlink($repoFile);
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