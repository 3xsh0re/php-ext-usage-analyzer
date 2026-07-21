<?php

declare(strict_types=1);

namespace ExtScan\Tests\Unit;

use ExtScan\Symbol\SymbolWarningFilter;
use PHPUnit\Framework\TestCase;

final class SymbolWarningFilterTest extends TestCase
{
    public function testPartitionSuppressesConfiguredHighFrequencyPairs(): void
    {
        $filter = new SymbolWarningFilter();

        $result = $filter->partition([
            'Ambiguous function glclear is provided by both "glfw" and "opengl"; no automatic attribution will be used.',
            'Ambiguous function glflush is provided by both "glfw" and "opengl"; no automatic attribution will be used.',
            'Ambiguous function custom_fn is provided by both "alpha" and "beta"; no automatic attribution will be used.',
            'Malformed warning without pair',
        ]);

        self::assertCount(2, $result['emitted']);
        self::assertCount(2, $result['suppressed']);
        self::assertSame([
            [
                'pair' => 'glfw <-> opengl',
                'count' => 2,
            ],
        ], $result['suppressed_pairs']);
        self::assertStringContainsString('alpha" and "beta', $result['emitted'][0]);
        self::assertSame('Malformed warning without pair', $result['emitted'][1]);
    }
}