<?php

declare(strict_types=1);

namespace ExtScan\Ast;

use PhpParser\Node;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;

final class NameResolutionService
{
    /**
     * @param list<Node\Stmt> $statements
     * @return list<Node\Stmt>
     */
    public function resolve(array $statements): array
    {
        $traverser = new NodeTraverser();
        $traverser->addVisitor(new NameResolver(null, [
            'preserveOriginalNames' => true,
            'replaceNodes' => true,
        ]));

        /** @var list<Node\Stmt> $resolved */
        $resolved = $traverser->traverse($statements);

        return $resolved;
    }

    /**
     * @param list<Node\Stmt> $statements
     * @return list<Node\Stmt>
     */
    public function resolveWithClone(array $statements): array
    {
        return $this->resolve($statements);
    }
}