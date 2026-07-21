<?php

declare(strict_types=1);

namespace ExtScan\Tests\Unit;

use ExtScan\Command\Application;
use PHPUnit\Framework\TestCase;

final class ApplicationTest extends TestCase
{
    public function testHelpCommandReturnsSuccess(): void
    {
        $application = new Application();

        self::assertSame(Application::EXIT_SUCCESS, $application->run(['bin/extscan', 'help']));
    }

    public function testBuildSymbolsCommandWithoutOutputReturnsInvalidArgument(): void
    {
        $application = new Application();

        self::assertSame(Application::EXIT_INVALID_ARGUMENT, $application->run(['bin/extscan', 'build-symbols']));
    }

    public function testImportReposCommandWithoutRepositoriesReturnsInvalidArgument(): void
    {
        $application = new Application();

        self::assertSame(Application::EXIT_INVALID_ARGUMENT, $application->run(['bin/extscan', 'import-repos']));
    }

    public function testUnknownCommandReturnsInvalidArgumentExitCode(): void
    {
        $application = new Application();

        self::assertSame(Application::EXIT_INVALID_ARGUMENT, $application->run(['bin/extscan', 'unknown']));
    }

    public function testEmptyCommandNameReturnsInvalidArgumentExitCode(): void
    {
        $application = new Application();

        self::assertSame(Application::EXIT_INVALID_ARGUMENT, $application->run(['bin/extscan', '']));
    }
}