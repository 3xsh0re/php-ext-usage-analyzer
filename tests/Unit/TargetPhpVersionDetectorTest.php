<?php

declare(strict_types=1);

namespace ExtScan\Tests\Unit;

use ExtScan\Config\TargetPhpVersionDetector;
use PHPUnit\Framework\TestCase;

final class TargetPhpVersionDetectorTest extends TestCase
{
    public function testExplicitTargetPhpTakesPriority(): void
    {
        $detector = new TargetPhpVersionDetector();
        $result = $detector->detect(__DIR__ . '/../Fixtures/version-detection/docker', '8.2');

        self::assertSame('8.2', $result['version']);
        self::assertSame('cli', $result['source']);
    }

    public function testDetectsVersionFromDockerfile(): void
    {
        $detector = new TargetPhpVersionDetector();
        $result = $detector->detect(__DIR__ . '/../Fixtures/version-detection/docker');

        self::assertSame('7.4', $result['version']);
        self::assertSame('dockerfile', $result['source']);
    }

    public function testDetectsVersionFromComposerConstraint(): void
    {
        $detector = new TargetPhpVersionDetector();
        $result = $detector->detect(__DIR__ . '/../Fixtures/version-detection/composer');

        self::assertSame('7.4', $result['version']);
        self::assertSame('composer', $result['source']);
        self::assertSame('>=7.2 <8.0', $result['original_constraint']);
    }

    public function testDetectsVersionFromCiConfiguration(): void
    {
        $detector = new TargetPhpVersionDetector();
        $result = $detector->detect(__DIR__ . '/../Fixtures/version-detection/ci');

        self::assertSame('8.1', $result['version']);
        self::assertSame('ci', $result['source']);
    }

    public function testFallsBackToDefaultWhenDetectionFails(): void
    {
        $detector = new TargetPhpVersionDetector();
        $result = $detector->detect(__DIR__ . '/../Fixtures/version-detection/default');

        self::assertSame('8.0', $result['version']);
        self::assertSame('default', $result['source']);
        self::assertNotNull($result['warning']);
    }
}