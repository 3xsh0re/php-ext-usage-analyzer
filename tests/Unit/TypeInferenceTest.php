<?php

declare(strict_types=1);

namespace ExtScan\Tests\Unit;

use ExtScan\Ast\ExtensionUsageVisitor;
use ExtScan\Ast\NameResolutionService;
use ExtScan\Ast\ParserService;
use ExtScan\Ast\ProjectDefinitionIndex;
use ExtScan\Ast\ProjectDefinitionVisitor;
use ExtScan\Ast\PropertyTypeIndex;
use ExtScan\Ast\PropertyTypeVisitor;
use ExtScan\Symbol\SymbolFileLoader;
use PhpParser\NodeTraverser;
use PHPUnit\Framework\TestCase;

final class TypeInferenceTest extends TestCase
{
    public function testRecognizesLocalMethodCallFromNewAssignment(): void
    {
        $result = $this->analyzeFixture('local_method.php');

        self::assertSame(['new Redis', 'Redis::get'], array_map(static fn ($site) => $site->symbol, $result['callSites']));
        self::assertSame('local-inferred', $result['callSites'][1]->confidence);
    }

    public function testRecognizesMethodCallAfterVariableCopy(): void
    {
        $result = $this->analyzeFixture('variable_copy.php');

        self::assertSame(['new Redis', 'Redis::get'], array_map(static fn ($site) => $site->symbol, $result['callSites']));
    }

    public function testVariableReassignmentClearsTypeInference(): void
    {
        $result = $this->analyzeFixture('variable_reassignment.php');

        self::assertSame(['new Redis'], array_map(static fn ($site) => $site->symbol, $result['callSites']));
    }

    public function testTypedParameterSeedsEnvironment(): void
    {
        $result = $this->analyzeFixture('typed_parameter.php');

        self::assertSame(['Redis::get'], array_map(static fn ($site) => $site->symbol, $result['callSites']));
    }

    public function testTypedPropertyEnablesThisPropertyMethodCall(): void
    {
        $result = $this->analyzeFixture('typed_property.php');

        self::assertSame(['Redis::get'], array_map(static fn ($site) => $site->symbol, $result['callSites']));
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
        $propertyTypeIndex = new PropertyTypeIndex();

        $fixturePath = __DIR__ . '/../Fixtures/extension-usage/' . $fixtureName;
        $statements = $parser->parseFile($fixturePath);
        $resolved = $resolver->resolve($statements);

        $definitionTraverser = new NodeTraverser();
        $definitionTraverser->addVisitor(new ProjectDefinitionVisitor($projectDefinitions));
        $definitionTraverser->traverse($resolved);

        $propertyTraverser = new NodeTraverser();
        $propertyTraverser->addVisitor(new PropertyTypeVisitor($propertyTypeIndex));
        $propertyTraverser->traverse($resolved);

        $usageVisitor = new ExtensionUsageVisitor(
            extensionIndex: $extensionIndex,
            projectDefinitions: $projectDefinitions,
            file: str_replace('\\', '/', $fixturePath),
            scope: 'production',
            propertyTypeIndex: $propertyTypeIndex,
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