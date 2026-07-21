<?php

declare(strict_types=1);

namespace ExtScan\Tests\Unit;

use ExtScan\Report\CsvReporter;
use ExtScan\Report\JsonReporter;
use PHPUnit\Framework\TestCase;

final class ReporterTest extends TestCase
{
    public function testCsvReporterWritesHeaderAndRows(): void
    {
        $reporter = new CsvReporter();
        $path = sys_get_temp_dir() . '/extscan-csv-' . uniqid('', true) . '.csv';

        try {
            $reporter->write($path, ['alpha', 'beta'], [
                ['alpha' => 'x', 'beta' => 'y'],
            ]);

            $contents = (string) file_get_contents($path);
            self::assertStringContainsString("alpha,beta", $contents);
            self::assertStringContainsString("x,y", $contents);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function testJsonReporterWritesJsonFile(): void
    {
        $reporter = new JsonReporter();
        $path = sys_get_temp_dir() . '/extscan-json-' . uniqid('', true) . '.json';

        try {
            $reporter->write($path, ['ok' => true]);
            $payload = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
            self::assertTrue($payload['ok']);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}