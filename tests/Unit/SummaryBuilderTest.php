<?php

declare(strict_types=1);

namespace ExtScan\Tests\Unit;

use ExtScan\Model\CallSite;
use ExtScan\Report\SummaryBuilder;
use PHPUnit\Framework\TestCase;

final class SummaryBuilderTest extends TestCase
{
    public function testBuildsExtensionSummary(): void
    {
        $builder = new SummaryBuilder();
        $rows = $builder->build([
            new CallSite('curl', 'curl_exec', 'src/A.php', 10, 10, 'FuncCall', 'production', 'exact', 'function_call'),
            new CallSite('curl', 'curl_init', 'src/B.php', 15, 20, 'FuncCall', 'production', 'exact', 'function_call'),
            new CallSite('curl', 'curl_exec', 'tests/A.php', 5, 5, 'FuncCall', 'test', 'exact', 'function_call'),
            new CallSite('redis', 'Redis::get', 'tests/B.php', 7, 7, 'MethodCall', 'test', 'local-inferred', 'inferred_method_call'),
        ], ['curl', 'redis', 'imagick'], 2000);

        self::assertSame([
            [
                'extension' => 'curl',
                'channel' => null,
                'category' => null,
                'boundary_class' => null,
                'peer_type' => null,
                'external_component' => null,
                'impl_lang' => null,
                'invocation_surface' => null,
                'evidence_sources' => 'function_call',
                'status' => 'USED',
                'production_calls' => 2,
                'test_calls' => 1,
                'production_files' => 2,
                'test_files' => 1,
                'unique_symbols' => 2,
                'calls_per_kloc' => 1.0,
                'exact_calls' => 3,
                'local_inferred_calls' => 0,
            ],
            [
                'extension' => 'imagick',
                'channel' => null,
                'category' => null,
                'boundary_class' => null,
                'peer_type' => null,
                'external_component' => null,
                'impl_lang' => null,
                'invocation_surface' => null,
                'evidence_sources' => '',
                'status' => 'NOT_OBSERVED',
                'production_calls' => 0,
                'test_calls' => 0,
                'production_files' => 0,
                'test_files' => 0,
                'unique_symbols' => 0,
                'calls_per_kloc' => 0.0,
                'exact_calls' => 0,
                'local_inferred_calls' => 0,
            ],
            [
                'extension' => 'redis',
                'channel' => null,
                'category' => null,
                'boundary_class' => null,
                'peer_type' => null,
                'external_component' => null,
                'impl_lang' => null,
                'invocation_surface' => null,
                'evidence_sources' => 'inferred_method_call',
                'status' => 'TEST_ONLY',
                'production_calls' => 0,
                'test_calls' => 1,
                'production_files' => 0,
                'test_files' => 1,
                'unique_symbols' => 1,
                'calls_per_kloc' => 0.0,
                'exact_calls' => 0,
                'local_inferred_calls' => 1,
            ],
        ], $rows);
    }
}
