<?php

declare(strict_types=1);

namespace ExtScan\Symbol;

final readonly class ExtensionIndex
{
    private const AMBIGUOUS = '__ambiguous__';

    /**
     * @param array<string, string> $functionToExtension
     * @param array<string, string> $classToExtension
     * @param array<string, array<string, true>> $classMethods
     * @param array<string, mixed> $metadata
     * @param list<string> $warnings
     */
    public function __construct(
        private array $functionToExtension,
        private array $classToExtension,
        private array $classMethods,
        private array $metadata,
        private array $warnings = [],
    ) {
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function fromSymbolData(array $payload): self
    {
        $extensions = $payload['extensions'] ?? [];
        $functionToExtension = [];
        $classToExtension = [];
        $classMethods = [];
        $warnings = [];
        $noisePolicy = new SymbolNoisePolicy();

        if (!is_array($extensions)) {
            throw new SymbolException('Symbol data "extensions" must be an object.');
        }

        foreach ($extensions as $extensionName => $extensionData) {
            if (!is_array($extensionData)) {
                continue;
            }

            $normalizedExtension = strtolower((string) $extensionName);
            $isRepositoryDerived = $noisePolicy->isRepositoryDerived($extensionData);
            $functions = $extensionData['functions'] ?? [];
            if (is_array($functions)) {
                foreach ($functions as $functionName) {
                    if (!is_string($functionName)) {
                        continue;
                    }

                    if ($isRepositoryDerived && $noisePolicy->shouldDropImportedFunction($normalizedExtension, $functionName)) {
                        continue;
                    }

                    self::registerSymbol(
                        $functionToExtension,
                        self::normalizeName($functionName),
                        $normalizedExtension,
                        $warnings,
                        sprintf('function %s', $functionName)
                    );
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

                $normalizedClass = self::normalizeName((string) $className);
                self::registerSymbol(
                    $classToExtension,
                    $normalizedClass,
                    $normalizedExtension,
                    $warnings,
                    sprintf('class %s', $className)
                );

                $methods = $classData['methods'] ?? [];
                if (!is_array($methods)) {
                    continue;
                }

                $normalizedMethods = [];
                foreach ($methods as $methodName) {
                    if (!is_string($methodName)) {
                        continue;
                    }

                    $normalizedMethods[self::normalizeName($methodName)] = true;
                }

                ksort($normalizedMethods);
                $classMethods[$normalizedClass] = $normalizedMethods;
            }
        }

        ksort($functionToExtension);
        ksort($classToExtension);
        ksort($classMethods);

        return new self(
            functionToExtension: $functionToExtension,
            classToExtension: $classToExtension,
            classMethods: $classMethods,
            metadata: is_array($payload['metadata'] ?? null) ? $payload['metadata'] : [],
            warnings: $warnings,
        );
    }

    public function extensionForFunction(string $name): ?string
    {
        return $this->resolveExtension($this->functionToExtension, $name);
    }

    public function extensionForClass(string $name): ?string
    {
        return $this->resolveExtension($this->classToExtension, $name);
    }

    public function isAmbiguousFunction(string $name): bool
    {
        return $this->isAmbiguous($this->functionToExtension, $name);
    }

    public function isAmbiguousClass(string $name): bool
    {
        return $this->isAmbiguous($this->classToExtension, $name);
    }

    public function hasMethod(string $class, string $method): bool
    {
        $normalizedClass = self::normalizeName($class);
        $normalizedMethod = self::normalizeName($method);

        return isset($this->classMethods[$normalizedClass][$normalizedMethod]);
    }

    /**
     * @return array<string, mixed>
     */
    public function getMetadata(): array
    {
        return $this->metadata;
    }

    /**
     * @return list<string>
     */
    public function getWarnings(): array
    {
        return $this->warnings;
    }

    public static function normalizeName(string $name): string
    {
        return strtolower(ltrim($name, '\\'));
    }

    /**
     * @param array<string, string> $map
     */
    private function resolveExtension(array $map, string $name): ?string
    {
        $normalizedName = self::normalizeName($name);
        $extension = $map[$normalizedName] ?? null;

        if ($extension === null || $extension === self::AMBIGUOUS) {
            return null;
        }

        return $extension;
    }

    /**
     * @param array<string, string> $map
     */
    private function isAmbiguous(array $map, string $name): bool
    {
        $normalizedName = self::normalizeName($name);

        return ($map[$normalizedName] ?? null) === self::AMBIGUOUS;
    }

    /**
     * @param array<string, string> $map
     * @param list<string> $warnings
     */
    private static function registerSymbol(
        array &$map,
        string $symbol,
        string $extension,
        array &$warnings,
        string $label,
    ): void {
        if (!isset($map[$symbol])) {
            $map[$symbol] = $extension;
            return;
        }

        if ($map[$symbol] === $extension || $map[$symbol] === self::AMBIGUOUS) {
            return;
        }

        $warnings[] = sprintf(
            'Ambiguous %s is provided by both "%s" and "%s"; no automatic attribution will be used.',
            $label,
            $map[$symbol],
            $extension
        );
        $map[$symbol] = self::AMBIGUOUS;
    }
}