<?php

declare(strict_types=1);

namespace ExtScan\Tests\Unit;

use ExtScan\Symbol\SymbolFileLoader;
use PHPUnit\Framework\TestCase;

final class SymbolIndexTest extends TestCase
{
    public function testLoaderBuildsReverseIndexes(): void
    {
        $loader = new SymbolFileLoader();
        $index = $loader->load(__DIR__ . '/../Fixtures/symbols/sample-symbols.json');

        self::assertSame('curl', $index->extensionForFunction('curl_exec'));
        self::assertSame('curl', $index->extensionForFunction('\\curl_init'));
        self::assertSame('redis', $index->extensionForClass('Redis'));
        self::assertSame('redis', $index->extensionForClass('\\Redis'));
        self::assertTrue($index->hasMethod('Redis', 'get'));
        self::assertTrue($index->hasMethod('\\Redis', 'SET'));
        self::assertFalse($index->hasMethod('Redis', 'missing'));
        self::assertNull($index->extensionForFunction('missing_fn'));
        self::assertNull($index->extensionForClass('MissingClass'));
        self::assertSame('8.2.32', $index->getMetadata()['generator_php_version']);
    }

    public function testAmbiguousSymbolsResolveToNullWithWarning(): void
    {
        $loader = new SymbolFileLoader();
        $index = $loader->load(__DIR__ . '/../Fixtures/symbols/ambiguous-symbols.json');

        self::assertNull($index->extensionForFunction('dup_fn'));
        self::assertNull($index->extensionForClass('DupClass'));
        self::assertCount(2, $index->getWarnings());
    }

    public function testRepositoryDerivedNoisyFunctionsAreIgnored(): void
    {
        $loader = new SymbolFileLoader();
        $index = $loader->load(__DIR__ . '/../Fixtures/symbols/repository-derived-noisy-symbols.json');

        self::assertNull($index->extensionForFunction('count'));
        self::assertNull($index->extensionForFunction('find'));
        self::assertSame('phalcon', $index->extensionForFunction('phalcon_debug'));
        self::assertSame('pcre', $index->extensionForFunction('preg_match'));
    }
}
