<?php

declare(strict_types=1);

namespace ExtScan\Symbol;

final class SymbolCatalogEditor implements SymbolCatalogEditorInterface
{
    public function __construct(
        private readonly SymbolFileLoader $loader = new SymbolFileLoader(),
    ) {
    }

    public function mergeExtension(string $catalogPath, string $extensionName, array $definition): void
    {
        $payload = $this->loadOrInitializePayload($catalogPath);
        $extensions = is_array($payload['extensions'] ?? null) ? $payload['extensions'] : [];
        $normalizedExtension = strtolower($extensionName);
        $existing = is_array($extensions[$normalizedExtension] ?? null) ? $extensions[$normalizedExtension] : [];

        $extensions[$normalizedExtension] = $this->mergeDefinitions($existing, $definition);
        ksort($extensions);

        $metadata = is_array($payload['metadata'] ?? null) ? $payload['metadata'] : [];
        $metadata['last_updated_at'] = gmdate('c');
        $metadata['last_updated_by'] = 'repository-import';

        $serialized = json_encode([
            'metadata' => $metadata,
            'extensions' => $extensions,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if ($serialized === false) {
            throw new SymbolException('Failed to encode merged symbol catalog.');
        }

        $directory = dirname($catalogPath);
        if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new SymbolException(sprintf('Failed to create symbol catalog directory: %s', $directory));
        }

        if (file_put_contents($catalogPath, $serialized . PHP_EOL) === false) {
            throw new SymbolException(sprintf('Failed to write symbol catalog: %s', $catalogPath));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function loadOrInitializePayload(string $catalogPath): array
    {
        if (!is_file($catalogPath)) {
            return [
                'metadata' => [
                    'source' => 'repository-import',
                    'generated_at' => gmdate('c'),
                ],
                'extensions' => [],
            ];
        }

        return $this->loader->loadPayload($catalogPath);
    }

    /**
     * @param array<string, mixed> $existing
     * @param array<string, mixed> $incoming
     * @return array<string, mixed>
     */
    private function mergeDefinitions(array $existing, array $incoming): array
    {
        $merged = $existing;
        $merged['version'] = $incoming['version'] ?? ($existing['version'] ?? false);
        if (($merged['version'] === false || $merged['version'] === null || $merged['version'] === '') && isset($existing['version'])) {
            $merged['version'] = $existing['version'];
        }

        $merged['functions'] = $this->mergeStringLists(
            is_array($existing['functions'] ?? null) ? $existing['functions'] : [],
            is_array($incoming['functions'] ?? null) ? $incoming['functions'] : [],
        );
        $merged['classes'] = $this->mergeClasses(
            is_array($existing['classes'] ?? null) ? $existing['classes'] : [],
            is_array($incoming['classes'] ?? null) ? $incoming['classes'] : [],
        );

        foreach ($incoming as $key => $value) {
            if (in_array($key, ['version', 'functions', 'classes'], true)) {
                continue;
            }

            if (is_array($value)) {
                $existingValues = is_array($existing[$key] ?? null) ? $existing[$key] : [];
                $merged[$key] = $this->mergeStringLists($existingValues, $value);
                continue;
            }

            $merged[$key] = $value;
        }

        return $merged;
    }

    /**
     * @param array<int, string> $existing
     * @param array<int, string> $incoming
     * @return list<string>
     */
    private function mergeStringLists(array $existing, array $incoming): array
    {
        $lookup = [];

        foreach (array_merge($existing, $incoming) as $item) {
            if (!is_string($item) || $item === '') {
                continue;
            }

            $lookup[$item] = true;
        }

        $items = array_keys($lookup);
        natcasesort($items);

        return array_values($items);
    }

    /**
     * @param array<string, array{methods?: list<string>}> $existing
     * @param array<string, array{methods?: list<string>}> $incoming
     * @return array<string, array{methods: list<string>}>
     */
    private function mergeClasses(array $existing, array $incoming): array
    {
        $merged = $existing;

        foreach ($incoming as $className => $classDefinition) {
            $existingMethods = is_array($merged[$className]['methods'] ?? null) ? $merged[$className]['methods'] : [];
            $incomingMethods = is_array($classDefinition['methods'] ?? null) ? $classDefinition['methods'] : [];

            $merged[$className] = [
                'methods' => $this->mergeStringLists($existingMethods, $incomingMethods),
            ];
        }

        uksort($merged, 'strnatcasecmp');

        return $merged;
    }
}
