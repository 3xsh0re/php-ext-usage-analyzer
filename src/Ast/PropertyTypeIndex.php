<?php

declare(strict_types=1);

namespace ExtScan\Ast;

final class PropertyTypeIndex
{
    /**
     * @var array<string, array<string, string>>
     */
    private array $propertyTypes = [];

    public function setPropertyType(string $className, string $propertyName, string $type): void
    {
        $normalizedClass = ltrim($className, '\\');
        $normalizedProperty = ltrim($propertyName, '$');
        $this->propertyTypes[$normalizedClass][$normalizedProperty] = ltrim($type, '\\');
    }

    public function getPropertyType(string $className, string $propertyName): ?string
    {
        $normalizedClass = ltrim($className, '\\');
        $normalizedProperty = ltrim($propertyName, '$');

        return $this->propertyTypes[$normalizedClass][$normalizedProperty] ?? null;
    }
}