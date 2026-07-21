<?php

declare(strict_types=1);

namespace ExtScan\Tests\Unit;

use ExtScan\Command\Application;
use PHPUnit\Framework\TestCase;

final class BuildSymbolsCommandTest extends TestCase
{
    public function testBuildSymbolsCreatesJsonFile(): void
    {
        $outputPath = sys_get_temp_dir() . '/extscan-symbols-' . uniqid('', true) . '.json';

        try {
            $exitCode = Application::main([
                'bin/extscan',
                'build-symbols',
                '--output=' . $outputPath,
            ]);

            self::assertSame(Application::EXIT_SUCCESS, $exitCode);
            self::assertFileExists($outputPath);

            $payload = json_decode((string) file_get_contents($outputPath), true, 512, JSON_THROW_ON_ERROR);

            self::assertArrayHasKey('metadata', $payload);
            self::assertArrayHasKey('extensions', $payload);
            self::assertIsArray($payload['extensions']);
            self::assertNotEmpty($payload['extensions']);
            self::assertArrayNotHasKey('core', $payload['extensions']);
            self::assertArrayNotHasKey('standard', $payload['extensions']);
        } finally {
            if (is_file($outputPath)) {
                unlink($outputPath);
            }
        }
    }
    public function testBuildSymbolsAcceptsSeparatedOutputArgument(): void
    {
        $outputPath = sys_get_temp_dir() . '/extscan-symbols-' . uniqid('', true) . '.json';

        try {
            $exitCode = Application::main([
                'bin/extscan',
                'build-symbols',
                '--output',
                $outputPath,
            ]);

            self::assertSame(Application::EXIT_SUCCESS, $exitCode);
            self::assertFileExists($outputPath);
        } finally {
            if (is_file($outputPath)) {
                unlink($outputPath);
            }
        }
    }

    public function testBuildSymbolsRequiresOutputArgument(): void
    {
        $exitCode = Application::main([
            'bin/extscan',
            'build-symbols',
        ]);

        self::assertSame(Application::EXIT_INVALID_ARGUMENT, $exitCode);
    }
}
