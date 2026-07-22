<?php

declare(strict_types=1);

namespace ExtScan\Tests\Unit;

use ExtScan\Command\Application;
use PHPUnit\Framework\TestCase;

final class ScanCommandTest extends TestCase
{
    public function testScanCommandUsesBuiltinOfflineCatalogByDefault(): void
    {
        $outputDir = sys_get_temp_dir() . '/extscan-output-' . uniqid('builtin-', true);

        try {
            ob_start();
            $exitCode = Application::main([
                'bin/extscan',
                'scan',
                '--project=' . (__DIR__ . '/../Fixtures/projects/sample-project'),
                '--output=' . $outputDir,
            ]);
            $output = (string) ob_get_clean();

            self::assertSame(Application::EXIT_SUCCESS, $exitCode);
            self::assertStringContainsString('Call sites: 6', $output);
            self::assertStringContainsString('Extensions observed: 2', $output);

            $callSites = (string) file_get_contents($outputDir . '/call-sites.csv');
            self::assertStringContainsString('evidence_source', $callSites);
            self::assertStringContainsString('curl,curl_exec', $callSites);
            self::assertStringContainsString('curl,curl_init', $callSites);
            self::assertStringContainsString('redis,"new Redis"', $callSites);
            self::assertStringContainsString('redis,Redis::set', $callSites);
            self::assertStringContainsString('redis,Redis::get', $callSites);
            self::assertStringNotContainsString('intl,', $callSites);

            $summary = (string) file_get_contents($outputDir . '/summary.csv');
            self::assertStringContainsString('curl,bundled,http-client,CLIB,,libcurl,C,direct_call,function_call,USED,2,1,1,1,2', $summary);
            self::assertStringContainsString('redis,pecl,database,PEER,cache,"Redis server",C,direct_call|unserialize_handler|lifecycle_hook,inferred_method_call|object_instantiation,USED,3,0,1,0,3', $summary);

            $metadata = json_decode((string) file_get_contents($outputDir . '/metadata.json'), true, 512, JSON_THROW_ON_ERROR);
            self::assertStringEndsWith('/resources/symbols/ext-symbols.json', (string) $metadata['symbol_dictionary']);
            self::assertStringEndsWith('/resources/symbols/ext-symbols.json', (string) $metadata['builtin_symbol_dictionary']);
            self::assertCount(1, $metadata['symbol_dictionary_sources']);
        } finally {
            $this->deleteDirectory($outputDir);
        }
    }

