<?php

declare(strict_types=1);

namespace ExtScan\Command;

use ExtScan\Ast\ExtensionUsageVisitor;
use ExtScan\Ast\NameResolutionService;
use ExtScan\Ast\ParseFileException;
use ExtScan\Ast\ParserService;
use ExtScan\Ast\ProjectDefinitionIndex;
use ExtScan\Ast\ProjectDefinitionVisitor;
use ExtScan\Ast\PropertyTypeIndex;
use ExtScan\Ast\PropertyTypeVisitor;
use ExtScan\Classification\ExtensionClassificationCatalog;
use ExtScan\Composer\ComposerExtensionAnalyzer;
use ExtScan\Config\ConfigLoader;
use ExtScan\Config\TargetPhpVersionDetector;
use ExtScan\File\LocCounter;
use ExtScan\File\PhpFileCollector;
use ExtScan\File\ScopeClassifier;
use ExtScan\Model\ParseFailure;
use ExtScan\Model\UnresolvedCall;
use ExtScan\Report\CallSiteCollection;
use ExtScan\Report\CsvReporter;
use ExtScan\Report\JsonReporter;
use ExtScan\Report\SummaryBuilder;
use ExtScan\Symbol\ExtensionIndex;
use ExtScan\Symbol\SymbolFileLoader;
use ExtScan\Symbol\SymbolWarningFilter;
use PhpParser\Node;
use PhpParser\NodeTraverser;

final class ScanCommand
{
    private const UNCLASSIFIED_SUPPLEMENT_PATH = 'resources/classification/ext-unclassified.json';
    private const DEFAULT_SYMBOL_CATALOG_PATH = 'resources/symbols/ext-symbols.json';

