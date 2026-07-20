<?php

declare(strict_types=1);

namespace ExtScan\Tests\Unit;

use ExtScan\Config\ConfigException;
use ExtScan\Config\ConfigLoader;
use PHPUnit\Framework\TestCase;

final class ConfigLoaderTest extends TestCase
{
    public function testMissingConfigUsesDefaults(): void
    {
        $loader = new ConfigLoader();

        $config = $loader->load('tests/Fixtures/does-not-exist.json');

        self::assertSame(['php', 'inc', 'phtml', 'module'], $config->fileExtensions);
        self::assertNotNull($config->configPath);
        self::assertStringContainsString('/tests/Fixtures/does-not-exist.json', $config->configPath);
    }

    public function testCliOverridesTakePriorityOverConfigFile(): void
    {
        $loader = new ConfigLoader();

        $config = $loader->load(
            __DIR__ . '/../Fixtures/config/custom-config.json',
            ['count_method_calls' => false, 'ignored_php_extensions' => ['curl']]
        );

        self::assertFalse($config->countMethodCalls);
        self::assertSame(['curl'], $config->ignoredPhpExtensions);
        self::assertSame(['php', 'phpt'], $config->fileExtensions);
    }

    public function testInvalidJsonProducesClearException(): void
    {
        $loader = new ConfigLoader();

        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('Invalid JSON');

        $loader->load(__DIR__ . '/../Fixtures/config/invalid-config.json');
    }

    public function testPathNormalizationReturnsAbsoluteForwardSlashPath(): void
    {
        $path = ConfigLoader::normalizeAbsolutePath('.\\tests\\Fixtures\\config\\custom-config.json');

        self::assertStringContainsString('/tests/Fixtures/config/custom-config.json', $path);
        self::assertStringNotContainsString('\\', $path);
    }
}