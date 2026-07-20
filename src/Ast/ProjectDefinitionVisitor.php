<?php

declare(strict_types=1);

namespace ExtScan\Ast;

use PhpParser\Node;
use PhpParser\Node\Stmt;
use PhpParser\NodeVisitorAbstract;

final class ProjectDefinitionVisitor extends NodeVisitorAbstract
{
    public function __construct(private readonly ProjectDefinitionIndex $index)
    {
    }

    public function enterNode(Node $node)
    {
        if ($node instanceof Stmt\Function_) {
            $this->registerFunction($node);
            return null;
        }

        if ($node instanceof Stmt\Class_ || $node instanceof Stmt\Interface_ || $node instanceof Stmt\Trait_ || $node instanceof Stmt\Enum_) {
            $this->registerClassLike($node);
        }

        return null;
    }

    private function registerFunction(Stmt\Function_ $node): void
    {
        $name = $node->namespacedName ?? $node->name;
        $this->index->addFunction($name->toString());
    }

    /**
     * @param Stmt\Class_|Stmt\Interface_|Stmt\Trait_|Stmt\Enum_ $node
     */
    private function registerClassLike(Stmt\Class_|Stmt\Interface_|Stmt\Trait_|Stmt\Enum_ $node): void
    {
        if ($node->name === null) {
            return;
        }

        $name = $node->namespacedName ?? $node->name;
        $this->index->addClassLike($name->toString());
    }
}