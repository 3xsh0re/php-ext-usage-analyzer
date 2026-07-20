<?php

declare(strict_types=1);

namespace ExtScan\Command;

use ExtScan\Ast\ParseFileException;
use ExtScan\Ast\ParserService;
use ExtScan\Config\ConfigLoader;
use ExtScan\Config\TargetPhpVersionDetector;
use ExtScan\File\LocCounter;
use ExtScan\File\PhpFileCollector;
use ExtScan\File\ScopeClassifier;
use ExtScan\Model\ParseFailure;

final class ScanCommand
{
    public function __construct(
        private readonly ConfigLoader $configLoader = new ConfigLoader(),
        private readonly PhpFileCollector $fileCollector = new PhpFileCollector(),
        private readonly ScopeClassifier $scopeClassifier = new ScopeClassifier(),
        private readonly LocCounter $locCounter = new LocCounter(),
        private readonly TargetPhpVersionDetector $targetPhpVersionDetector = new TargetPhpVersionDetector(),
    ) {
    }

    /**
     * @param list<string> $args
     */
    public function run(array $args): int
    {
        $projectPath = null;
        $configPath = null;
        $explicitTargetPhp = null;

        foreach ($args as $arg) {
            if (str_starts_with($arg, '--project=')) {
                $projectPath = substr($arg, strlen('--project='));
                continue;
            }

            if (str_starts_with($arg, '--config=')) {
                $configPath = substr($arg, strlen('--config='));
                continue;
            }

            if (str_starts_with($arg, '--target-php=')) {
                $explicitTargetPhp = substr($arg, strlen('--target-php='));
            }
        }

        if ($projectPath === null || trim($projectPath) === '') {
            fwrite(STDERR, "Missing required option: --project\n");
            return Application::EXIT_INVALID_ARGUMENT;
        }

        try {
            $normalizedProjectPath = ConfigLoader::normalizeAbsolutePath($projectPath);
            $config = $this->configLoader->load($configPath);
            $targetPhp = $this->targetPhpVersionDetector->detect($normalizedProjectPath, $explicitTargetPhp);
            $parserService = new ParserService($targetPhp['version']);
            $files = $this->fileCollector->collect($normalizedProjectPath, $config);
        } catch (\Throwable $throwable) {
            fwrite(STDERR, $throwable->getMessage() . PHP_EOL);
            return Application::EXIT_ERROR;
        }

        $productionFiles = 0;
        $testFiles = 0;
        $productionLoc = 0;
        $testLoc = 0;
        $filesParsed = 0;

        /** @var array<string, ParseFailure> $parseFailures */
        $parseFailures = [];

        foreach ($files as $file) {
            $scope = $this->scopeClassifier->classify(
                $this->relativePath($normalizedProjectPath, $file),
                $config->testPathPatterns
            );
            $contents = file_get_contents($file);
            if ($contents === false) {
                continue;
            }

            $loc = $this->locCounter->countPhysicalLines($contents);
            if ($scope === 'test') {
                $testFiles++;
                $testLoc += $loc;
            } else {
                $productionFiles++;
                $productionLoc += $loc;
            }

            try {
                $parserService->parseCode($contents, $file);
                $filesParsed++;
            } catch (ParseFileException $exception) {
                $key = $exception->filePath . ':' . ($exception->parseLine ?? 0) . ':' . $exception->getMessage();
                if (!isset($parseFailures[$key])) {
                    $parseFailures[$key] = new ParseFailure(
                        file: $exception->filePath,
                        line: $exception->parseLine ?? 1,
                        message: $exception->getMessage(),
                        targetPhpVersion: $targetPhp['version'],
                    );
                }
            }
        }

        echo sprintf("Target PHP version: %s\n", $targetPhp['version']);
        echo sprintf("Target PHP source: %s\n", $targetPhp['source']);
        if ($targetPhp['warning'] !== null) {
            fwrite(STDERR, $targetPhp['warning'] . PHP_EOL);
        }
        echo sprintf("Files discovered: %d\n", count($files));
        echo sprintf("Files parsed: %d\n", $filesParsed);
        echo sprintf("Parse errors: %d\n", count($parseFailures));
        echo sprintf("Unresolved nodes: %d\n", 0);
        echo sprintf("Production files: %d\n", $productionFiles);
        echo sprintf("Test files: %d\n", $testFiles);
        echo sprintf("Production physical LOC: %d\n", $productionLoc);
        echo sprintf("Test physical LOC: %d\n", $testLoc);

        foreach ($parseFailures as $parseFailure) {
            fwrite(STDERR, sprintf(
                "Parse error in %s:%d [%s] %s\n",
                $parseFailure->normalizedFile(),
                $parseFailure->line,
                $parseFailure->targetPhpVersion,
                $parseFailure->message,
            ));
        }

        foreach ($this->fileCollector->getErrors() as $error) {
            fwrite(STDERR, $error . PHP_EOL);
        }

        return Application::EXIT_SUCCESS;
    }

    private function relativePath(string $rootPath, string $filePath): string
    {
        $normalizedRoot = rtrim(str_replace('\\', '/', $rootPath), '/');
        $normalizedFile = str_replace('\\', '/', $filePath);

        if (str_starts_with($normalizedFile, $normalizedRoot . '/')) {
            return substr($normalizedFile, strlen($normalizedRoot) + 1);
        }

        return $normalizedFile;
    }
}