    public function testScanCommandProcessesProjectFiles(): void
    {
        $outputDir = sys_get_temp_dir() . '/extscan-output-' . uniqid('', true);

        try {
            ob_start();
            $exitCode = Application::main([
                'bin/extscan',
                'scan',
                '--project=' . (__DIR__ . '/../Fixtures/projects/sample-project'),
                '--symbols=' . (__DIR__ . '/../Fixtures/symbols/sample-symbols.json'),
                '--output=' . $outputDir,
            ]);
            $output = (string) ob_get_clean();

            self::assertSame(Application::EXIT_SUCCESS, $exitCode);
            self::assertStringContainsString('Target PHP version: 8.0', $output);
            self::assertStringContainsString('Target PHP source: default', $output);
            self::assertStringContainsString('Files discovered: 4', $output);
            self::assertStringContainsString('Files parsed: 4', $output);
            self::assertStringContainsString('Parse errors: 0', $output);
            self::assertStringContainsString('Call sites: 7', $output);
            self::assertStringContainsString('Extensions observed: 3', $output);
            self::assertStringContainsString('Composer declared extensions: 0', $output);
            self::assertStringContainsString('Composer locked extensions: 0', $output);
            self::assertStringContainsString('Unresolved nodes: 0', $output);
            self::assertStringContainsString('Production files: 2', $output);
            self::assertStringContainsString('Test files: 2', $output);
            self::assertFileExists($outputDir . '/call-sites.csv');
            self::assertFileExists($outputDir . '/summary.csv');
            self::assertFileExists($outputDir . '/metadata.json');
            self::assertFileDoesNotExist($outputDir . '/composer-extensions.csv');
            self::assertFileDoesNotExist($outputDir . '/unresolved.csv');
            self::assertFileDoesNotExist($outputDir . '/parse-errors.csv');
            self::assertFileDoesNotExist($outputDir . '/symbol-warnings.txt');
            self::assertFileDoesNotExist($outputDir . '/symbol-warning-suppressed-pairs.csv');

            $callSites = (string) file_get_contents($outputDir . '/call-sites.csv');
            self::assertStringContainsString('evidence_source', $callSites);
            self::assertStringContainsString('curl,curl_exec', $callSites);
            self::assertStringContainsString('curl,curl_init', $callSites);
            self::assertStringContainsString('intl,Normalizer::normalize', $callSites);
            self::assertStringContainsString('redis,"new Redis"', $callSites);
            self::assertStringContainsString('redis,Redis::set', $callSites);
            self::assertStringContainsString('redis,Redis::get', $callSites);

            $summary = (string) file_get_contents($outputDir . '/summary.csv');
            self::assertStringContainsString('curl,bundled,http-client,CLIB,,libcurl,C,direct_call,function_call,USED,2,1,1,1,2', $summary);
            self::assertStringContainsString('redis,pecl,database,PEER,cache,"Redis server",C,direct_call|unserialize_handler|lifecycle_hook,inferred_method_call|object_instantiation,USED,3,0,1,0,3', $summary);
            self::assertStringContainsString('intl,bundled,string-text-encoding,CLIB,,ICU,C,direct_call,static_call,USED,1,0,1,0,1', $summary);
            self::assertStringContainsString('redis,pecl,database,PEER,cache,"Redis server",C,direct_call|unserialize_handler|lifecycle_hook,inferred_method_call|object_instantiation,USED,3,0,1,0,3', $summary);

            $metadata = json_decode((string) file_get_contents($outputDir . '/metadata.json'), true, 512, JSON_THROW_ON_ERROR);
            self::assertSame(4, $metadata['files_discovered']);
            self::assertSame(4, $metadata['files_parsed']);
            self::assertSame(0, $metadata['parse_errors']);
            self::assertSame(7, $metadata['call_sites']);
            self::assertSame(3, $metadata['extensions_observed']);
            self::assertSame(0, $metadata['unresolved_calls']);
            self::assertSame([], $metadata['composer_declared_extensions']);
            self::assertSame([], $metadata['composer_declared_dev_extensions']);
            self::assertSame([], $metadata['composer_locked_extensions']);
            self::assertNull($metadata['composer_report_path']);
            self::assertNull($metadata['parse_errors_report_path']);
            self::assertNull($metadata['unresolved_report_path']);
            self::assertFalse($metadata['diagnostic_reports_written']);
            self::assertStringEndsWith('/tests/Fixtures/symbols/sample-symbols.json', (string) $metadata['symbol_dictionary']);
            self::assertStringEndsWith('/resources/symbols/ext-symbols.json', (string) $metadata['builtin_symbol_dictionary']);
            self::assertCount(2, $metadata['symbol_dictionary_sources']);
            self::assertStringContainsString('/ext统计/ext_classified_wxc.xlsx', (string) $metadata['classification_source_workbook']);
        } finally {
            $this->deleteDirectory($outputDir);
        }
    }

