<?php

declare(strict_types=1);

namespace ExtScan\Tests\Unit;

use ExtScan\Model\CallSite;
use ExtScan\Report\CallSiteCollection;
use PHPUnit\Framework\TestCase;

final class CallSiteCollectionTest extends TestCase
{
    public function testDeduplicatesAndSortsCallSites(): void
    {
        $collection = new CallSiteCollection();
        $duplicate = new CallSite('curl', 'curl_exec', 'src/B.php', 10, 100, 'FuncCall', 'production', 'exact', 'function_call');

        $collection->addAll([
            new CallSite('redis', 'Redis::get', 'tests/A.php', 8, 90, 'MethodCall', 'test', 'local-inferred', 'inferred_method_call'),
            $duplicate,
            new CallSite('curl', 'curl_exec', 'src/A.php', 5, 50, 'FuncCall', 'production', 'exact', 'function_call'),
            $duplicate,
        ]);

        $items = $collection->all();

        self::assertCount(3, $items);
        self::assertSame('curl', $items[0]->extension);
        self::assertSame('src/A.php', CallSite::normalizePath($items[0]->file));
        self::assertSame('src/B.php', CallSite::normalizePath($items[1]->file));
        self::assertSame('redis', $items[2]->extension);
    }
}
