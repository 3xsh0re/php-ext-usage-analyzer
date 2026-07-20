<?php

declare(strict_types=1);

namespace ExtScan\Symbol;

final class ExtensionSymbolDumper
{
    /**
     * @param list<string> $ignoredExtensions
     * @return array{
     *     metadata: array{generator_php_version: string, generated_at: string},
     *     extensions: array<string, array{version: string|false, functions: list<string>, classes: array<string, array{methods: list<string>}>}>
     * }
     */
    public function dump(array $ignoredExtensions = []): array
    {
        $ignoredLookup = [];
        foreach ($ignoredExtensions as $extensionName) {
            $ignoredLookup[strtolower($extensionName)] = true;
        }

        $extensions = [];
        $loadedExtensions = get_loaded_extensions();
        natcasesort($loadedExtensions);

        foreach ($loadedExtensions as $extensionName) {
            $normalizedExtension = strtolower($extensionName);
            if (isset($ignoredLookup[$normalizedExtension])) {
                continue;
            }

            $reflection = new \ReflectionExtension($extensionName);
            $functions = [];

            foreach ($reflection->getFunctions() as $function) {
                $functions[] = strtolower($function->getName());
            }

            sort($functions);
            $functions = array_values(array_unique($functions));

            $classes = [];
            foreach ($reflection->getClasses() as $class) {
                $className = ltrim($class->getName(), '\\');
                $methods = [];

                foreach ($class->getMethods() as $method) {
                    if ($method->getDeclaringClass()->getName() !== $class->getName()) {
                        continue;
                    }

                    $methods[] = strtolower($method->getName());
                }

                sort($methods);
                $classes[$className] = [
                    'methods' => array_values(array_unique($methods)),
                ];
            }

            ksort($classes, SORT_NATURAL | SORT_FLAG_CASE);

            $extensions[$normalizedExtension] = [
                'version' => $reflection->getVersion(),
                'functions' => $functions,
                'classes' => $classes,
            ];
        }

        ksort($extensions);

        return [
            'metadata' => [
                'generator_php_version' => PHP_VERSION,
                'generated_at' => gmdate('c'),
            ],
            'extensions' => $extensions,
        ];
    }
}