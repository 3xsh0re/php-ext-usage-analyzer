<?php

declare(strict_types=1);

namespace ExtScan\Ast;

final class ProjectDefinitionIndex
{
    /**
     * @var array<string, true>
     */
    private array $functions = [];

    /**
     * @var array<string, true>
     */
    private array $classes = [];

    public function addFunction(string $name): void
    {
        $this->functions[$this->normalizeName($name)] = true;
    }

    public function addClassLike(string $name): void
    {
        $this->classes[$this->normalizeName($name)] = true;
    }

    public function hasFunction(string $name): bool
    {
        return isset($this->functions[$this->normalizeName($name)]);
    }

    public function hasClassLike(string $name): bool
    {
        return isset($this->classes[$this->normalizeName($name)]);
    }

    /**
     * @return list<string>
     */
    public function allFunctions(): array
    {
        $names = array_keys($this->functions);
        sort($names);

        return $names;
    }

    /**
     * @return list<string>
     */
    public function allClassLikes(): array
    {
        $names = array_keys($this->classes);
        sort($names);

        return $names;
    }

    private function normalizeName(string $name): string
    {
        return ltrim(str_replace('\\', '\\', $name), '\\');
    }
}