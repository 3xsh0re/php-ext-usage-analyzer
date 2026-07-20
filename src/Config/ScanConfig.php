<?php

declare(strict_types=1);

namespace ExtScan\Config;

final readonly class ScanConfig
{
    /**
     * @param list<string> $fileExtensions
     * @param list<string> $excludeDirectories
     * @param list<string> $testPathPatterns
     * @param list<string> $ignoredPhpExtensions
     */
    public function __construct(
        public array $fileExtensions,
        public array $excludeDirectories,
        public array $testPathPatterns,
        public array $ignoredPhpExtensions,
        public bool $countObjectCreation,
        public bool $countMethodCalls,
        public ?string $configPath = null,
    ) {
    }

    public static function defaults(): self
    {
        return new self(
            fileExtensions: ['php', 'inc', 'phtml', 'module'],
            excludeDirectories: ['.git', 'vendor', 'node_modules', 'cache', 'var/cache', 'storage', 'generated'],
            testPathPatterns: ['/tests/', '/test/', '/spec/'],
            ignoredPhpExtensions: ['core', 'standard', 'spl', 'reflection'],
            countObjectCreation: true,
            countMethodCalls: true,
            configPath: null,
        );
    }

    /**
     * @param array{
     *     file_extensions?: list<string>,
     *     exclude_directories?: list<string>,
     *     test_path_patterns?: list<string>,
     *     ignored_php_extensions?: list<string>,
     *     count_object_creation?: bool,
     *     count_method_calls?: bool
     * } $overrides
     */
    public function withOverrides(array $overrides, ?string $configPath = null): self
    {
        return new self(
            fileExtensions: self::normalizeStringList($overrides['file_extensions'] ?? $this->fileExtensions),
            excludeDirectories: self::normalizePathList($overrides['exclude_directories'] ?? $this->excludeDirectories),
            testPathPatterns: self::normalizePathList($overrides['test_path_patterns'] ?? $this->testPathPatterns),
            ignoredPhpExtensions: self::normalizeLowercaseList($overrides['ignored_php_extensions'] ?? $this->ignoredPhpExtensions),
            countObjectCreation: $overrides['count_object_creation'] ?? $this->countObjectCreation,
            countMethodCalls: $overrides['count_method_calls'] ?? $this->countMethodCalls,
            configPath: $configPath ?? $this->configPath,
        );
    }

    /**
     * @param list<string> $values
     * @return list<string>
     */
    private static function normalizeStringList(array $values): array
    {
        $normalized = [];

        foreach ($values as $value) {
            $trimmed = trim($value);
            if ($trimmed === '') {
                continue;
            }

            $normalized[] = $trimmed;
        }

        return array_values(array_unique($normalized));
    }

    /**
     * @param list<string> $values
     * @return list<string>
     */
    private static function normalizeLowercaseList(array $values): array
    {
        return array_values(array_unique(array_map(
            static fn (string $value): string => strtolower(trim($value)),
            array_filter($values, static fn (string $value): bool => trim($value) !== '')
        )));
    }

    /**
     * @param list<string> $values
     * @return list<string>
     */
    private static function normalizePathList(array $values): array
    {
        $normalized = [];

        foreach ($values as $value) {
            $trimmed = trim($value);
            if ($trimmed === '') {
                continue;
            }

            $normalized[] = str_replace('\\', '/', $trimmed);
        }

        return array_values(array_unique($normalized));
    }
}