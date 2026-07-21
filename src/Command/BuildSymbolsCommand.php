<?php

declare(strict_types=1);

namespace ExtScan\Command;

use ExtScan\Config\ConfigLoader;
use ExtScan\Symbol\ExtensionSymbolDumper;

final class BuildSymbolsCommand
{
    public function __construct(
        private readonly ConfigLoader $configLoader = new ConfigLoader(),
        private readonly ExtensionSymbolDumper $symbolDumper = new ExtensionSymbolDumper(),
    ) {
    }

    /**
     * @param list<string> $args
     */
    public function run(array $args): int
    {
        $outputPath = null;
        $configPath = null;

        $argumentCount = count($args);

        for ($index = 0; $index < $argumentCount; $index++) {
            $arg = $args[$index];

            if (str_starts_with($arg, '--output=')) {
                $outputPath = substr($arg, strlen('--output='));
                continue;
            }

            if ($arg === '--output' && isset($args[$index + 1])) {
                $outputPath = $args[++$index];
                continue;
            }

            if (str_starts_with($arg, '--config=')) {
                $configPath = substr($arg, strlen('--config='));
                continue;
            }

            if ($arg === '--config' && isset($args[$index + 1])) {
                $configPath = $args[++$index];
            }
        }

        if ($outputPath === null || trim($outputPath) === '') {
            fwrite(STDERR, "Missing required option: --output\n");
            return Application::EXIT_INVALID_ARGUMENT;
        }

        $config = $this->configLoader->load($configPath);
        $payload = $this->symbolDumper->dump($config->ignoredPhpExtensions);
        $normalizedOutputPath = ConfigLoader::normalizeAbsolutePath($outputPath);
        $directory = dirname($normalizedOutputPath);

        if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            fwrite(STDERR, sprintf("Failed to create output directory: %s\n", $directory));
            return Application::EXIT_ERROR;
        }

        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            fwrite(STDERR, "Failed to encode symbol payload as JSON.\n");
            return Application::EXIT_ERROR;
        }

        $result = file_put_contents($normalizedOutputPath, $json . PHP_EOL);
        if ($result === false) {
            fwrite(STDERR, sprintf("Failed to write symbol file: %s\n", $normalizedOutputPath));
            return Application::EXIT_ERROR;
        }

        echo sprintf("Wrote extension symbols to %s\n", $normalizedOutputPath);
        return Application::EXIT_SUCCESS;
    }
}
