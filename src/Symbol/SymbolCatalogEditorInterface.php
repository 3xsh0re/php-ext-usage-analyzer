<?php

declare(strict_types=1);

namespace ExtScan\Symbol;

interface SymbolCatalogEditorInterface
{
    /**
     * @param array<string, mixed> $definition
     */
    public function mergeExtension(string $catalogPath, string $extensionName, array $definition): void;
}