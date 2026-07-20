<?php

declare(strict_types=1);

namespace ExtScan\Ast;

use PhpParser\Node;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PhpParser\NodeVisitorAbstract;

final class PropertyTypeVisitor extends NodeVisitorAbstract
{
    /**
     * @var list<string>
     */
    private array $classStack = [];

    public function __construct(private readonly PropertyTypeIndex $propertyTypeIndex)
    {
    }

    public function enterNode(Node $node)
    {
        if ($node instanceof Stmt\Class_) {
            $className = $node->namespacedName?->toString();
            if ($className !== null) {
                $this->classStack[] = $className;
            }
            return null;
        }

        if (!$node instanceof Stmt\Property) {
            return null;
        }

        $currentClass = $this->currentClassName();
        if ($currentClass === null) {
            return null;
        }

        $propertyType = $this->extractNamedClassType($node->type);
        if ($propertyType === null) {
            return null;
        }

        foreach ($node->props as $property) {
            $this->propertyTypeIndex->setPropertyType($currentClass, $property->name->toString(), $propertyType);
        }

        return null;
    }

    public function leaveNode(Node $node)
    {
        if ($node instanceof Stmt\Class_ && $this->classStack !== []) {
            array_pop($this->classStack);
        }

        return null;
    }

    private function currentClassName(): ?string
    {
        if ($this->classStack === []) {
            return null;
        }

        return $this->classStack[array_key_last($this->classStack)];
    }

    private function extractNamedClassType(Node|null $type): ?string
    {
        if ($type instanceof Name) {
            return $type->toString();
        }

        if ($type instanceof Node\NullableType && $type->type instanceof Name) {
            return $type->type->toString();
        }

        return null;
    }
}