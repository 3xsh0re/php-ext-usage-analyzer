<?php

declare(strict_types=1);

namespace ExtScan\Tests\Unit;

use ExtScan\Ast\NameResolutionService;
use ExtScan\Ast\ParserService;
use PhpParser\NodeFinder;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Name;
use PHPUnit\Framework\TestCase;

final class NameResolutionServiceTest extends TestCase
{
    public function testResolvesUseAliasToConcreteClassName(): void
    {
        $parser = new ParserService('8.0');
        $resolver = new NameResolutionService();
        $finder = new NodeFinder();

        $statements = $parser->parseFile(__DIR__ . '/../Fixtures/name-resolution/class_alias.php');
        $resolved = $resolver->resolve($statements);
        $newNode = $finder->findFirstInstanceOf($resolved, New_::class);

        self::assertInstanceOf(New_::class, $newNode);
        self::assertInstanceOf(Name::class, $newNode->class);
        self::assertSame('Redis', $newNode->class->toString());
        self::assertInstanceOf(Name::class, $newNode->class->getAttribute('originalName'));
        self::assertSame('Client', $newNode->class->getAttribute('originalName')->toString());
    }

    public function testPreservesFullyQualifiedClassName(): void
    {
        $parser = new ParserService('8.0');
        $resolver = new NameResolutionService();
        $finder = new NodeFinder();

        $statements = $parser->parseFile(__DIR__ . '/../Fixtures/name-resolution/fully_qualified.php');
        $resolved = $resolver->resolve($statements);
        $newNode = $finder->findFirstInstanceOf($resolved, New_::class);

        self::assertInstanceOf(New_::class, $newNode);
        self::assertInstanceOf(Name::class, $newNode->class);
        self::assertSame('Imagick', $newNode->class->toString());
        self::assertTrue($newNode->class->isFullyQualified());
    }

    public function testPreservesOriginalFunctionNameWhileResolvingAlias(): void
    {
        $parser = new ParserService('8.0');
        $resolver = new NameResolutionService();
        $finder = new NodeFinder();

        $statements = $parser->parseFile(__DIR__ . '/../Fixtures/name-resolution/function_original_name.php');
        $resolved = $resolver->resolve($statements);
        $callNode = $finder->findFirstInstanceOf($resolved, FuncCall::class);

        self::assertInstanceOf(FuncCall::class, $callNode);
        self::assertInstanceOf(Name::class, $callNode->name);
        self::assertSame('strlen', $callNode->name->toString());
        self::assertInstanceOf(Name::class, $callNode->name->getAttribute('originalName'));
        self::assertSame('len', $callNode->name->getAttribute('originalName')->toString());
    }
}