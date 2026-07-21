<?php

declare(strict_types=1);

namespace ExtScan\Tests\Unit;

use ExtScan\Ast\ExtensionUsageVisitor;
use ExtScan\Ast\NameResolutionService;
use ExtScan\Ast\ParserService;
use ExtScan\Ast\ProjectDefinitionIndex;
use ExtScan\Ast\ProjectDefinitionVisitor;
use ExtScan\Symbol\SymbolFileLoader;
use PhpParser\NodeTraverser;
use PHPUnit\Framework\TestCase;

final class ExtensionUsageVisitorTest extends TestCase
{
    public function testRecognizesGlobalExtensionFunctionCallsAndDynamicFunctions(): void
    {
        $result = $this->analyzeFixture('function_call.php');

        self::assertCount(2, $result['callSites']);
        self::assertSame('curl_exec', $result['callSites'][0]->symbol);
        self::assertSame('curl_exec', $result['callSites'][1]->symbol);
        self::assertCount(1, $result['unresolved']);
        self::assertSame('dynamic_function', $result['unresolved'][0]->reason);
    }

    public function testDoesNotMisclassifyNamespacedShadowFunction(): void
    {
        $result = $this->analyzeFixture('namespaced_shadow.php');

        self::assertCount(0, $result['callSites']);
        self::assertCount(0, $result['unresolved']);
    }

    public function testRecognizesNewAndStaticCalls(): void
    {
        $result = $this->analyzeFixture('new_and_static.php');

        self::assertCount(2, $result['callSites']);
        self::assertSame('new Redis', $result['callSites'][0]->symbol);
        self::assertSame('Normalizer::normalize', $result['callSites'][1]->symbol);
        self::assertCount(3, $result['unresolved']);
        self::assertSame('dynamic_class', $result['unresolved'][0]->reason);
        self::assertSame('dynamic_class', $result['unresolved'][1]->reason);
        self::assertSame('dynamic_static_method', $result['unresolved'][2]->reason);
    }

    public function testRecognizesExtensionLoadedChecksAndClassConstants(): void
    {
        $result = $this->analyzeFixture('extension_checks.php');

        $symbols = array_map(static fn ($callSite): string => $callSite->symbol, $result['callSites']);
        sort($symbols);

        self::assertSame([
            'PDO::MYSQL_ATTR_SSL_CA',
            'extension_loaded(curl)',
            'extension_loaded(openssl)',
            'extension_loaded(pdo_mysql)',
        ], array_values(array_unique($symbols)));
        self::assertCount(5, $result['callSites']);
        self::assertCount(0, $result['unresolved']);
    }

    public function testRecordsDynamicMethodAndUnknownReceiverType(): void
    {
        $dynamicMethod = $this->analyzeFixture('dynamic_method.php');
        $unknownReceiver = $this->analyzeFixture('unknown_receiver.php');

        self::assertCount(1, $dynamicMethod['unresolved']);
        self::assertSame('dynamic_method', $dynamicMethod['unresolved'][0]->reason);

        self::assertCount(1, $unknownReceiver['unresolved']);
        self::assertSame('unknown_receiver_type', $unknownReceiver['unresolved'][0]->reason);
    }

    public function testRecognizesPharStreamWrapperLiterals(): void
    {
        $result = $this->analyzeFixture('phar_stream.php');

        self::assertCount(1, $result['callSites']);
        self::assertSame('phar', $result['callSites'][0]->extension);
        self::assertSame('phar://', $result['callSites'][0]->symbol);
        self::assertCount(0, $result['unresolved']);
    }

    /**
     * @return array{callSites: list<\ExtScan\Model\CallSite>, unresolved: list<\ExtScan\Model\UnresolvedCall>}
     */
    private function analyzeFixture(string $fixtureName): array
    {
        $parser = new ParserService('8.1');
        $resolver = new NameResolutionService();
        $symbolLoader = new SymbolFileLoader();
        $extensionIndex = $symbolLoader->load(__DIR__ . '/../Fixtures/symbols/sample-symbols.json');
        $projectDefinitions = new ProjectDefinitionIndex();
        $definitionTraverser = new NodeTraverser();
        $definitionTraverser->addVisitor(new ProjectDefinitionVisitor($projectDefinitions));

        $fixturePath = __DIR__ . '/../Fixtures/extension-usage/' . $fixtureName;
        $statements = $parser->parseFile($fixturePath);
        $resolved = $resolver->resolve($statements);
        $definitionTraverser->traverse($resolved);

        $usageVisitor = new ExtensionUsageVisitor(
            extensionIndex: $extensionIndex,
            projectDefinitions: $projectDefinitions,
            file: str_replace('\\', '/', $fixturePath),
            scope: 'production',
        );

        $usageTraverser = new NodeTraverser();
        $usageTraverser->addVisitor($usageVisitor);
        $usageTraverser->traverse($resolved);

        return [
            'callSites' => $usageVisitor->getCallSites(),
            'unresolved' => $usageVisitor->getUnresolvedCalls(),
        ];
    }
}
