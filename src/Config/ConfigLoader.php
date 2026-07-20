<?php

declare(strict_types=1);

namespace ExtScan\Config;

final class ConfigLoader
{
    /**
     * @param array<string, mixed> $cliOverrides
     */
    public function load(?string $configPath = null, array $cliOverrides = []): ScanConfig
    {
        $defaults = ScanConfig::defaults();
        $normalizedConfigPath = $configPath !== null ? self::normalizeAbsolutePath($configPath) : null;

        if ($normalizedConfigPath === null || !is_file($normalizedConfigPath)) {
            return $defaults->withOverrides(
                $this->normalizeOverrideMap($cliOverrides),
                $normalizedConfigPath
            );
        }

        $decoded = $this->decodeConfigFile($normalizedConfigPath);
        $validated = $this->normalizeConfigData($decoded);
        $merged = array_merge($validated, $this->normalizeOverrideMap($cliOverrides));

        return $defaults->withOverrides($merged, $normalizedConfigPath);
    }

    public static function normalizeAbsolutePath(string $path): string
    {
        $trimmed = trim($path);

        if ($trimmed === '') {
            throw new ConfigException('Path cannot be empty.');
        }

        $normalized = str_replace('\\', '/', $trimmed);

        if (self::isAbsolutePath($normalized)) {
            return self::collapsePathSegments($normalized);
        }

        $workingDirectory = str_replace('\\', '/', getcwd() ?: '.');

        return self::collapsePathSegments($workingDirectory . '/' . $normalized);
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeConfigFile(string $configPath): array
    {
        $json = file_get_contents($configPath);
        if ($json === false) {
            throw new ConfigException(sprintf('Unable to read config file: %s', $configPath));
        }

        try {
            $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new ConfigException(
                sprintf('Invalid JSON in config file %s: %s', $configPath, $exception->getMessage()),
                previous: $exception
            );
        }

        if (!is_array($decoded)) {
            throw new ConfigException(sprintf('Config file must contain a JSON object: %s', $configPath));
        }

        return $decoded;
    }

    /**
     * @param array<string, mixed> $data
     * @return array{
     *     file_extensions?: list<string>,
     *     exclude_directories?: list<string>,
     *     test_path_patterns?: list<string>,
     *     ignored_php_extensions?: list<string>,
     *     count_object_creation?: bool,
     *     count_method_calls?: bool
     * }
     */
    private function normalizeConfigData(array $data): array
    {
        $normalized = [];

        foreach ($data as $key => $value) {
            $normalized[$key] = match ($key) {
                'file_extensions',
                'exclude_directories',
                'test_path_patterns',
                'ignored_php_extensions' => $this->assertStringList($key, $value),
                'count_object_creation',
                'count_method_calls' => $this->assertBool($key, $value),
                default => $value,
            };
        }

        return $normalized;
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array{
     *     file_extensions?: list<string>,
     *     exclude_directories?: list<string>,
     *     test_path_patterns?: list<string>,
     *     ignored_php_extensions?: list<string>,
     *     count_object_creation?: bool,
     *     count_method_calls?: bool
     * }
     */
    private function normalizeOverrideMap(array $overrides): array
    {
        return $this->normalizeConfigData($overrides);
    }

    /**
     * @param mixed $value
     * @return list<string>
     */
    private function assertStringList(string $key, mixed $value): array
    {
        if (!is_array($value)) {
            throw new ConfigException(sprintf('Config field "%s" must be an array of strings.', $key));
        }

        $normalized = [];
        foreach ($value as $item) {
            if (!is_string($item)) {
                throw new ConfigException(sprintf('Config field "%s" must contain only strings.', $key));
            }

            $normalized[] = $item;
        }

        return $normalized;
    }

    private function assertBool(string $key, mixed $value): bool
    {
        if (!is_bool($value)) {
            throw new ConfigException(sprintf('Config field "%s" must be a boolean.', $key));
        }

        return $value;
    }

    private static function isAbsolutePath(string $path): bool
    {
        return preg_match('/^[A-Za-z]:\//', $path) === 1 || str_starts_with($path, '/');
    }

    private static function collapsePathSegments(string $path): string
    {
        $prefix = '';
        $remainder = $path;

        if (preg_match('/^[A-Za-z]:/', $path) === 1) {
            $prefix = substr($path, 0, 2);
            $remainder = substr($path, 2);
        } elseif (str_starts_with($path, '/')) {
            $prefix = '/';
            $remainder = ltrim($path, '/');
        }

        $segments = preg_split('#/+#', str_replace('\\', '/', $remainder)) ?: [];
        $collapsed = [];

        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                if ($collapsed !== [] && end($collapsed) !== '..') {
                    array_pop($collapsed);
                    continue;
                }

                if ($prefix === '') {
                    $collapsed[] = '..';
                }

                continue;
            }

            $collapsed[] = $segment;
        }

        $suffix = implode('/', $collapsed);

        if ($prefix === '/') {
            return $suffix === '' ? '/' : '/' . $suffix;
        }

        if ($prefix !== '') {
            return $suffix === '' ? $prefix . '/' : $prefix . '/' . $suffix;
        }

        return $suffix;
    }
}