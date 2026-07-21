<?php

declare(strict_types=1);

namespace ExtScan\Tests\Unit;

use ExtScan\Symbol\SymbolCatalogEditor;
use PHPUnit\Framework\TestCase;

final class SymbolCatalogEditorTest extends TestCase
{
    public function testMergeExtensionAppendsFunctionsMethodsAndMetadata(): void
    {
        $catalogPath = sys_get_temp_dir() . '/extscan-catalog-' . uniqid('', true) . '.json';
        $editor = new SymbolCatalogEditor();

        try {
            file_put_contents($catalogPath, json_encode([
                'metadata' => ['source' => 'fixture'],
                'extensions' => [
                    'sampleext' => [
                        'version' => false,
                        'functions' => ['sampleext_ping'],
                        'classes' => [
                            'SampleExtClient' => [
                                'methods' => ['connect'],
                            ],
                        ],
                        'source_repositories' => ['https://github.com/example/old.git'],
                    ],
                ],
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL);

            $editor->mergeExtension($catalogPath, 'sampleext', [
                'version' => 'v2.0.0',
                'functions' => ['sampleext_info'],
                'classes' => [
                    'SampleExtClient' => [
                        'methods' => ['disconnect'],
                    ],
                    'SampleNativeOnly' => [
                        'methods' => [],
                    ],
                ],
                'source_repositories' => ['https://github.com/example/new.git'],
                'source_references' => ['v2.0.0'],
                'symbol_sources' => ['stub', 'c_macros'],
            ]);

            $payload = json_decode((string) file_get_contents($catalogPath), true, 512, JSON_THROW_ON_ERROR);

            self::assertSame('repository-import', $payload['metadata']['last_updated_by']);
            self::assertSame('v2.0.0', $payload['extensions']['sampleext']['version']);
            self::assertSame(['sampleext_info', 'sampleext_ping'], $payload['extensions']['sampleext']['functions']);
            self::assertSame(['connect', 'disconnect'], $payload['extensions']['sampleext']['classes']['SampleExtClient']['methods']);
            self::assertSame(
                ['https://github.com/example/new.git', 'https://github.com/example/old.git'],
                $payload['extensions']['sampleext']['source_repositories']
            );
            self::assertSame(['v2.0.0'], $payload['extensions']['sampleext']['source_references']);
            self::assertSame(['c_macros', 'stub'], $payload['extensions']['sampleext']['symbol_sources']);
        } finally {
            if (is_file($catalogPath)) {
                unlink($catalogPath);
            }
        }
    }
}