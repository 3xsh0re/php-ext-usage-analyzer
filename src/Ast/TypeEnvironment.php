<?php

declare(strict_types=1);

namespace ExtScan\Ast;

final class TypeEnvironment
{
    /**
     * @var array<string, string>
     */
    private array $variableTypes = [];

    public function setVariableType(string $variableName, string $className): void
    {
        $this->variableTypes[$variableName] = ltrim($className, '\\');
    }

    public function getVariableType(string $variableName): ?string
    {
        return $this->variableTypes[$variableName] ?? null;
    }

    public function removeVariableType(string $variableName): void
    {
        unset($this->variableTypes[$variableName]);
    }
}