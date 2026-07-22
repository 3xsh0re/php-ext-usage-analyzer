<?php

declare(strict_types=1);

namespace ExtScan\Symbol;

final class SymbolFileLoader
{
    public function __construct(private readonly SymbolNoisePolicy $noisePolicy = new SymbolNoisePolicy())
    {
    }

    public function load(string $path): ExtensionIndex
    {
        return ExtensionIndex::fromSymbolData($this->loadPayload($path));
    }

    /**
     * @param list<string> $paths
     */
    public function loadMerged(array $paths): ExtensionIndex
    {
        $payloads = [];
        foreach ($paths as $path) {
            $payloads[] = $this->loadPayload($path);
        }

        return ExtensionIndex::fromSymbolData($this->mergePayloads($payloads));
    }

    /**
     * @return array<string, mixed>
     */
    public function loadPayload(string $path): array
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

        return $decoded;
    }

    /**
     * @param list<array<string, mixed>> $payloads
     * @return array<string, mixed>
     */
    public function mergePayloads(array $payloads): array
    {
        $mergedExtensions = [];
        $sourceFiles = [];

        foreach ($payloads as $payload) {
            $metadata = is_array($payload['metadata'] ?? null) ? $payload['metadata'] : [];
            $source = is_string($metadata['source_file'] ?? null) ? $metadata['source_file'] : null;
            if ($source !== null && $source !== '') {
                $sourceFiles[$source] = true;
            }

            $extensions = $payload['extensions'] ?? [];
            if (!is_array($extensions)) {
                continue;
            }

            foreach ($extensions as $extensionName => $extensionData) {
                if (!is_array($extensionData)) {
                    continue;
                }

                $normalizedExtension = strtolower((string) $extensionName);
                if (!isset($mergedExtensions[$normalizedExtension])) {
                    $mergedExtensions[$normalizedExtension] = [
                        'version' => $extensionData['version'] ?? false,
                        'functions' => [],
                        'classes' => [],
                    ];
                }

                $isRepositoryDerived = $this->noisePolicy->isRepositoryDerived($extensionData);
                $functions = $extensionData['functions'] ?? [];
                if (is_array($functions)) {
                    foreach ($functions as $functionName) {
                        if (!is_string($functionName)) {
                            continue;
                        }

                        if ($isRepositoryDerived && $this->noisePolicy->shouldDropImportedFunction($normalizedExtension, $functionName)) {
                            continue;
                        }

                        $mergedExtensions[$normalizedExtension]['functions'][strtolower($functionName)] = $functionName;
                    }
                }

                $classes = $extensionData['classes'] ?? [];
                if (!is_array($classes)) {
                    continue;
                }

                foreach ($classes as $className => $classData) {
                    if (!is_array($classData)) {
                        continue;
                    }

                    $classKey = ltrim((string) $className, '\\');
                    if (!isset($mergedExtensions[$normalizedExtension]['classes'][$classKey])) {
                        $mergedExtensions[$normalizedExtension]['classes'][$classKey] = [
                            'methods' => [],
                        ];
                    }

                    $methods = $classData['methods'] ?? [];
                    if (!is_array($methods)) {
                        continue;
                    }

                    foreach ($methods as $methodName) {
                        if (!is_string($methodName)) {
                            continue;
                        }

                        $mergedExtensions[$normalizedExtension]['classes'][$classKey]['methods'][strtolower($methodName)] = $methodName;
                    }
                }
            }
        }

        foreach ($mergedExtensions as $extensionName => $extensionData) {
            $functions = array_values($extensionData['functions']);
            natcasesort($functions);
            $mergedExtensions[$extensionName]['functions'] = array_values($functions);

            $classes = $extensionData['classes'];
            foreach ($classes as $className => $classData) {
                $methods = array_values($classData['methods']);
                natcasesort($methods);
                $classes[$className]['methods'] = array_values($methods);
            }

            uksort($classes, 'strnatcasecmp');
            $mergedExtensions[$extensionName]['classes'] = $classes;
        }

        ksort($mergedExtensions);

        return [
            'metadata' => [
                'source' => 'merged-offline-catalog',
                'generated_at' => gmdate('c'),
                'source_files' => array_values(array_keys($sourceFiles)),
            ],
            'extensions' => $mergedExtensions,
        ];
    }
}
