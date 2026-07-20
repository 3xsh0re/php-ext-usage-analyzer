<?php

declare(strict_types=1);

namespace ExtScan\Tests\Unit;

use ExtScan\File\LocCounter;
use PHPUnit\Framework\TestCase;

final class LocCounterTest extends TestCase
{
    public function testEmptyStringHasZeroPhysicalLines(): void
    {
        $counter = new LocCounter();

        self::assertSame(0, $counter->countPhysicalLines(''));
    }

    public function testCountsUnixAndWindowsLineEndings(): void
    {
        $counter = new LocCounter();

        self::assertSame(3, $counter->countPhysicalLines("<?php\nline2\nline3"));
        self::assertSame(3, $counter->countPhysicalLines("<?php\r\nline2\r\nline3"));
    }
}