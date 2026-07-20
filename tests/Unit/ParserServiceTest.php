<?php

declare(strict_types=1);

namespace ExtScan\Tests\Unit;

use ExtScan\Ast\ParseFileException;
use ExtScan\Ast\ParserService;
use PHPUnit\Framework\TestCase;

final class ParserServiceTest extends TestCase
{
    public function testParsesPhp74Syntax(): void
    {
        $service = new ParserService('7.4');
        $nodes = $service->parseFile(__DIR__ . '/../Fixtures/parser/php74.php');

        self::assertNotEmpty($nodes);
    }

    public function testParsesPhp80Syntax(): void
    {
        $service = new ParserService('8.0');
        $nodes = $service->parseFile(__DIR__ . '/../Fixtures/parser/php80.php');

        self::assertNotEmpty($nodes);
    }

    public function testInvalidFileRaisesStructuredException(): void
    {
        $service = new ParserService('8.0');

        $this->expectException(ParseFileException::class);
        $service->parseFile(__DIR__ . '/../Fixtures/parser/invalid.php');
    }

    public function testPhp5TargetRequiresLegacyScanner(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('PHP 5.2–5.6 targets require the legacy scanner based on PHP-Parser 4.x.');

        new ParserService('5.6');
    }
}