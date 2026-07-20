<?php

declare(strict_types=1);

namespace ExtScan\Tests\Unit;

use ExtScan\Ast\NameResolutionService;
use ExtScan\Ast\ParserService;
use ExtScan\Ast\ProjectDefinitionIndex;
use ExtScan\Ast\ProjectDefinitionVisitor;
use PhpParser\NodeTraverser;
use PHPUnit\Framework\TestCase;

final class ProjectDefinitionIndexTest extends TestCase
{
    public function testCollectsProjectDefinedFunctionsAndClassLikes(): void
    {
        $parser = new ParserService('8.1');
        $resolver = new NameResolutionService();
        $index = new ProjectDefinitionIndex();
        $visitor = new ProjectDefinitionVisitor($index);
        $traverser = new NodeTraverser();
        $traverser->addVisitor($visitor);

        $statements = $parser->parseFile(__DIR__ . '/../Fixtures/project-definitions/namespaced_shadow.php');
        $resolved = $resolver->resolve($statements);
        $traverser->traverse($resolved);

        self::assertTrue($index->hasFunction('App\\curl_exec'));
        self::assertTrue($index->hasClassLike('App\\Redis'));
        self::assertTrue($index->hasClassLike('App\\Cacheable'));
        self::assertTrue($index->hasClassLike('App\\UsesCache'));
        self::assertTrue($index->hasClassLike('App\\Status'));
        self::assertFalse($index->hasFunction('curl_exec'));
        self::assertFalse($index->hasClassLike('Redis'));
    }

    public function testReturnsStableSortedDefinitions(): void
    {
        $index = new ProjectDefinitionIndex();
        $index->addFunction('App\\zeta');
        $index->addFunction('App\\alpha');
        $index->addClassLike('App\\Redis');
        $index->addClassLike('App\\Cacheable');

        self::assertSame(['App\\alpha', 'App\\zeta'], $index->allFunctions());
        self::assertSame(['App\\Cacheable', 'App\\Redis'], $index->allClassLikes());
    }
}