    public function testScanCommandReportsComposerExtensions(): void
    {
        $outputDir = sys_get_temp_dir() . '/extscan-output-' . uniqid('', true);

        try {
            ob_start();
            $exitCode = Application::main([
                'bin/extscan',
                'scan',
                '--project=' . (__DIR__ . '/../Fixtures/projects/project-with-composer'),
                '--symbols=' . (__DIR__ . '/../Fixtures/symbols/sample-symbols.json'),
                '--output=' . $outputDir,
            ]);
            $output = (string) ob_get_clean();

            self::assertSame(Application::EXIT_SUCCESS, $exitCode);
            self::assertStringContainsString('Target PHP version: 8.5', $output);
            self::assertStringContainsString('Target PHP source: composer', $output);
            self::assertStringContainsString('Composer declared extensions: 3', $output);
            self::assertStringContainsString('Composer locked extensions: 5', $output);
            self::assertFileExists($outputDir . '/composer-extensions.csv');

            $composerRows = (string) file_get_contents($outputDir . '/composer-extensions.csv');
            self::assertStringContainsString('composer.json,require,production,curl,*', $composerRows);
            self::assertStringContainsString('composer.json,require,production,intl,^1.1', $composerRows);
            self::assertStringContainsString('composer.json,require-dev,dev,xdebug,*', $composerRows);
            self::assertStringContainsString('composer.lock,packages,production,mbstring,*,vendor/runtime-package,1.2.3', $composerRows);
            self::assertStringContainsString('composer.lock,packages-dev,dev,pcntl,*,vendor/dev-package,2.0.0', $composerRows);

            $metadata = json_decode((string) file_get_contents($outputDir . '/metadata.json'), true, 512, JSON_THROW_ON_ERROR);
            self::assertSame(['curl', 'intl'], $metadata['composer_declared_extensions']);
            self::assertSame(['xdebug'], $metadata['composer_declared_dev_extensions']);
            self::assertSame(['curl', 'intl', 'mbstring', 'pcntl', 'xdebug'], $metadata['composer_locked_extensions']);
            self::assertNotNull($metadata['composer_report_path']);
        } finally {
            $this->deleteDirectory($outputDir);
        }
    }

    public function testScanCommandAcceptsSeparatedOptions(): void
    {
        $outputDir = sys_get_temp_dir() . '/extscan-output-' . uniqid('', true);

        try {
            ob_start();
            $exitCode = Application::main([
                'bin/extscan',
                'scan',
                '--project',
                (__DIR__ . '/../Fixtures/projects/project-with-composer'),
                '--symbols',
                (__DIR__ . '/../Fixtures/symbols/sample-symbols.json'),
                '--output',
                $outputDir,
            ]);
            $output = (string) ob_get_clean();

            self::assertSame(Application::EXIT_SUCCESS, $exitCode);
            self::assertStringContainsString('Target PHP version: 8.5', $output);
            self::assertFileExists($outputDir . '/summary.csv');
            self::assertFileExists($outputDir . '/composer-extensions.csv');
        } finally {
            $this->deleteDirectory($outputDir);
        }
    }

    public function testScanCommandContinuesAfterParseError(): void
    {
        $outputDir = sys_get_temp_dir() . '/extscan-output-' . uniqid('', true);

        try {
            ob_start();
            $exitCode = Application::main([
                'bin/extscan',
                'scan',
                '--project=' . (__DIR__ . '/../Fixtures/projects/project-with-parse-error'),
                '--output=' . $outputDir,
            ]);
            $output = (string) ob_get_clean();

            self::assertSame(Application::EXIT_SUCCESS, $exitCode);
            self::assertStringContainsString('Files discovered: 3', $output);
            self::assertStringContainsString('Files parsed: 2', $output);
            self::assertStringContainsString('Parse errors: 1', $output);
            self::assertFileExists($outputDir . '/parse-errors.csv');

            $parseErrors = (string) file_get_contents($outputDir . '/parse-errors.csv');
            self::assertStringContainsString('Bad.php', $parseErrors);
        } finally {
            $this->deleteDirectory($outputDir);
        }
    }

