<?php

declare(strict_types=1);

namespace ExtScan\Tests\Unit;

use ExtScan\Symbol\ExtensionSourceSymbolExtractor;
use PHPUnit\Framework\TestCase;

final class ExtensionSourceSymbolExtractorTest extends TestCase
{
    public function testExtractorBuildsExtensionDefinitionFromSourceFiles(): void
    {
        $extractor = new ExtensionSourceSymbolExtractor();
        $fixturePath = __DIR__ . '/../Fixtures/extension-sources/sample-ext';

        $result = $extractor->extract(
            repositoryPath: $fixturePath,
            repositoryUrl: 'https://github.com/example/php-sampleext.git',
            sourceReference: 'v1.2.3',
        );

        self::assertSame('sampleext', $result->extension);
        self::assertSame('v1.2.3', $result->definition['version']);
        self::assertSame(
            ['sampleext_info', 'sampleext_ping', 'sampleext_runtime_only'],
            $result->definition['functions']
        );
        self::assertArrayHasKey('SampleExtClient', $result->definition['classes']);
        self::assertSame(['connect', 'disconnect', 'reset'], $result->definition['classes']['SampleExtClient']['methods']);
        self::assertArrayHasKey('SampleExt\\Internal\\Inspector', $result->definition['classes']);
        self::assertSame(['probe', 'version'], $result->definition['classes']['SampleExt\\Internal\\Inspector']['methods']);
        self::assertArrayHasKey('SampleNativeOnly', $result->definition['classes']);
        self::assertArrayHasKey('AHPd\\Data', $result->definition['classes']);
        self::assertContains('fromjsonstring', $result->definition['classes']['AHPd\\Data']['methods']);
        self::assertContains('run', $result->definition['classes']['AHPd\\Data']['methods']);
        self::assertNotContains('addoption', $result->definition['classes']['AHPd\\Data']['methods']);
        self::assertSame(['https://github.com/example/php-sampleext.git'], $result->definition['source_repositories']);
        self::assertSame(['v1.2.3'], $result->definition['source_references']);
        self::assertSame(['arginfo', 'c_macros', 'stub'], $result->definition['symbol_sources']);
        self::assertSame(3, $result->functionCount);
        self::assertSame(4, $result->classCount);
        self::assertSame(15, $result->methodCount);
    }
}


