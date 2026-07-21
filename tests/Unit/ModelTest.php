<?php

declare(strict_types=1);

namespace ExtScan\Tests\Unit;

use ExtScan\Model\CallSite;
use ExtScan\Model\ParseFailure;
use ExtScan\Model\ProjectMetadata;
use ExtScan\Model\UnresolvedCall;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ModelTest extends TestCase
{
    public function testCallSiteBuildsStableUniqueKey(): void
    {
        $callSite = new CallSite(
            extension: 'curl',
            symbol: 'curl_exec',
            file: 'src\\Client.php',
            line: 12,
            filePosition: 234,
            nodeType: 'FuncCall',
            scope: 'production',
            confidence: 'exact',
            evidenceSource: 'function_call',
        );

        self::assertSame('src/Client.php:234:FuncCall:curl_exec', $callSite->uniqueKey());
    }

    public function testCallSiteRejectsInvalidConfidence(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new CallSite('curl', 'curl_exec', 'a.php', 1, 0, 'FuncCall', 'production', 'guess', 'function_call');
    }

    public function testCallSiteRejectsInvalidEvidenceSource(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new CallSite('curl', 'curl_exec', 'a.php', 1, 0, 'FuncCall', 'production', 'exact', 'guess');
    }

    public function testUnresolvedCallNormalizesPath(): void
    {
        $call = new UnresolvedCall('tests\\Demo.php', 4, 'MethodCall', 'test', 'unknown_receiver_type', '$x->get()');

        self::assertSame('tests/Demo.php', $call->normalizedFile());
    }

    public function testParseFailureRejectsInvalidLine(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ParseFailure('broken.php', 0, 'Parse error', '8.1');
    }

    public function testProjectMetadataExportsNormalizedArray(): void
    {
        $metadata = new ProjectMetadata(
            projectPath: 'C:\\work\\project',
            gitCommit: 'abc123',
            targetPhpVersion: '8.1',
            targetPhpSource: 'cli',
            symbolDictionaryPath: 'C:\\work\\symbols.json',
            configPath: 'C:\\work\\extscan.json',
        );

        self::assertSame(
            [
                'project' => 'C:/work/project',
                'git_commit' => 'abc123',
                'target_php_version' => '8.1',
                'target_php_source' => 'cli',
                'symbol_dictionary' => 'C:/work/symbols.json',
                'config_path' => 'C:/work/extscan.json',
            ],
            $metadata->toArray()
        );
    }
}