    public function testScanCommandRemovesStaleOptionalReportsWhenReusingOutputDirectory(): void
    {
        $outputDir = sys_get_temp_dir() . '/extscan-output-' . uniqid('reuse-', true);

        try {
            ob_start();
            $firstExitCode = Application::main([
                'bin/extscan',
                'scan',
                '--project=' . (__DIR__ . '/../Fixtures/projects/project-with-composer'),
                '--symbols=' . (__DIR__ . '/../Fixtures/symbols/sample-symbols.json'),
                '--output=' . $outputDir,
            ]);
            ob_end_clean();

            self::assertSame(Application::EXIT_SUCCESS, $firstExitCode);
            self::assertFileExists($outputDir . '/composer-extensions.csv');

            ob_start();
            $secondExitCode = Application::main([
                'bin/extscan',
                'scan',
                '--project=' . (__DIR__ . '/../Fixtures/projects/sample-project'),
                '--symbols=' . (__DIR__ . '/../Fixtures/symbols/sample-symbols.json'),
                '--output=' . $outputDir,
            ]);
            ob_end_clean();

            self::assertSame(Application::EXIT_SUCCESS, $secondExitCode);
            self::assertFileDoesNotExist($outputDir . '/composer-extensions.csv');
            self::assertFileDoesNotExist($outputDir . '/parse-errors.csv');
            self::assertFileDoesNotExist($outputDir . '/unresolved.csv');
            self::assertFileDoesNotExist($outputDir . '/symbol-warnings.txt');
            self::assertFileDoesNotExist($outputDir . '/symbol-warning-suppressed-pairs.csv');
        } finally {
            $this->deleteDirectory($outputDir);
        }
    }

    public function testScanCommandProducesStableReportsAcrossRuns(): void
    {
        $firstOutputDir = sys_get_temp_dir() . '/extscan-output-' . uniqid('first-', true);
        $secondOutputDir = sys_get_temp_dir() . '/extscan-output-' . uniqid('second-', true);

        try {
            $this->runScanCommandForSampleProject($firstOutputDir);
            $this->runScanCommandForSampleProject($secondOutputDir);

            self::assertSame(
                (string) file_get_contents($firstOutputDir . '/call-sites.csv'),
                (string) file_get_contents($secondOutputDir . '/call-sites.csv')
            );
            self::assertSame(
                (string) file_get_contents($firstOutputDir . '/summary.csv'),
                (string) file_get_contents($secondOutputDir . '/summary.csv')
            );
            self::assertFileDoesNotExist($firstOutputDir . '/composer-extensions.csv');
            self::assertFileDoesNotExist($secondOutputDir . '/composer-extensions.csv');

            $firstMetadata = json_decode((string) file_get_contents($firstOutputDir . '/metadata.json'), true, 512, JSON_THROW_ON_ERROR);
            $secondMetadata = json_decode((string) file_get_contents($secondOutputDir . '/metadata.json'), true, 512, JSON_THROW_ON_ERROR);
            unset($firstMetadata['scan_time'], $secondMetadata['scan_time']);

            self::assertSame($firstMetadata, $secondMetadata);

            $callSites = (string) file_get_contents($firstOutputDir . '/call-sites.csv');
            self::assertStringNotContainsString('/vendor/', $callSites);
            self::assertStringNotContainsString('/node_modules/', $callSites);
        } finally {
            $this->deleteDirectory($firstOutputDir);
            $this->deleteDirectory($secondOutputDir);
        }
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

    private function runScanCommandForSampleProject(string $outputDir): void
    {
        ob_start();
        $exitCode = Application::main([
            'bin/extscan',
            'scan',
            '--project=' . (__DIR__ . '/../Fixtures/projects/sample-project'),
            '--symbols=' . (__DIR__ . '/../Fixtures/symbols/sample-symbols.json'),
            '--output=' . $outputDir,
        ]);
        ob_end_clean();

        self::assertSame(Application::EXIT_SUCCESS, $exitCode);
    }

    private function deleteDirectory(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        $items = scandir($path);
        if ($items === false) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $child = $path . '/' . $item;
            if (is_dir($child)) {
                $this->deleteDirectory($child);
                continue;
            }

            unlink($child);
        }

        rmdir($path);
    }
}

