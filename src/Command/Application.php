<?php

declare(strict_types=1);

namespace ExtScan\Command;

final class Application
{
    public const EXIT_SUCCESS = 0;
    public const EXIT_ERROR = 1;
    public const EXIT_INVALID_ARGUMENT = 2;

    /**
     * @param list<string> $argv
     */
    public static function main(array $argv): int
    {
        $application = new self();

        return $application->run($argv);
    }

    /**
     * @param list<string> $argv
     */
    public function run(array $argv): int
    {
        $command = $this->resolveCommand($argv);

        if ($command === null) {
            $this->writeError('Invalid command input.');

            return self::EXIT_INVALID_ARGUMENT;
        }

        $args = array_slice($argv, 2);

        return match ($command) {
            'help', '--help', '-h' => $this->renderHelp(),
            'build-symbols' => $this->runBuildSymbolsCommand($args),
            'import-repos' => $this->runImportRepositoriesCommand($args),
            'scan' => $this->runScanCommand($args),
            default => $this->handleUnknownCommand($command),
        };
    }

    /**
     * @param list<string> $argv
     */
    private function resolveCommand(array $argv): ?string
    {
        if ($argv === [] || !isset($argv[1])) {
            return 'help';
        }

        $command = trim($argv[1]);

        if ($command === '') {
            return null;
        }

        return $command;
    }

    private function renderHelp(): int
    {
        $help = <<<TEXT
ExtScan PHP Extension Usage Analyzer

Usage:
  php bin/extscan <command>

Commands:
  help           Show this help message
  build-symbols  Build an extension symbol dictionary
  import-repos   Import extension symbols from source repositories
  scan           Scan a PHP project for extension usage

Exit codes:
  0  Success
  1  General error
  2  Invalid arguments
TEXT;

        $this->writeLine($help);

        return self::EXIT_SUCCESS;
    }

    private function handleUnknownCommand(string $command): int
    {
        $this->writeError(sprintf('Unknown command: %s', $command));
        $this->writeLine('');
        $this->renderHelp();

        return self::EXIT_INVALID_ARGUMENT;
    }

    /**
     * @param list<string> $args
     */
    private function runBuildSymbolsCommand(array $args): int
    {
        $command = new BuildSymbolsCommand();

        return $command->run($args);
    }

    /**
     * @param list<string> $args
     */
    private function runImportRepositoriesCommand(array $args): int
    {
        $command = new ImportRepositoriesCommand();

        return $command->run($args);
    }

    /**
     * @param list<string> $args
     */
    private function runScanCommand(array $args): int
    {
        $command = new ScanCommand();

        return $command->run($args);
    }

    private function writeLine(string $message): void
    {
        echo $message . PHP_EOL;
    }

    private function writeError(string $message): void
    {
        fwrite(STDERR, $message . PHP_EOL);
    }
}