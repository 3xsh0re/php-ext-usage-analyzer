<?php

declare(strict_types=1);

namespace ExtScan\Tests\Unit;

use ExtScan\Command\Application;
use PHPUnit\Framework\TestCase;

final class ScanCommandTest extends TestCase
{
    public function testScanCommandProcessesProjectFiles(): void
    {
        ob_start();
        $exitCode = Application::main([
            'bin/extscan',
            'scan',
            '--project=' . (__DIR__ . '/../Fixtures/projects/sample-project'),
        ]);
        $output = (string) ob_get_clean();

        self::assertSame(Application::EXIT_SUCCESS, $exitCode);
        self::assertStringContainsString('Target PHP version: 8.0', $output);
        self::assertStringContainsString('Target PHP source: default', $output);
        self::assertStringContainsString('Files discovered: 4', $output);
        self::assertStringContainsString('Files parsed: 4', $output);
        self::assertStringContainsString('Parse errors: 0', $output);
        self::assertStringContainsString('Unresolved nodes: 0', $output);
        self::assertStringContainsString('Production files: 2', $output);
        self::assertStringContainsString('Test files: 2', $output);
    }

    public function testScanCommandContinuesAfterParseError(): void
    {
        ob_start();
        $exitCode = Application::main([
            'bin/extscan',
            'scan',
            '--project=' . (__DIR__ . '/../Fixtures/projects/project-with-parse-error'),
        ]);
        $output = (string) ob_get_clean();

        self::assertSame(Application::EXIT_SUCCESS, $exitCode);
        self::assertStringContainsString('Files discovered: 3', $output);
        self::assertStringContainsString('Files parsed: 2', $output);
        self::assertStringContainsString('Parse errors: 1', $output);
    }

    public function testScanCommandRequiresProjectArgument(): void
    {
        $exitCode = Application::main([
            'bin/extscan',
            'scan',
        ]);

        self::assertSame(Application::EXIT_INVALID_ARGUMENT, $exitCode);
    }

    public function testScanCommandRejectsLegacyPhp5Targets(): void
    {
        $exitCode = Application::main([
            'bin/extscan',
            'scan',
            '--project=' . (__DIR__ . '/../Fixtures/projects/sample-project'),
            '--target-php=5.6',
        ]);

        self::assertSame(Application::EXIT_ERROR, $exitCode);
    }
}