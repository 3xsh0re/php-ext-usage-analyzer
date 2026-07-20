<?php

declare(strict_types=1);

namespace ExtScan\Ast;

final class TypeEnvironmentStack
{
    /**
     * @var list<TypeEnvironment>
     */
    private array $stack = [];

    public function push(TypeEnvironment $environment): void
    {
        $this->stack[] = $environment;
    }

    public function pop(): ?TypeEnvironment
    {
        return array_pop($this->stack);
    }

    public function current(): ?TypeEnvironment
    {
        if ($this->stack === []) {
            return null;
        }

        return $this->stack[array_key_last($this->stack)];
    }
}