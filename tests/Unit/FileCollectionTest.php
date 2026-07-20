<?php

declare(strict_types=1);

namespace ExtScan\Tests\Unit;

use ExtScan\Config\ScanConfig;
use ExtScan\File\PhpFileCollector;
use ExtScan\File\ScopeClassifier;
use PHPUnit\Framework\TestCase;

final class FileCollectionTest extends TestCase
{
    public function testCollectorSkipsExcludedDirectoriesAndSortsResults(): void
    {
        $collector = new PhpFileCollector();
        $config = ScanConfig::defaults();
        $projectPath = __DIR__ . '/../Fixtures/projects/sample-project';

        $files = $collector->collect($projectPath, $config);

        self::assertSame([
            str_replace('\\', '/', realpath($projectPath . '/module/spec/Case.php') ?: ''),
            str_replace('\\', '/', realpath($projectPath . '/src/App.php') ?: ''),
            str_replace('\\', '/', realpath($projectPath . '/src/Template.phtml') ?: ''),
            str_replace('\\', '/', realpath($projectPath . '/tests/AppTest.php') ?: ''),
        ], $files);
    }

    public function testClassifierSeparatesProductionAndTestPaths(): void
    {
        $classifier = new ScopeClassifier();
        $patterns = ScanConfig::defaults()->testPathPatterns;

        self::assertSame('production', $classifier->classify('src/Foo.php', $patterns));
        self::assertSame('test', $classifier->classify('tests/FooTest.php', $patterns));
        self::assertSame('test', $classifier->classify('module/spec/Case.php', $patterns));
    }
}