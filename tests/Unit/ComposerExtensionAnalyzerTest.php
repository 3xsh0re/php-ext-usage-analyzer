<?php

declare(strict_types=1);

namespace ExtScan\Tests\Unit;

use ExtScan\Composer\ComposerExtensionAnalyzer;
use PHPUnit\Framework\TestCase;

final class ComposerExtensionAnalyzerTest extends TestCase
{
    public function testAnalyzeCollectsDeclaredAndLockedExtensions(): void
    {
        $analyzer = new ComposerExtensionAnalyzer();
        $result = $analyzer->analyze(__DIR__ . '/../Fixtures/projects/project-with-composer');

        self::assertStringEndsWith('/composer.json', (string) $result['composer_json_path']);
        self::assertStringEndsWith('/composer.lock', (string) $result['composer_lock_path']);
        self::assertSame(['curl', 'intl'], $result['declared_extensions']);
        self::assertSame(['xdebug'], $result['declared_dev_extensions']);
        self::assertSame(['curl', 'intl', 'mbstring', 'pcntl', 'xdebug'], $result['locked_extensions']);
        self::assertNotEmpty($result['rows']);

        $serializedRows = json_encode($result['rows'], JSON_THROW_ON_ERROR);
        self::assertStringContainsString('composer.json', $serializedRows);
        self::assertStringContainsString('composer.lock', $serializedRows);
        self::assertStringContainsString('mbstring', $serializedRows);

        $packageNames = array_values(array_filter(array_map(
            static fn (array $row): ?string => is_string($row['package_name'] ?? null) ? $row['package_name'] : null,
            $result['rows']
        )));
        self::assertContains('vendor/runtime-package', $packageNames);
        self::assertContains('vendor/dev-package', $packageNames);
    }
}
