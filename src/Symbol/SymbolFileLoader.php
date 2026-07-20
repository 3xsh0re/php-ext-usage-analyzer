<?php

declare(strict_types=1);

namespace ExtScan\Symbol;

final class SymbolFileLoader
{
    public function load(string $path): ExtensionIndex
    {
        $normalizedPath = str_replace('\\', '/', $path);

        if (!is_file($normalizedPath)) {
            throw new SymbolException(sprintf('Symbol file not found: %s', $normalizedPath));
        }

        $json = file_get_contents($normalizedPath);
        if ($json === false) {
            throw new SymbolException(sprintf('Unable to read symbol file: %s', $normalizedPath));
        }

        try {
            $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new SymbolException(
                sprintf('Invalid JSON in symbol file %s: %s', $normalizedPath, $exception->getMessage()),
                previous: $exception
            );
        }

        if (!is_array($decoded)) {
            throw new SymbolException(sprintf('Symbol file must contain a JSON object: %s', $normalizedPath));
        }

        return ExtensionIndex::fromSymbolData($decoded);
    }
}