    public function __construct(
        private readonly ConfigLoader $configLoader = new ConfigLoader(),
        private readonly PhpFileCollector $fileCollector = new PhpFileCollector(),
        private readonly ScopeClassifier $scopeClassifier = new ScopeClassifier(),
        private readonly LocCounter $locCounter = new LocCounter(),
        private readonly TargetPhpVersionDetector $targetPhpVersionDetector = new TargetPhpVersionDetector(),
        private readonly CsvReporter $csvReporter = new CsvReporter(),
        private readonly JsonReporter $jsonReporter = new JsonReporter(),
        private readonly SummaryBuilder $summaryBuilder = new SummaryBuilder(),
        private readonly SymbolFileLoader $symbolFileLoader = new SymbolFileLoader(),
        private readonly ComposerExtensionAnalyzer $composerExtensionAnalyzer = new ComposerExtensionAnalyzer(),
        private readonly ExtensionClassificationCatalog $classificationCatalog = new ExtensionClassificationCatalog([], null),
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
        $outputPath = 'output';
        $symbolsPath = null;
        $withDiagnostics = false;

        $argumentCount = count($args);

        for ($index = 0; $index < $argumentCount; $index++) {
            $arg = $args[$index];

            if (str_starts_with($arg, '--project=')) {
                $projectPath = substr($arg, strlen('--project='));
                continue;
            }

            if ($arg === '--project' && isset($args[$index + 1])) {
                $projectPath = $args[++$index];
                continue;
            }

            if (str_starts_with($arg, '--config=')) {
                $configPath = substr($arg, strlen('--config='));
                continue;
            }

            if ($arg === '--config' && isset($args[$index + 1])) {
                $configPath = $args[++$index];
                continue;
            }

            if (str_starts_with($arg, '--target-php=')) {
                $explicitTargetPhp = substr($arg, strlen('--target-php='));
                continue;
            }

            if ($arg === '--target-php' && isset($args[$index + 1])) {
                $explicitTargetPhp = $args[++$index];
                continue;
            }

            if (str_starts_with($arg, '--output=')) {
                $outputPath = substr($arg, strlen('--output='));
                continue;
            }

            if ($arg === '--output' && isset($args[$index + 1])) {
                $outputPath = $args[++$index];
                continue;
            }

            if (str_starts_with($arg, '--symbols=')) {
                $symbolsPath = substr($arg, strlen('--symbols='));
                continue;
            }

            if ($arg === '--symbols' && isset($args[$index + 1])) {
                $symbolsPath = $args[++$index];
                continue;
            }

            if ($arg === '--with-diagnostics') {
                $withDiagnostics = true;
            }
        }

        if ($projectPath === null || trim($projectPath) === '') {
            fwrite(STDERR, "Missing required option: --project\n");
            return Application::EXIT_INVALID_ARGUMENT;
        }

        try {
            $normalizedProjectPath = ConfigLoader::normalizeAbsolutePath($projectPath);
            $normalizedOutputPath = ConfigLoader::normalizeAbsolutePath($outputPath);
            $config = $this->configLoader->load($configPath);
            $targetPhp = $this->targetPhpVersionDetector->detect($normalizedProjectPath, $explicitTargetPhp);
            $parserService = new ParserService($targetPhp['version']);
            $resolver = new NameResolutionService();
            $files = $this->fileCollector->collect($normalizedProjectPath, $config);
            $symbolCatalog = $this->loadSymbolCatalog($symbolsPath);
            $symbolIndex = $symbolCatalog['index'];
            $extensions = $symbolCatalog['extensions'];
            $composerStats = $this->composerExtensionAnalyzer->analyze($normalizedProjectPath);
            $classificationCatalog = $this->loadClassificationCatalog();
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
        /** @var array<string, string> $scopeByFile */
        $scopeByFile = [];

        foreach ($files as $file) {
            $scope = $this->scopeClassifier->classify(
                $this->relativePath($normalizedProjectPath, $file),
                $config->testPathPatterns
            );
            $scopeByFile[$file] = $scope;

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
        }

        $projectDefinitions = new ProjectDefinitionIndex();
        foreach ($files as $file) {
            $resolvedStatements = $this->parseResolvedFile($file, $parserService, $resolver, $parseFailures, $targetPhp['version']);
            if ($resolvedStatements === null) {
                continue;
            }

            $filesParsed++;
            $this->traverse($resolvedStatements, new ProjectDefinitionVisitor($projectDefinitions));
        }

        $propertyTypeIndex = new PropertyTypeIndex();
        foreach ($files as $file) {
            $resolvedStatements = $this->parseResolvedFile($file, $parserService, $resolver, $parseFailures, $targetPhp['version']);
            if ($resolvedStatements === null) {
                continue;
            }

            $this->traverse($resolvedStatements, new PropertyTypeVisitor($propertyTypeIndex));
        }

        $callSiteCollection = new CallSiteCollection();
        /** @var array<string, array<string, scalar|null>> $unresolvedRows */
        $unresolvedRows = [];

        foreach ($files as $file) {
            $resolvedStatements = $this->parseResolvedFile($file, $parserService, $resolver, $parseFailures, $targetPhp['version']);
            if ($resolvedStatements === null) {
                continue;
            }

            $usageVisitor = new ExtensionUsageVisitor(
                extensionIndex: $symbolIndex,
                projectDefinitions: $projectDefinitions,
                file: $file,
                scope: $scopeByFile[$file] ?? 'production',
                propertyTypeIndex: $propertyTypeIndex,
            );

            $this->traverse($resolvedStatements, $usageVisitor);
            $callSiteCollection->addAll($usageVisitor->getCallSites());

            foreach ($usageVisitor->getUnresolvedCalls() as $unresolvedCall) {
                $row = $this->unresolvedCallToRow($unresolvedCall);
                $unresolvedRows[$this->unresolvedRowKey($row)] = $row;
            }
        }

        $callSites = $callSiteCollection->all();
        $autoUnclassifiedExtensions = $this->collectAutoUnclassifiedExtensions($callSites, $classificationCatalog);
        if ($autoUnclassifiedExtensions !== []) {
            $classificationCatalog = $this->persistAutoUnclassifiedExtensions($classificationCatalog, $autoUnclassifiedExtensions);
        }

        $summary = $this->summaryBuilder->build($callSites, $extensions, $productionLoc, $classificationCatalog);
        ksort($unresolvedRows);
        $unresolvedRows = array_values($unresolvedRows);

        $parseFailureRows = array_map(
            static fn (ParseFailure $failure): array => [
                'file' => $failure->normalizedFile(),
                'line' => $failure->line,
                'message' => $failure->message,
                'target_php_version' => $failure->targetPhpVersion,
            ],
            array_values($parseFailures)
        );

        $warningPartition = (new SymbolWarningFilter())->partition($symbolIndex->getWarnings());
        $symbolWarnings = $warningPartition['emitted'];
        $suppressedSymbolWarnings = $warningPartition['suppressed'];
        $suppressedSymbolWarningPairs = $warningPartition['suppressed_pairs'];

        $metadata = [
            'project' => str_replace('\\', '/', $normalizedProjectPath),
            'git_commit' => null,
            'scan_time' => date('c'),
            'analyzer_php_version' => PHP_VERSION,
            'php_parser_version' => '5.x',
            'target_php_version' => $targetPhp['version'],
            'target_php_source' => $targetPhp['source'],
            'symbol_dictionary' => $symbolCatalog['active_symbol_dictionary'],
            'builtin_symbol_dictionary' => $symbolCatalog['builtin_symbol_dictionary'],
            'symbol_dictionary_sources' => $symbolCatalog['symbol_dictionary_sources'],
            'files_discovered' => count($files),
            'files_parsed' => $filesParsed,
            'parse_errors' => count($parseFailures),
            'production_physical_loc' => $productionLoc,
            'test_physical_loc' => $testLoc,
            'call_sites' => count($callSites),
            'extensions_observed' => count(array_filter($summary, static fn (array $row): bool => $row['status'] !== 'NOT_OBSERVED')),
            'unresolved_calls' => count($unresolvedRows),
            'symbol_ambiguity_warnings' => count($symbolWarnings),
            'symbol_ambiguity_warnings_total' => count($symbolWarnings) + count($suppressedSymbolWarnings),
            'symbol_ambiguity_warnings_suppressed' => count($suppressedSymbolWarnings),
            'diagnostic_reports_written' => $withDiagnostics,
            'composer_report_path' => $composerStats['rows'] !== [] ? str_replace('\\', '/', $normalizedOutputPath . '/composer-extensions.csv') : null,
            'parse_errors_report_path' => $parseFailureRows !== [] ? str_replace('\\', '/', $normalizedOutputPath . '/parse-errors.csv') : null,
            'unresolved_report_path' => $withDiagnostics && $unresolvedRows !== [] ? str_replace('\\', '/', $normalizedOutputPath . '/unresolved.csv') : null,
            'symbol_ambiguity_warnings_path' => $withDiagnostics && $symbolWarnings !== [] ? str_replace('\\', '/', $normalizedOutputPath . '/symbol-warnings.txt') : null,
            'symbol_ambiguity_suppressed_pairs_path' => $withDiagnostics && $suppressedSymbolWarningPairs !== [] ? str_replace('\\', '/', $normalizedOutputPath . '/symbol-warning-suppressed-pairs.csv') : null,
            'excluded_directories' => $config->excludeDirectories,
            'composer_json_path' => $composerStats['composer_json_path'],
            'composer_lock_path' => $composerStats['composer_lock_path'],
            'composer_declared_extensions' => $composerStats['declared_extensions'],
            'composer_declared_dev_extensions' => $composerStats['declared_dev_extensions'],
            'composer_locked_extensions' => $composerStats['locked_extensions'],
            'classification_source_workbook' => $classificationCatalog->sourceWorkbook(),
            'classification_supplement_path' => str_replace('\\', '/', dirname(__DIR__, 2) . '/' . self::UNCLASSIFIED_SUPPLEMENT_PATH),
            'unclassified_observed_extensions' => $autoUnclassifiedExtensions,
        ];

        try {
            $this->writeReports(
                outputPath: $normalizedOutputPath,
                callSites: $callSites,
                summary: $summary,
                unresolvedRows: $unresolvedRows,
                parseFailureRows: $parseFailureRows,
                metadata: $metadata,
                composerRows: $composerStats['rows'],
                symbolWarnings: $symbolWarnings,
                suppressedSymbolWarningPairs: $suppressedSymbolWarningPairs,
                withDiagnostics: $withDiagnostics,
            );
        } catch (\Throwable $throwable) {
            fwrite(STDERR, $throwable->getMessage() . PHP_EOL);
            return Application::EXIT_ERROR;
        }

        echo sprintf("Target PHP version: %s\n", $targetPhp['version']);
        echo sprintf("Target PHP source: %s\n", $targetPhp['source']);
        if ($targetPhp['warning'] !== null) {
            fwrite(STDERR, $targetPhp['warning'] . PHP_EOL);
        }
        echo sprintf("Files discovered: %d\n", count($files));
        echo sprintf("Files parsed: %d\n", $filesParsed);
        echo sprintf("Parse errors: %d\n", count($parseFailures));
        echo sprintf("Call sites: %d\n", count($callSites));
        echo sprintf("Extensions observed: %d\n", $metadata['extensions_observed']);
        echo sprintf("Composer declared extensions: %d\n", count($composerStats['declared_extensions']) + count($composerStats['declared_dev_extensions']));
        echo sprintf("Composer locked extensions: %d\n", count($composerStats['locked_extensions']));
        echo sprintf("Auto-unclassified extensions: %d\n", count($autoUnclassifiedExtensions));
        echo sprintf("Unresolved nodes: %d\n", count($unresolvedRows));
        echo sprintf("Raw symbol ambiguity warnings: %d\n", count($symbolWarnings) + count($suppressedSymbolWarnings));
        echo sprintf("Symbol ambiguity warnings: %d\n", count($symbolWarnings));
        echo sprintf("Suppressed common ambiguity warnings: %d\n", count($suppressedSymbolWarnings));
        echo sprintf("Production files: %d\n", $productionFiles);
        echo sprintf("Test files: %d\n", $testFiles);
        echo sprintf("Production physical LOC: %d\n", $productionLoc);
        echo sprintf("Test physical LOC: %d\n", $testLoc);
        echo sprintf("Output: %s\n", str_replace('\\', '/', $normalizedOutputPath));

        foreach ($parseFailures as $parseFailure) {
            fwrite(STDERR, sprintf(
                "Parse error in %s:%d [%s] %s\n",
                $parseFailure->normalizedFile(),
                $parseFailure->line,
                $parseFailure->targetPhpVersion,
                $parseFailure->message,
            ));
        }

        if ($symbolWarnings !== []) {
            if ($withDiagnostics) {
                fwrite(STDERR, sprintf(
                    "Detected %d non-suppressed ambiguous symbol definitions. See %s%s",
                    count($symbolWarnings),
                    str_replace('\\', '/', $normalizedOutputPath . '/symbol-warnings.txt'),
                    PHP_EOL,
                ));
            } else {
                fwrite(STDERR, sprintf(
                    "Detected %d non-suppressed ambiguous symbol definitions. Re-run with --with-diagnostics to export details.%s",
                    count($symbolWarnings),
                    PHP_EOL,
                ));
            }
        }

        if ($suppressedSymbolWarnings !== []) {
            if ($withDiagnostics) {
                fwrite(STDERR, sprintf(
                    "Suppressed %d common-pair ambiguity warnings. See %s%s",
                    count($suppressedSymbolWarnings),
                    str_replace('\\', '/', $normalizedOutputPath . '/symbol-warning-suppressed-pairs.csv'),
                    PHP_EOL,
                ));
            } else {
                fwrite(STDERR, sprintf(
                    "Suppressed %d common-pair ambiguity warnings. Re-run with --with-diagnostics to export pair stats.%s",
                    count($suppressedSymbolWarnings),
                    PHP_EOL,
                ));
            }
        }

        foreach ($this->fileCollector->getErrors() as $error) {
            fwrite(STDERR, $error . PHP_EOL);
        }

        return Application::EXIT_SUCCESS;
    }

    /**
     * @param list<\ExtScan\Model\CallSite> $callSites
     * @param list<array<string, mixed>> $summary
     * @param list<array<string, scalar|null>> $unresolvedRows
     * @param list<array<string, scalar|null>> $parseFailureRows
     * @param array<string, mixed> $metadata
     * @param list<array<string, scalar|null>> $composerRows
     * @param list<string> $symbolWarnings
     * @param list<array{pair: string, count: int}> $suppressedSymbolWarningPairs
     */
    private function writeReports(
        string $outputPath,
        array $callSites,
        array $summary,
        array $unresolvedRows,
        array $parseFailureRows,
        array $metadata,
        array $composerRows,
        array $symbolWarnings,
        array $suppressedSymbolWarningPairs,
        bool $withDiagnostics,
    ): void {
        $callSiteRows = array_map(
            static fn ($callSite): array => [
                'extension' => $callSite->extension,
                'symbol' => $callSite->symbol,
                'file' => str_replace('\\', '/', $callSite->file),
                'line' => $callSite->line,
                'file_position' => $callSite->filePosition,
                'node_type' => $callSite->nodeType,
                'scope' => $callSite->scope,
                'confidence' => $callSite->confidence,
                'evidence_source' => $callSite->evidenceSource,
            ],
            $callSites
        );

        $this->csvReporter->write($outputPath . '/call-sites.csv', [
            'extension', 'symbol', 'file', 'line', 'file_position', 'node_type', 'scope', 'confidence', 'evidence_source',
        ], $callSiteRows);

        $this->csvReporter->write($outputPath . '/summary.csv', [
            'extension', 'channel', 'category', 'boundary_class', 'peer_type', 'external_component', 'impl_lang',
            'invocation_surface', 'evidence_sources', 'status', 'production_calls', 'test_calls', 'production_files', 'test_files',
            'unique_symbols', 'calls_per_kloc', 'exact_calls', 'local_inferred_calls',
        ], $summary);

        if ($composerRows !== []) {
            $this->csvReporter->write($outputPath . '/composer-extensions.csv', [
                'source_file', 'section', 'scope', 'extension', 'constraint', 'package_name', 'package_version',
            ], $composerRows);
        } else {
            $this->deleteReportIfExists($outputPath . '/composer-extensions.csv');
        }

        if ($parseFailureRows !== []) {
            $this->csvReporter->write($outputPath . '/parse-errors.csv', [
                'file', 'line', 'message', 'target_php_version',
            ], $parseFailureRows);
        } else {
            $this->deleteReportIfExists($outputPath . '/parse-errors.csv');
        }

        $this->jsonReporter->write($outputPath . '/metadata.json', $metadata);

        if ($withDiagnostics && $unresolvedRows !== []) {
            $this->csvReporter->write($outputPath . '/unresolved.csv', [
                'file', 'line', 'node_type', 'scope', 'reason', 'expression',
            ], $unresolvedRows);
        } else {
            $this->deleteReportIfExists($outputPath . '/unresolved.csv');
        }

        if ($withDiagnostics && $symbolWarnings !== []) {
            file_put_contents($outputPath . '/symbol-warnings.txt', implode(PHP_EOL, $symbolWarnings) . PHP_EOL);
        } else {
            $this->deleteReportIfExists($outputPath . '/symbol-warnings.txt');
        }

        if ($withDiagnostics && $suppressedSymbolWarningPairs !== []) {
            $this->csvReporter->write($outputPath . '/symbol-warning-suppressed-pairs.csv', [
                'pair', 'count',
            ], $suppressedSymbolWarningPairs);
        } else {
            $this->deleteReportIfExists($outputPath . '/symbol-warning-suppressed-pairs.csv');
        }
    }


    private function deleteReportIfExists(string $path): void
    {
        if (is_file($path)) {
            unlink($path);
        }
    }
    /**
     * @return array{index: ExtensionIndex, extensions: list<string>, active_symbol_dictionary: string, builtin_symbol_dictionary: string, symbol_dictionary_sources: list<string>}
     */
    private function loadSymbolCatalog(?string $symbolsPath): array
    {
        $builtinPath = ConfigLoader::normalizeAbsolutePath(dirname(__DIR__, 2) . '/' . self::DEFAULT_SYMBOL_CATALOG_PATH);
        $paths = [$builtinPath];

        if ($symbolsPath !== null && trim($symbolsPath) !== '') {
            $paths[] = ConfigLoader::normalizeAbsolutePath($symbolsPath);
        }

        $index = $this->symbolFileLoader->loadMerged($paths);
        $extensions = $this->loadExtensionsFromCatalogPaths($paths);
        $activePath = end($paths);

        return [
            'index' => $index,
            'extensions' => $extensions,
            'active_symbol_dictionary' => str_replace('\\', '/', is_string($activePath) ? $activePath : $builtinPath),
            'builtin_symbol_dictionary' => str_replace('\\', '/', $builtinPath),
            'symbol_dictionary_sources' => array_map(static fn (string $path): string => str_replace('\\', '/', $path), $paths),
        ];
    }

    /**
     * @param list<string> $paths
     * @return list<string>
     */
    private function loadExtensionsFromCatalogPaths(array $paths): array
    {
        $extensions = [];

        foreach ($paths as $path) {
            $payload = $this->symbolFileLoader->loadPayload($path);
            if (!is_array($payload['extensions'] ?? null)) {
                continue;
            }

            foreach (array_keys($payload['extensions']) as $extension) {
                $extensions[strtolower((string) $extension)] = true;
            }
        }

        $names = array_keys($extensions);
        sort($names);

        return $names;
    }

    private function loadClassificationCatalog(): ExtensionClassificationCatalog
    {
        if ($this->classificationCatalog->sourceWorkbook() !== null) {
            return $this->classificationCatalog;
        }

        return ExtensionClassificationCatalog::loadDefault();
    }

    /**
     * @param list<\ExtScan\Model\CallSite> $callSites
     * @return list<string>
     */
    private function collectAutoUnclassifiedExtensions(array $callSites, ExtensionClassificationCatalog $classificationCatalog): array
    {
        $unclassified = [];

        foreach ($callSites as $callSite) {
            $extension = ExtensionClassificationCatalog::normalizeExtensionName($callSite->extension);
            if ($classificationCatalog->hasClassification($extension)) {
                continue;
            }

            $unclassified[$extension] = true;
        }

        $extensions = array_keys($unclassified);
        sort($extensions);

        return $extensions;
    }

    /**
     * @param list<string> $extensions
     */
    private function persistAutoUnclassifiedExtensions(
        ExtensionClassificationCatalog $classificationCatalog,
        array $extensions,
    ): ExtensionClassificationCatalog {
        $supplementPath = dirname(__DIR__, 2) . '/' . self::UNCLASSIFIED_SUPPLEMENT_PATH;
        $directory = dirname($supplementPath);
        if (!is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        $existing = ExtensionClassificationCatalog::loadFromPath($supplementPath);
        $records = $existing->rawExtensions();

        foreach ($extensions as $extension) {
            $normalized = ExtensionClassificationCatalog::normalizeExtensionName($extension);
            if (isset($records[$normalized])) {
                continue;
            }

            $records[$normalized] = ExtensionClassificationCatalog::createPlaceholderRecord($normalized);
        }

        ksort($records);
        $payload = [
            'source_workbook' => null,
            'generated_at' => date('Y-m-d'),
            'description' => 'Auto-recorded fallback classifications for observed extensions missing from the primary workbook.',
            'extensions' => $records,
        ];

        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($json !== false) {
            file_put_contents($supplementPath, $json . PHP_EOL);
        }

        return $classificationCatalog->withOverrides($records);
    }

    /**
     * @param list<Node\Stmt> $statements
     */
    private function traverse(array $statements, object $visitor): void
    {
        $traverser = new NodeTraverser();
        $traverser->addVisitor($visitor);
        $traverser->traverse($statements);
    }

    /**
     * @return list<Node\Stmt>|null
     */
    private function parseResolvedFile(
        string $file,
        ParserService $parserService,
        NameResolutionService $resolver,
        array &$parseFailures,
        string $targetPhpVersion,
    ): ?array {
        $contents = file_get_contents($file);
        if ($contents === false) {
            return null;
        }

        try {
            return $resolver->resolve($parserService->parseCode($contents, $file));
        } catch (ParseFileException $exception) {
            $this->recordParseFailure($parseFailures, $exception, $targetPhpVersion);
            return null;
        }
    }

    /**
     * @param array<string, ParseFailure> $parseFailures
     */
    private function recordParseFailure(array &$parseFailures, ParseFileException $exception, string $targetPhpVersion): void
    {
        $key = $exception->filePath . ':' . ($exception->parseLine ?? 0) . ':' . $exception->getMessage();
        if (isset($parseFailures[$key])) {
            return;
        }

        $parseFailures[$key] = new ParseFailure(
            file: $exception->filePath,
            line: $exception->parseLine ?? 1,
            message: $exception->getMessage(),
            targetPhpVersion: $targetPhpVersion,
        );
    }

    /**
     * @return array<string, scalar|null>
     */
    private function unresolvedCallToRow(UnresolvedCall $unresolvedCall): array
    {
        return [
            'file' => $unresolvedCall->normalizedFile(),
            'line' => $unresolvedCall->line,
            'node_type' => $unresolvedCall->nodeType,
            'scope' => $unresolvedCall->scope,
            'reason' => $unresolvedCall->reason,
            'expression' => $unresolvedCall->expression,
        ];
    }

    /**
     * @param array<string, scalar|null> $row
     */
    private function unresolvedRowKey(array $row): string
    {
        return implode(':', [
            (string) ($row['file'] ?? ''),
            (string) ($row['line'] ?? ''),
            (string) ($row['node_type'] ?? ''),
            (string) ($row['scope'] ?? ''),
            (string) ($row['reason'] ?? ''),
            (string) ($row['expression'] ?? ''),
        ]);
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


